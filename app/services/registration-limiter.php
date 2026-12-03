<?php

declare(strict_types=1);

/**
 * Isolated file-backed rate limiter for Patient Registration abuse prevention.
 * Keyed by client IP hash and normalized email hash (independent of PHP session cookies).
 */
final class RegistrationLimiter
{
    private const WINDOW_SECONDS = 900;
    private const MAX_IP_ATTEMPTS = 10;
    private const MAX_EMAIL_ATTEMPTS = 5;

    public static function checkAndRecord(string $clientIp, string $normalizedEmail): void
    {
        $now = time();
        $ipKey = 'ip_' . hash('sha256', $clientIp);
        $emailKey = 'em_' . hash('sha256', $normalizedEmail);

        $file = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'clinic_reg_limiter.json';
        $handle = @fopen($file, 'c+');
        if ($handle === false) {
            return;
        }

        try {
            if (!flock($handle, LOCK_EX)) {
                return;
            }
            $raw = stream_get_contents($handle);
            $data = is_string($raw) && $raw !== '' ? json_decode($raw, true) : [];
            if (!is_array($data)) {
                $data = [];
            }

            // Prune stale buckets
            foreach ($data as $k => $timestamps) {
                if (!is_array($timestamps)) {
                    unset($data[$k]);
                    continue;
                }
                $fresh = array_values(array_filter(
                    $timestamps,
                    static fn ($ts): bool => is_int($ts) && ($now - $ts) < self::WINDOW_SECONDS
                ));
                if ($fresh === []) {
                    unset($data[$k]);
                } else {
                    $data[$k] = $fresh;
                }
            }

            $ipCount = count($data[$ipKey] ?? []);
            $emailCount = count($data[$emailKey] ?? []);

            if ($ipCount >= self::MAX_IP_ATTEMPTS || $emailCount >= self::MAX_EMAIL_ATTEMPTS) {
                throw new RegistrationRateLimitException('Too many registration attempts. Please try again later.', 429);
            }

            $data[$ipKey][] = $now;
            $data[$emailKey][] = $now;

            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, json_encode($data));
            fflush($handle);
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /**
     * Enforces a server-side cooldown for verification email resend requests.
     * Returns 0 if allowed (and records the timestamp), or remaining cooldown seconds (> 0).
     */
    public static function checkAndRecordResend(string $clientIp, string $normalizedEmail, int $cooldownSeconds = 60): int
    {
        $now = time();
        $ipKey = 'rip_' . hash('sha256', $clientIp);
        $emailKey = 'rem_' . hash('sha256', strtolower(trim($normalizedEmail)));

        $file = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'clinic_resend_limiter.json';
        $handle = @fopen($file, 'c+');
        if ($handle === false) {
            return 0;
        }

        try {
            if (!flock($handle, LOCK_EX)) {
                return 0;
            }
            $raw = stream_get_contents($handle);
            $data = is_string($raw) && $raw !== '' ? json_decode($raw, true) : [];
            if (!is_array($data)) {
                $data = [];
            }

            foreach ($data as $k => $ts) {
                if (!is_int($ts) || ($now - $ts) >= $cooldownSeconds) {
                    unset($data[$k]);
                }
            }

            $ipRemaining = isset($data[$ipKey]) ? max(0, $cooldownSeconds - ($now - $data[$ipKey])) : 0;
            $emailRemaining = isset($data[$emailKey]) ? max(0, $cooldownSeconds - ($now - $data[$emailKey])) : 0;
            $remaining = max($ipRemaining, $emailRemaining);
            if ($remaining > 0) {
                return $remaining;
            }

            $data[$ipKey] = $now;
            $data[$emailKey] = $now;

            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, json_encode($data));
            fflush($handle);
            return 0;
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }
}

final class RegistrationRateLimitException extends RuntimeException {}
