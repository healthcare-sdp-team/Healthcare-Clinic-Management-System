<?php

declare(strict_types=1);

require_once __DIR__ . '/supabase-client.php';

final class DoctorMediaGateway
{
    public static function enabled(bool $evidence = false): bool
    {
        return getenv($evidence ? 'DOCTOR_MEDIA_EVIDENCE_ENABLED' : 'DOCTOR_MEDIA_PICTURE_ENABLED') === '1'
            && self::configured() && self::uploadLimitsReady($evidence);
    }

    public static function uploadLimitsReady(bool $evidence): bool
    {
        $fileLimit = ini_parse_quantity((string) ini_get('upload_max_filesize'));
        $postLimit = ini_parse_quantity((string) ini_get('post_max_size'));
        return (bool) ini_get('file_uploads')
            && (int) ini_get('max_file_uploads') >= ($evidence ? 4 : 2)
            && $fileLimit >= ($evidence ? 10485760 : 5242880)
            && ($postLimit === 0 || $postLimit >= ($evidence ? 32505856 : 6291456));
    }

    private static function configured(): bool
    {
        return preg_match('~\Ahttp://127\.0\.0\.1:[0-9]{1,5}\z~', getenv('DOCTOR_MEDIA_WORKER_ORIGIN') ?: '') === 1
            && strlen(getenv('DOCTOR_MEDIA_INGRESS_SECRET') ?: '') >= 32;
    }

    public static function operationId(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 15) | 64);
        $bytes[8] = chr((ord($bytes[8]) & 63) | 128);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }

    public static function files(array $upload, int $maxCount, int $maxBytes): array
    {
        if ($upload === []) return [];
        $names = $upload['name'] ?? null;
        $paths = $upload['tmp_name'] ?? null;
        $errors = $upload['error'] ?? null;
        $sizes = $upload['size'] ?? null;
        if (!is_array($names) || !array_is_list($names) || !is_array($paths) || !is_array($errors)
            || !is_array($sizes) || count($names) > $maxCount) {
            throw new InvalidArgumentException('Select an allowed number of files.');
        }
        $files = [];
        foreach ($names as $i => $name) {
            $error = $errors[$i] ?? null;
            if ($error === UPLOAD_ERR_NO_FILE && $name === '' && count($names) === 1) continue;
            if ($error !== UPLOAD_ERR_OK || !is_string($name) || !preg_match('~\A[^\p{C}/\\\\:]+\z~u', $name)
                || !is_string($paths[$i] ?? null) || !is_uploaded_file($paths[$i])
                || !is_int($sizes[$i] ?? null) || $sizes[$i] < 1 || $sizes[$i] > $maxBytes) {
                throw new InvalidArgumentException('A selected file could not be uploaded or exceeds the size limit.');
            }
            $files[] = ['path' => $paths[$i], 'name' => $name];
        }
        return $files;
    }

    public static function send(#[SensitiveParameter] string $token, array $intent, #[SensitiveParameter] array $files = []): array
    {
        if (!self::configured() || preg_match('/\A[A-Za-z0-9_.-]+\z/', $token) !== 1) {
            throw new SupabaseException('Media worker unavailable.', 503);
        }
        $fields = ['intent' => json_encode($intent, JSON_THROW_ON_ERROR)];
        foreach ($files as $i => $file) {
            $fields["media[{$i}]"] = new CURLFile($file['path'], 'application/octet-stream', $file['name']);
        }
        $body = '';
        $curl = curl_init(getenv('DOCTOR_MEDIA_WORKER_ORIGIN') . '/doctor-media');
        try {
            curl_setopt_array($curl, [
                CURLOPT_POST => true, CURLOPT_POSTFIELDS => $fields, CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_PROXY => '', CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_TIMEOUT => 240,
                CURLOPT_HTTPHEADER => [
                    'Authorization: Bearer ' . $token,
                    'X-Doctor-Media-Key: ' . getenv('DOCTOR_MEDIA_INGRESS_SECRET'),
                ],
                CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$body): int {
                    if (strlen($body) + strlen($chunk) > 4096) return 0;
                    $body .= $chunk;
                    return strlen($chunk);
                },
            ]);
            $ok = curl_exec($curl);
            $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        } finally {
            curl_close($curl);
        }
        $result = json_decode($body, true);
        if (!$ok || $status !== 200 || !is_array($result)) {
            error_log(sprintf('[doctor-media-gateway] status=%d transport=%s', $status, $ok ? 'ok' : 'failed'));
            throw new SupabaseException('Media operation could not be confirmed.',
                in_array($status, [403, 409, 410, 422], true) ? $status : 503,
                apiCode: match ($result['code'] ?? null) {
                    '40001' => '40001', '23505' => '23505', default => null,
                });
        }
        return $result;
    }
}
