<?php

declare(strict_types=1);

class SupabaseException extends RuntimeException
{
    public function __construct(
        string $message,
        int $code = 0,
        ?Throwable $previous = null,
        public readonly ?string $apiCode = null,
        public readonly ?string $apiMessage = null
    ) {
        parent::__construct($message, $code, $previous);
    }
}

final class PasswordCompletionPreflightException extends SupabaseException
{
    public function __construct(public readonly string $category, int $status = 0)
    {
        parent::__construct('Password setup is unavailable.', $status);
    }
}

final class SupabaseClient
{
    private ?\CurlHandle $curlHandle = null;

    private function __construct(
        private string $url,
        #[SensitiveParameter] private string $apiKey,
        private bool $legacyKey,
        private int $connectTimeout,
        private int $timeout,
        #[SensitiveParameter] private string $passwordChangeSecret = '',
        #[SensitiveParameter] private string $patientProvisioningSecret = ''
    ) {
    }

    public function __destruct()
    {
        if ($this->curlHandle !== null) {
            curl_close($this->curlHandle);
            $this->curlHandle = null;
        }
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

        return new self(
            $url,
            $apiKey,
            $legacyKey,
            $connectTimeout,
            $timeout,
            $config['CLINIC_PASSWORD_CHANGE_SECRET'],
            $config['CLINIC_PATIENT_PROVISIONING_SECRET']
        );
    }

    public function assertPasswordCompletionConfigured(): void
    {
        // Null IDs cannot match accounts or sessions, so this probes routing and credentials without a write.
        $key = $this->passwordCompletionKey();
        try {
            if ($this->passwordCompletionRequest(null, null, null, $key) === false) {
                return;
            }
        } catch (SupabaseException $failure) {
            throw new PasswordCompletionPreflightException(
                $failure->getCode() === 0 ? 'rpc_transport_or_response' : 'rpc_http_error',
                $failure->getCode()
            );
        }
        throw new PasswordCompletionPreflightException('rpc_unexpected_result');
    }

    public function completeFirstLoginPasswordChange(
        string $id,
        string $role,
        #[SensitiveParameter] string $verifiedAccessToken
    ): bool {
        $sessionId = self::jwtClaims($verifiedAccessToken)['session_id'] ?? null;
        if (!is_string($sessionId) || !preg_match('/\A[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\z/i', $sessionId)) {
            throw new SupabaseException('Password setup could not confirm the replacement session.');
        }
        return $this->passwordCompletionRequest($id, $role, $sessionId, $this->passwordCompletionKey()) === true;
    }

    private function passwordCompletionRequest(
        ?string $id,
        ?string $role,
        ?string $sessionId,
        #[SensitiveParameter] string $key
    ): mixed {
        // The privileged transport is only available here and only calls this fixed RPC.
        $server = new self($this->url, $key, false, $this->connectTimeout, $this->timeout);
        return $server->request('POST', '/rest/v1/rpc/complete_first_login_password_change', [
            'account_id' => $id, 'expected_role' => $role, 'replacement_session_id' => $sessionId,
        ]);
    }

    private function passwordCompletionKey(): string
    {
        $key = $this->passwordChangeSecret;
        if ($key === '') {
            throw new PasswordCompletionPreflightException('runtime_secret_missing');
        }
        if (!preg_match('/\Asb_secret_[A-Za-z0-9_-]+\z/', $key)) {
            throw new PasswordCompletionPreflightException('runtime_secret_malformed');
        }
        return $key;
    }

    /**
     * Dedicated server-side provisioning transport for verified Patient self-registration.
     */
    private function provisioningAdminClient(): self
    {
        $key = $this->patientProvisioningSecret;
        $isSecretKey = $key !== '' && preg_match('/\Asb_secret_[A-Za-z0-9_-]+\z/', $key) === 1;
        $isLegacyServiceRole = !$isSecretKey && $key !== '' && self::jwtRole($key) === 'service_role';
        if (!$isSecretKey && !$isLegacyServiceRole) {
            throw new SupabaseException('Patient provisioning secret is missing or malformed.', 503);
        }
        return new self($this->url, $key, $isLegacyServiceRole, $this->connectTimeout, $this->timeout);
    }

    public function provisionPatientAccount(array $payload): array
    {
        $result = $this->provisioningAdminClient()->request('POST', '/rest/v1/rpc/provision_patient_account', $payload);
        if (!is_array($result)) {
            throw new SupabaseException('Invalid provisioning RPC response.', 502);
        }
        return $result;
    }

    public function provisionPatientAccountWithPreferences(array $payload): array
    {
        try {
            $result = $this->provisioningAdminClient()->request(
                'POST',
                '/rest/v1/rpc/provision_patient_account_with_preferences',
                $payload
            );
        } catch (SupabaseException $error) {
            if (in_array($error->apiCode, ['PGRST202', '42883'], true)) {
                $hasNonDefaultPreferences = ($payload['p_preferred_clinic_id'] ?? null) !== null
                    || ($payload['p_preferred_service_id'] ?? null) !== null
                    || ($payload['p_appointment_reminders_enabled'] ?? true) !== true
                    || ($payload['p_reminder_lead_hours'] ?? 24) !== 24;
                if ($hasNonDefaultPreferences) {
                    throw new SupabaseException(
                        'Preference-aware provisioning function unavailable.',
                        503,
                        $error,
                        $error->apiCode
                    );
                }
                return $this->provisionPatientAccount([
                    'p_account_id' => $payload['p_account_id'],
                    'p_full_name' => $payload['p_full_name'],
                    'p_date_of_birth' => $payload['p_date_of_birth'],
                    'p_gender' => $payload['p_gender'],
                    'p_contact_number' => $payload['p_contact_number'],
                    'p_address' => $payload['p_address'] ?? '',
                ]);
            }
            throw $error;
        }
        if (!is_array($result)) {
            throw new SupabaseException('Invalid provisioning RPC response.', 502);
        }
        return $result;
    }

    public function listEligiblePreferenceOptionsForRegistration(): array
    {
        $result = $this->provisioningAdminClient()->request(
            'POST',
            '/rest/v1/rpc/list_eligible_preference_options',
            new stdClass()
        );
        if (!is_array($result)) {
            throw new SupabaseException('Invalid preference options response.', 502);
        }
        return $result;
    }

    public function expireStaleRegistrationIntents(string $normalizedEmail): void
    {
        $nowIso = gmdate('Y-m-d\TH:i:s\Z');
        $path = '/rest/v1/patient_registration_intents?email_normalized=eq.' . rawurlencode($normalizedEmail)
            . '&status=in.(initiated,bound)&expires_at=lte.' . rawurlencode($nowIso);
        $this->provisioningAdminClient()->request('PATCH', $path, ['status' => 'expired']);
    }

    public function createRegistrationIntent(
        string $intentId,
        string $normalizedEmail,
        int $ttlSeconds = 86400,
        ?array $pendingPreferences = null
    ): void {
        if (!preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/i', $intentId)) {
            throw new SupabaseException('Invalid intent identifier.', 400);
        }
        $expiresIso = gmdate('Y-m-d\TH:i:s\Z', time() + $ttlSeconds);
        $record = [
            'id' => strtolower($intentId),
            'email_normalized' => $normalizedEmail,
            'status' => 'initiated',
            'expires_at' => $expiresIso,
        ];
        if ($pendingPreferences !== null) {
            $record['pending_preferences'] = $pendingPreferences;
        }
        try {
            $this->provisioningAdminClient()->request(
                'POST',
                '/rest/v1/patient_registration_intents',
                $record,
                null,
                'return=minimal'
            );
        } catch (SupabaseException $error) {
            if ($pendingPreferences !== null && in_array($error->apiCode, ['PGRST204', '42703'], true)) {
                $hasNonDefaultPreferences = ($pendingPreferences['preferred_clinic_id'] ?? null) !== null
                    || ($pendingPreferences['preferred_service_id'] ?? null) !== null
                    || ($pendingPreferences['appointment_reminders_enabled'] ?? true) !== true
                    || ($pendingPreferences['reminder_lead_hours'] ?? 24) !== 24;
                if ($hasNonDefaultPreferences) {
                    throw new SupabaseException(
                        'Registration preference storage unavailable.',
                        503,
                        $error,
                        $error->apiCode
                    );
                }
                unset($record['pending_preferences']);
                $this->provisioningAdminClient()->request(
                    'POST',
                    '/rest/v1/patient_registration_intents',
                    $record,
                    null,
                    'return=minimal'
                );
                return;
            }
            throw $error;
        }
    }

    public function createPatientAuthUserWithIntent(
        string $email,
        #[SensitiveParameter] string $password,
        string $fullName,
        string $intentId,
        bool $directRegistration = false
    ): array {
        $registrationMetadata = [
            'registration_channel' => 'patient_self_signup',
            'registration_intent_id' => strtolower($intentId),
        ];
        if ($directRegistration) {
            $registrationMetadata['patient_direct_registration'] = true;
        }
        $result = $this->provisioningAdminClient()->request('POST', '/auth/v1/admin/users', [
            'email' => $email,
            'password' => $password,
            'email_confirm' => $directRegistration,
            'user_metadata' => ['full_name' => $fullName],
            'app_metadata' => $registrationMetadata,
        ]);
        if (!is_array($result)) {
            throw new SupabaseException('Invalid Auth user creation response.', 502);
        }
        return $result;
    }

    public function revokeUnusedPatientRegistrationIntent(string $intentId): void
    {
        $path = '/rest/v1/patient_registration_intents?id=eq.' . rawurlencode($intentId)
            . '&status=eq.initiated&auth_user_id=is.null';
        $this->provisioningAdminClient()->request('PATCH', $path, [
            'status' => 'revoked',
            'revoked_at' => gmdate('Y-m-d\TH:i:s\Z'),
        ]);
    }

    /** Called after password authentication and exact registration metadata checks. */
    public function renewDirectPatientRegistrationIntent(string $intentId, string $userId): void
    {
        $path = '/rest/v1/patient_registration_intents?id=eq.' . rawurlencode($intentId)
            . '&status=in.(initiated,bound)'
            . '&expires_at=lte.' . rawurlencode(gmdate('Y-m-d\TH:i:s\Z'))
            . '&or=(auth_user_id.is.null,auth_user_id.eq.' . rawurlencode($userId) . ')';
        $this->provisioningAdminClient()->request('PATCH', $path, [
            'expires_at' => gmdate('Y-m-d\TH:i:s\Z', time() + 86400),
        ]);
    }

    public function bindRegistrationIntent(string $intentId, string $authUserId): void
    {
        if (!preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/i', $intentId)
            || !preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/i', $authUserId)) {
            throw new SupabaseException('Invalid identifier for intent binding.', 400);
        }
        $path = '/rest/v1/patient_registration_intents?id=eq.' . strtolower($intentId) . '&status=eq.initiated';
        $this->provisioningAdminClient()->request('PATCH', $path, [
            'auth_user_id' => strtolower($authUserId),
            'status' => 'bound',
            'bound_at' => gmdate('Y-m-d\TH:i:s\Z'),
        ]);
    }

    public function updateRegistrationIntentPreferences(string $intentId, string $authUserId, array $pendingPreferences): void
    {
        if (!preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/i', $intentId)
            || !preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/i', $authUserId)) {
            throw new SupabaseException('Invalid identifier for intent preferences.', 400);
        }
        $nowIso = gmdate('Y-m-d\TH:i:s\Z');
        $path = '/rest/v1/patient_registration_intents?id=eq.' . strtolower($intentId)
            . '&status=in.(initiated,bound)'
            . '&expires_at=gt.' . rawurlencode($nowIso)
            . '&or=(auth_user_id.is.null,auth_user_id.eq.' . strtolower($authUserId) . ')';
        try {
            $rows = $this->provisioningAdminClient()->request(
                'PATCH',
                $path,
                ['pending_preferences' => $pendingPreferences],
                null,
                'return=representation'
            );
        } catch (SupabaseException $error) {
            if (in_array($error->apiCode, ['PGRST204', '42703'], true)) {
                $hasNonDefault = ($pendingPreferences['preferred_clinic_id'] ?? null) !== null
                    || ($pendingPreferences['preferred_service_id'] ?? null) !== null
                    || ($pendingPreferences['appointment_reminders_enabled'] ?? true) !== true
                    || ($pendingPreferences['reminder_lead_hours'] ?? 24) !== 24;
                if ($hasNonDefault) {
                    throw new SupabaseException('Registration preference storage unavailable.', 503, $error, $error->apiCode);
                }
                return;
            }
            throw $error;
        }
        if (!is_array($rows) || count($rows) !== 1) {
            throw new SupabaseException('Registration intent could not be updated.', 409);
        }
    }

    public function sendSignupVerificationEmail(string $email, string $redirectTo): void
    {
        $this->request('POST', '/auth/v1/resend', [
            'type' => 'signup',
            'email' => $email,
            'options' => ['email_redirect_to' => $redirectTo],
        ]);
    }

    public function verifySignupTokenHash(#[SensitiveParameter] string $tokenHash, string $type): array
    {
        $result = $this->request('POST', '/auth/v1/verify', [
            'token_hash' => $tokenHash,
            'type' => $type,
        ]);
        if (!is_array($result)) {
            throw new SupabaseException('Invalid verification response.', 502);
        }
        return $result;
    }

    public function getRegistrationIntentById(string $intentId): ?array
    {
        if (!preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/i', $intentId)) {
            return null;
        }
        $path = '/rest/v1/patient_registration_intents?select=id,auth_user_id,email_normalized,status,expires_at,pending_preferences&id=eq.'
            . strtolower($intentId) . '&limit=1';
        try {
            $rows = $this->provisioningAdminClient()->request('GET', $path);
        } catch (SupabaseException $error) {
            if (!in_array($error->apiCode, ['PGRST204', '42703'], true)) {
                throw $error;
            }
            $fallbackPath = '/rest/v1/patient_registration_intents?select=id,auth_user_id,email_normalized,status,expires_at&id=eq.'
                . strtolower($intentId) . '&limit=1';
            $rows = $this->provisioningAdminClient()->request('GET', $fallbackPath);
        }
        return is_array($rows) && isset($rows[0]) && is_array($rows[0]) ? $rows[0] : null;
    }

    public function getActiveRegistrationIntentByEmail(string $normalizedEmail, ?string $attemptId = null): ?array
    {
        $stateFilter = '&status=in.(initiated,bound)';
        // Direct signup may replay a consumed intent from the same server-side attempt.
        if ($attemptId !== null && preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/i', $attemptId)) {
            $stateFilter = '&or=(status.in.(initiated,bound),and(status.eq.consumed,id.eq.' . strtolower($attemptId) . '))';
        }
        $path = '/rest/v1/patient_registration_intents?select=id,auth_user_id,email_normalized,status,expires_at&email_normalized=eq.'
            . rawurlencode($normalizedEmail) . $stateFilter . '&order=created_at.desc&limit=1';
        $rows = $this->provisioningAdminClient()->request('GET', $path);
        return is_array($rows) && isset($rows[0]) && is_array($rows[0]) ? $rows[0] : null;
    }

    public function getAuthUserById(string $authUserId): ?array
    {
        if (!preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/i', $authUserId)) {
            return null;
        }
        $user = $this->provisioningAdminClient()->request('GET', '/auth/v1/admin/users/' . strtolower($authUserId));
        return is_array($user) ? $user : null;
    }

    public function sendPasswordRecoveryEmail(string $email, string $redirectTo): void
    {
        $this->request(
            'POST',
            '/auth/v1/recover?redirect_to=' . rawurlencode($redirectTo),
            ['email' => $email]
        );
    }

    public function verifyRecoveryTokenHash(#[SensitiveParameter] string $tokenHash): array
    {
        $result = $this->request('POST', '/auth/v1/verify', [
            'token_hash' => $tokenHash,
            'type' => 'recovery',
        ]);
        if (!is_array($result)) {
            throw new SupabaseException('Invalid recovery verification response.', 502);
        }
        return $result;
    }

    public function updateUserPassword(#[SensitiveParameter] string $accessToken, #[SensitiveParameter] string $newPassword): void
    {
        $this->request('PUT', '/auth/v1/user', ['password' => $newPassword], $accessToken);
    }

    public function signOutSession(#[SensitiveParameter] string $accessToken): void
    {
        $this->request('POST', '/auth/v1/logout?scope=global', null, $accessToken);
    }

    /**
     * Send a request to an application-selected Supabase API path.
     * Pass the signed-in user's access token for operations covered by user-level RLS.
     *
     * When $contentType is provided, $body is treated as a raw payload (e.g. binary
     * storage upload) and sent as-is. When omitted, $body is JSON-encoded.
     */
    public function request(
        string $method,
        string $path,
        #[SensitiveParameter] mixed $body = null,
        #[SensitiveParameter] ?string $accessToken = null,
        ?string $prefer = null,
        ?string &$contentRange = null,
        ?int $downloadLimit = null,
        ?string $contentType = null
    ): mixed {
        $method = strtoupper($method);
        if (!in_array($method, ['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE'], true)
            || !preg_match('~\A/(rest|auth|storage)/v1/[^\x00-\x20\x7f#]*\z~', $path)) {
            throw new SupabaseException('Unsupported Supabase API path or HTTP method.');
        }

        if ($downloadLimit !== null && ($downloadLimit < 1 || $downloadLimit > 10485760
            || $method !== 'GET' || $accessToken === null || !str_starts_with($path, '/storage/v1/object/authenticated/'))) {
            throw new SupabaseException('Invalid private media request.');
        }
        $headers = ['apikey: ' . $this->apiKey, 'Accept: ' . ($downloadLimit === null ? 'application/json' : '*/*')];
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
            // Prefer can be comma-separated (e.g., "count=exact,return=minimal")
            foreach (explode(',', $prefer) as $token) {
                $token = trim($token);
                if ($token !== '') {
                    $headers[] = 'Prefer: ' . $token;
                }
            }
        }

        $options = [
            CURLOPT_URL => $this->url . $path,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_NOBODY => $method === 'HEAD',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
            CURLOPT_TCP_KEEPALIVE => 1,
            CURLOPT_CONNECTTIMEOUT => $this->connectTimeout,
            CURLOPT_TIMEOUT => $this->timeout,
        ];
        if ($prefer === 'count=exact') {
            $contentRange = null;
            $options[CURLOPT_HEADERFUNCTION] = static function ($handle, string $line) use (&$contentRange): int {
                if (stripos($line, 'Content-Range:') === 0) {
                    $contentRange = trim(substr($line, strlen('Content-Range:')));
                }
                return strlen($line);
            };
        }
        $download = '';
        if ($downloadLimit !== null) {
            $options[CURLOPT_WRITEFUNCTION] = static function ($handle, string $chunk) use (&$download, $downloadLimit): int {
                if (strlen($download) + strlen($chunk) > $downloadLimit) {
                    return 0;
                }
                $download .= $chunk;
                return strlen($chunk);
            };
        }
        if ($body !== null) {
            if ($contentType !== null) {
                // Raw payload (binary upload, custom content types, etc.)
                if (!is_string($body)) {
                    throw new SupabaseException('Raw body must be a string when a custom Content-Type is set.');
                }
                $options[CURLOPT_POSTFIELDS] = $body;
                $headers[] = 'Content-Type: ' . $contentType;
            } else {
                // JSON (default)
                try {
                    $options[CURLOPT_POSTFIELDS] = json_encode($body, JSON_THROW_ON_ERROR);
                } catch (JsonException) {
                    throw new SupabaseException('Unable to encode the Supabase request as JSON.');
                }
                $headers[] = 'Content-Type: application/json';
            }
        }
        $options[CURLOPT_HTTPHEADER] = $headers;

        if ($this->curlHandle === null) {
            $handle = curl_init();
            if ($handle === false) {
                throw new SupabaseException('Unable to initialize the Supabase HTTP request.');
            }
            $this->curlHandle = $handle;
        } else {
            curl_reset($this->curlHandle);
        }

        $handle = $this->curlHandle;
        if (!curl_setopt_array($handle, $options)) {
            curl_close($handle);
            $this->curlHandle = null;
            throw new SupabaseException('Unable to configure the Supabase HTTP request.');
        }
        $response = curl_exec($handle);
        if ($response === false) {
            $code = curl_errno($handle);
            curl_close($handle);
            $this->curlHandle = null;
            throw new SupabaseException("Supabase connection failed (cURL error {$code}).");
        }
        $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);

        if ($status < 200 || $status >= 300) {
            $error = json_decode($downloadLimit === null ? $response : $download, true);
            $code = $error['code'] ?? null;
            $errorCode = $error['error_code'] ?? null;
            $apiCode = is_string($code) && preg_match('/\A[A-Z0-9]{5,8}\z/', $code)
                ? $code
                : (is_string($errorCode) && preg_match('/\A[a-z0-9_]{3,40}\z/', $errorCode) ? $errorCode : null);
            throw new SupabaseException(
                "Supabase returned HTTP {$status}.",
                $status,
                apiCode: $apiCode,
                apiMessage: is_string($error['message'] ?? null) ? $error['message'] : null
            );
        }
        if ($downloadLimit !== null) {
            return $download;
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
        $role = self::jwtClaims($token)['role'] ?? null;
        return is_string($role) ? $role : null;
    }

    private static function jwtClaims(#[SensitiveParameter] string $token): array
    {
        if (!preg_match('/\A[A-Za-z0-9_-]+\.([A-Za-z0-9_-]+)\.[A-Za-z0-9_-]+\z/', $token, $matches)) {
            return [];
        }
        $payload = base64_decode(strtr($matches[1], '-_', '+/'), true);
        $claims = $payload === false ? null : json_decode($payload, true);
        return is_array($claims) ? $claims : [];
    }
}
