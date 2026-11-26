<?php

declare(strict_types=1);

require_once __DIR__ . '/doctor-media-validation.php';
require_once __DIR__ . '/supabase-client.php';

final class DoctorMediaStorage
{
    public function __construct(
        private string $origin,
        #[SensitiveParameter] private string $secret
    ) {
        $parts = parse_url($origin);
        if (!is_array($parts) || empty($parts['host'])
            || array_diff_key($parts, array_flip(['scheme', 'host', 'port']))
            || (($parts['scheme'] ?? '') !== 'https'
                && !(($parts['scheme'] ?? '') === 'http' && $parts['host'] === '127.0.0.1'))
            || !preg_match('/\Asb_secret_[A-Za-z0-9_-]+\z/', $secret)) {
            throw new InvalidArgumentException('Worker Storage configuration is invalid.');
        }
    }

    public function uploadVerified(#[SensitiveParameter] array $slot, #[SensitiveParameter] array $file): string
    {
        $bucket = $slot['bucket'];
        $key = $slot['key'];
        try {
            // An interrupted POST can have succeeded. Confirm the persisted bytes before sealing.
            $this->request('POST', $bucket, $key, $file['content'], $file['mime']);
        } catch (RuntimeException) {
            // The read below distinguishes a persisted upload from a failure.
        }
        [$status, $content] = $this->request('GET', $bucket, $key);
        $digest = hash('sha256', $content);
        if ($status !== 200 || strlen($content) !== $file['bytes'] || !hash_equals($file['digest'], $digest)) {
            throw new RuntimeException('Persisted media did not match the validated file.');
        }
        return $digest;
    }

    public function remove(string $bucket, string $key): bool
    {
        // The batch-delete endpoint returns an empty list for missing objects, making retries safe.
        [$status] = $this->request('DELETE', $bucket, $key);
        return $status >= 200 && $status < 300;
    }

    private function request(
        string $method, string $bucket, string $key,
        #[SensitiveParameter] ?string $content = null, ?string $mime = null
    ): array {
        $uuid = '[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}';
        if (!in_array($bucket, ['doctor-profile-pictures', 'profile-correction-documents'], true)
            || !preg_match("~\A(?:{$uuid}/)?{$uuid}\z~", $key)) {
            throw new InvalidArgumentException('Invalid media object address.');
        }
        $path = '/storage/v1/object/' . ($method === 'GET' ? 'authenticated/' : '') . $bucket;
        if ($method === 'DELETE') {
            $content = json_encode(['prefixes' => [$key]], JSON_THROW_ON_ERROR);
            $mime = 'application/json';
        } else {
            $path .= '/' . $key;
        }
        $headers = ['apikey: ' . $this->secret];
        if ($mime !== null) {
            $headers[] = 'Content-Type: ' . $mime;
        }
        if ($method === 'POST') {
            $headers[] = 'x-upsert: false';
        }
        $response = '';
        $limit = $method === 'GET' ? 10485760 : 65536;
        $handle = curl_init($this->origin . $path);
        $options = [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$response, $limit): int {
                if (strlen($response) + strlen($chunk) > $limit) {
                    return 0;
                }
                $response .= $chunk;
                return strlen($chunk);
            },
        ];
        if ($content !== null) {
            $options[CURLOPT_POSTFIELDS] = $content;
        }
        try {
            if (!curl_setopt_array($handle, $options) || curl_exec($handle) === false) {
                throw new RuntimeException('Worker Storage request failed.');
            }
            return [curl_getinfo($handle, CURLINFO_RESPONSE_CODE), $response];
        } finally {
            curl_close($handle);
        }
    }
}

final class DoctorMediaWorker
{
    public function __construct(
        private PDO $database,
        private SupabaseClient $auth,
        private DoctorMediaStorage $storage,
        private DoctorMediaValidation $validation
    ) {
        if ($database->query('select current_user')->fetchColumn() !== 'doctor_media_worker') {
            throw new RuntimeException('The worker database role is required.');
        }
    }

    public static function fromEnvironment(): self
    {
        $database = new PDO(
            self::setting('DOCTOR_MEDIA_DATABASE_DSN'),
            self::setting('DOCTOR_MEDIA_DATABASE_USER'),
            self::setting('DOCTOR_MEDIA_DATABASE_PASSWORD'),
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]
        );
        $database->exec('set role doctor_media_worker');
        return new self(
            $database,
            SupabaseClient::fromEnvironment(),
            new DoctorMediaStorage(self::setting('DOCTOR_MEDIA_STORAGE_ORIGIN'), self::setting('DOCTOR_MEDIA_STORAGE_SECRET')),
            new DoctorMediaValidation(getenv('DOCTOR_MEDIA_QPDF') ?: null, getenv('DOCTOR_MEDIA_CLAMDSCAN') ?: null)
        );
    }

    private static function setting(string $name): string
    {
        $value = getenv($name);
        if ($value === false || $value === '') {
            throw new RuntimeException('Worker configuration is incomplete.');
        }
        return $value;
    }

    /** Private worker entry. The future HTTP ingress must authenticate, verify CSRF and supply only staged local file paths. */
    public function execute(
        #[SensitiveParameter] string $accessToken,
        string $operation,
        string $kind,
        int $version,
        #[SensitiveParameter] array $files,
        #[SensitiveParameter] ?array $correction = null
    ): array {
        $actor = $this->verifiedSession($accessToken);
        $count = count($files);
        if (!array_is_list($files) || !match ($kind) {
            'picture' => $count === 1 && $correction === null,
            'remove_picture' => $count === 0 && $correction === null,
            'correction' => $count >= 1 && $count <= 3 && $correction !== null,
            default => false,
        }) {
            throw new InvalidArgumentException('Invalid media operation or file count.');
        }
        $processed = [];
        $manifest = [];
        foreach ($files as $file) {
            $data = $this->validation->file($file['path'], $file['name'], $kind === 'picture');
            $processed[] = $data;
            $manifest[] = ['mime' => $data['mime'], 'bytes' => $data['bytes'], 'digest' => $data['digest']];
        }
        $correctionJson = json_encode($correction, JSON_THROW_ON_ERROR);
        $identity = [$operation, ...$actor];
        $reserved = $this->query('select doctor_media_private.reserve(?, ?, ?, ?, ?, ?, ?)', [
            ...$identity, $kind, $version, $correctionJson, json_encode($manifest, JSON_THROW_ON_ERROR),
        ]);
        if ($reserved['state'] === 'committed') {
            return $reserved;
        }
        foreach ($processed as $index => $data) {
            $arguments = [...$identity, $index + 1];
            $this->database->beginTransaction();
            try {
                $slot = $this->query('select doctor_media_private.begin_upload(?, ?, ?, ?)', $arguments);
                if ($slot['state'] === 'committed') {
                    $this->database->commit();
                    return $slot;
                }
                if ($slot['state'] === 'reserved') {
                    $digest = $this->storage->uploadVerified($slot, $data);
                    $this->query('select doctor_media_private.finish_upload(?, ?, ?, ?, ?)', [...$arguments, $digest]);
                }
                $this->database->commit();
            } finally {
                if ($this->database->inTransaction()) {
                    $this->database->rollBack();
                }
            }
        }
        $actor = $this->verifiedSession($accessToken);
        return $this->query('select doctor_media_private.commit_operation(?, ?, ?, ?)', [
            $operation, ...$actor, $correctionJson,
        ]);
    }

    public function cleanup(int $limit = 20): int
    {
        $this->query('select doctor_media_private.expire_operations()');
        $processed = 0;
        for (; $processed < $limit; $processed++) {
            $this->database->beginTransaction();
            try {
                $entry = $this->query('select doctor_media_private.next_cleanup()');
                if ($entry === null) {
                    $this->database->commit();
                    break;
                }
                try {
                    $removed = $this->storage->remove($entry['bucket'], $entry['key']);
                } catch (RuntimeException) {
                    $removed = false;
                }
                $this->query('select doctor_media_private.finish_cleanup(?, ?, ?)', [
                    $entry['bucket'], $entry['key'], $removed ? 'true' : 'false',
                ]);
                $this->database->commit();
            } finally {
                if ($this->database->inTransaction()) {
                    $this->database->rollBack();
                }
            }
        }
        return $processed;
    }

    public function result(#[SensitiveParameter] string $accessToken, string $operation): array
    {
        return $this->query('select doctor_media_private.operation_result(?, ?, ?)', [
            $operation, ...$this->verifiedSession($accessToken),
        ]);
    }

    private function verifiedSession(#[SensitiveParameter] string $token): array
    {
        $user = $this->auth->request('GET', '/auth/v1/user', null, $token);
        $payload = explode('.', $token)[1] ?? '';
        $body = base64_decode(strtr($payload, '-_', '+/'), true);
        $claims = is_string($body) ? json_decode($body, true) : null;
        $id = $user['id'] ?? null;
        $session = $claims['session_id'] ?? null;
        $uuid = '/\A[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\z/i';
        if (!is_string($id) || !preg_match($uuid, $id) || $id !== ($claims['sub'] ?? null)
            || !is_string($session) || !preg_match($uuid, $session)
            || !is_int($claims['exp'] ?? null) || $claims['exp'] <= time()) {
            throw new RuntimeException('Verified Doctor session required.');
        }
        return [$id, $session];
    }

    private function query(string $sql, #[SensitiveParameter] array $parameters = []): ?array
    {
        $statement = $this->database->prepare($sql);
        $statement->execute($parameters);
        $result = $statement->fetchColumn();
        return is_string($result) && $result !== '' ? json_decode($result, true, 512, JSON_THROW_ON_ERROR) : null;
    }
}
