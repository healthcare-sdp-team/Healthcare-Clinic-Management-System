<?php

declare(strict_types=1);

final class LoginLimiter
{
    public const WINDOW = 900;
    public const LIMIT = 5;

    public static function attempt(string $email, callable $authenticate): array
    {
        $directory = getenv('CLINIC_LOGIN_LIMIT_DIR') ?: dirname(__DIR__, 2) . '/var/login-limit';
        if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('Login rate limiter is unavailable.');
        }
        $key = hash('sha256', strtolower($email));
        $file = @fopen($directory . '/' . $key, 'c+b');
        if ($file === false) {
            throw new RuntimeException('Login rate limiter is unavailable.');
        }
        try {
            if (!flock($file, LOCK_EX)) {
                throw new RuntimeException('Login rate limiter is unavailable.');
            }
            $raw = stream_get_contents($file);
            $state = $raw === '' ? [] : json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
            $now = time();
            if (($state['until'] ?? 0) > $now) {
                throw new AuthDenied();
            }
            $failures = array_values(array_filter($state['failures'] ?? [],
                static fn (int $timestamp): bool => $timestamp > $now - self::WINDOW));
            try {
                $account = $authenticate();
                self::save($file, []);
                return $account;
            } catch (AuthDenied | SupabaseException $error) {
                if ($error instanceof AuthDenied || (!$error instanceof PasswordCompletionPreflightException
                    && in_array($error->getCode(), [400, 401, 403, 422], true))) {
                    $failures[] = time();
                    self::save($file, count($failures) >= self::LIMIT
                        ? ['until' => time() + self::WINDOW] : ['failures' => $failures]);
                }
                throw $error;
            }
        } finally {
            fclose($file);
        }
    }

    public static function clear(string $email): bool
    {
        $normalized = strtolower(trim($email));
        if ($normalized === '') {
            return false;
        }
        $directory = getenv('CLINIC_LOGIN_LIMIT_DIR') ?: dirname(__DIR__, 2) . '/var/login-limit';
        if (!is_dir($directory)) {
            return true;
        }
        $path = $directory . '/' . hash('sha256', $normalized);
        if (!is_file($path)) {
            return true;
        }
        $file = @fopen($path, 'c+b');
        if ($file === false) {
            return false;
        }
        try {
            if (!flock($file, LOCK_EX)) {
                return false;
            }
            self::save($file, []);
            return true;
        } catch (RuntimeException) {
            return false;
        } finally {
            fclose($file);
        }
    }

    private static function save($file, array $state): void
    {
        $data = json_encode($state, JSON_THROW_ON_ERROR);
        if (!rewind($file) || !ftruncate($file, 0) || fwrite($file, $data) !== strlen($data) || !fflush($file)) {
            throw new RuntimeException('Unable to persist login rate limit.');
        }
    }
}

