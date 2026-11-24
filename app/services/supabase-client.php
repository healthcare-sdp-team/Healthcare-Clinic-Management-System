<?php

declare(strict_types=1);

final class SupabaseException extends RuntimeException
{
}

final class SupabaseClient
{
    private function __construct(
        private string $url,
        #[SensitiveParameter] private string $apiKey,
        private bool $legacyKey,
        private int $connectTimeout,
        private int $timeout
    ) {
    }

    public static function fromEnvironment(): self
    {
        $config = require __DIR__ . '/../config/supabase.php';
        $url = rtrim($config['SUPABASE_URL'], '/');
        $parts = parse_url($url);
        $scheme = $parts['scheme'] ?? '';
        $host = $parts['host'] ?? '';
        $localHttp = $scheme === 'http' && in_array($host, ['localhost', '127.0.0.1', '[::1]'], true);
        if (!filter_var($url, FILTER_VALIDATE_URL) || ($scheme !== 'https' && !$localHttp)
            || array_diff_key($parts, array_flip(['scheme', 'host', 'port']))) {
            throw new SupabaseException('Set SUPABASE_URL to the project API base URL. Use HTTPS or local loopback HTTP.');
        }

        $publishableKey = $config['SUPABASE_PUBLISHABLE_KEY'];
        $legacyKey = $publishableKey === '';
        $apiKey = $legacyKey ? $config['SUPABASE_ANON_KEY'] : $publishableKey;
        $validKey = $legacyKey
            ? self::jwtRole($apiKey) === 'anon'
            : preg_match('/\Asb_publishable_[A-Za-z0-9_-]+\z/', $apiKey) === 1;
        if (!$validKey) {
            throw new SupabaseException('Set SUPABASE_PUBLISHABLE_KEY to a publishable key or SUPABASE_ANON_KEY to a legacy anon key.');
        }

        $connectTimeout = filter_var($config['SUPABASE_CONNECT_TIMEOUT_SECONDS'], FILTER_VALIDATE_INT);
        $timeout = filter_var($config['SUPABASE_TIMEOUT_SECONDS'], FILTER_VALIDATE_INT);
        if ($connectTimeout < 1 || $timeout < $connectTimeout) {
            throw new SupabaseException('Set positive integer timeouts with the request timeout at least as long as the connection timeout.');
        }
        if (!extension_loaded('curl')) {
            throw new SupabaseException('Enable the PHP cURL extension.');
        }

        return new self($url, $apiKey, $legacyKey, $connectTimeout, $timeout);
    }

    /**
     * Send a JSON request to an application-selected Supabase API path.
     * Pass the signed-in user's access token for operations covered by user-level RLS.
     */
    public function request(
        string $method,
        string $path,
        #[SensitiveParameter] mixed $body = null,
        #[SensitiveParameter] ?string $accessToken = null,
        ?string $prefer = null
    ): mixed {
        $method = strtoupper($method);
        if (!in_array($method, ['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE'], true)
            || !preg_match('~\A/(rest|auth|storage)/v1/[^\x00-\x20\x7f#]*\z~', $path)) {
            throw new SupabaseException('Unsupported Supabase API path or HTTP method.');
        }

        $headers = ['apikey: ' . $this->apiKey, 'Accept: application/json'];
        if ($accessToken !== null && self::jwtRole($accessToken) !== 'authenticated') {
            throw new SupabaseException('Expected a Supabase user access token.');
        }
        $bearer = $accessToken ?? ($this->legacyKey ? $this->apiKey : null);
        if ($bearer !== null) {
            $headers[] = 'Authorization: Bearer ' . $bearer;
        }
        if ($prefer !== null) {
            if (preg_match('/[^\x20-\x7e]/', $prefer)) {
                throw new SupabaseException('Invalid Supabase Prefer header.');
            }
            $headers[] = 'Prefer: ' . $prefer;
        }

        $options = [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_NOBODY => $method === 'HEAD',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => $this->connectTimeout,
            CURLOPT_TIMEOUT => $this->timeout,
        ];
        if ($body !== null) {
            try {
                $options[CURLOPT_POSTFIELDS] = json_encode($body, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                throw new SupabaseException('Unable to encode the Supabase request as JSON.');
            }
            $headers[] = 'Content-Type: application/json';
        }
        $options[CURLOPT_HTTPHEADER] = $headers;

        $handle = curl_init($this->url . $path);
        if ($handle === false) {
            throw new SupabaseException('Unable to initialize the Supabase HTTP request.');
        }
        try {
            if (!curl_setopt_array($handle, $options)) {
                throw new SupabaseException('Unable to configure the Supabase HTTP request.');
            }
            $response = curl_exec($handle);
            if ($response === false) {
                $code = curl_errno($handle);
                throw new SupabaseException("Supabase connection failed (cURL error {$code}).");
            }
            $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        } finally {
            curl_close($handle);
        }

        if ($status < 200 || $status >= 300) {
            throw new SupabaseException("Supabase returned HTTP {$status}.", $status);
        }
        if ($response === '') {
            return null;
        }
        try {
            return json_decode($response, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new SupabaseException('Supabase returned invalid JSON.');
        }
    }

    // This checks token type only. Supabase verifies signatures and enforces permissions.
    private static function jwtRole(#[SensitiveParameter] string $token): ?string
    {
        if (!preg_match('/\A[A-Za-z0-9_-]+\.([A-Za-z0-9_-]+)\.[A-Za-z0-9_-]+\z/', $token, $matches)) {
            return null;
        }
        $payload = base64_decode(strtr($matches[1], '-_', '+/'), true);
        $claims = $payload === false ? null : json_decode($payload, true);
        $role = $claims['role'] ?? null;

        return is_string($role) ? $role : null;
    }
}
