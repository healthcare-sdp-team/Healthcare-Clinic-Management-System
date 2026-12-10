<?php

declare(strict_types=1);

require_once __DIR__ . '/supabase-client.php';
require_once __DIR__ . '/login-limiter.php';

final class AuthDenied extends RuntimeException {}

final class AuthService
{
    public const LOGIN = '/auth/login.php';
    public const PATIENT_LOGIN = '/auth/login.php?patient=1';
    public const RESTRICTED = '/auth/password-required.php';
    public const ROUTES = [
        'admin' => '/admin/index.php',
        'doctor' => '/doctor/index.php',
        'patient' => '/patient/index.php',
        'receptionist' => '/receptionist/index.php',
    ];
    public const IDLE_SECONDS = 1800;
    public const PASSWORD_CHANGE_ROLES = ['admin', 'doctor', 'receptionist'];
    public const NEW_PASSWORD_MAX_BYTES = 72;

    public static function start(): void
    {
        header('Cache-Control: no-store, private');
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        $https = !empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off';
        $loopback = ['127.0.0.1', '::1'];
        $local = PHP_SAPI === 'cli' || (
            in_array($_SERVER['REMOTE_ADDR'] ?? '', $loopback, true)
            && (PHP_SAPI === 'cli-server' || in_array($_SERVER['SERVER_ADDR'] ?? '', $loopback, true))
        );
        if (!$https && !$local) {
            http_response_code(403);
            exit('HTTPS is required.');
        }
        session_name('clinic_session');
        if (!@session_start([
            'use_strict_mode' => 1,
            'use_only_cookies' => 1,
            'cookie_path' => '/',
            'cookie_httponly' => true,
            'cookie_secure' => $https,
            'cookie_samesite' => 'Lax',
            'gc_maxlifetime' => self::IDLE_SECONDS,
        ])) {
            http_response_code(503);
            exit('Sign-in is temporarily unavailable. Try again later.');
        }
    }

    public static function csrf(): string
    {
        return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
    }

    public static function verifyCsrf(): void
    {
        $token = $_POST['csrf'] ?? null;
        if (!is_string($token) || !isset($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $token)) {
            http_response_code(403);
            exit('This request expired. Open the sign-in page and try again.');
        }
    }

    public static function credentials(#[SensitiveParameter] array $input): array
    {
        $email = is_string($input['email'] ?? null) ? trim($input['email']) : '';
        $password = is_string($input['password'] ?? null) ? $input['password'] : '';
        if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Enter a valid email address.');
        }
        if ($password === '' || strlen($password) > 1024) {
            throw new InvalidArgumentException('Enter a password of up to 1024 bytes.');
        }
        return [$email, $password];
    }

    public function __construct(private SupabaseClient $client) {}

    public function login(string $email, #[SensitiveParameter] string $password, ?string $expectedRole = null): array
    {
        $tokens = $this->client->request('POST', '/auth/v1/token?grant_type=password', [
            'email' => $email, 'password' => $password,
        ]);
        $state = self::tokens($tokens);
        try {
            $verifiedUser = is_array($tokens['user'] ?? null) ? $tokens['user'] : null;
            $account = $this->account($state['access'], $verifiedUser);
            if ($expectedRole !== null && $account['role'] !== $expectedRole) {
                throw new AuthDenied();
            }
            if (!session_regenerate_id(true)) {
                throw new RuntimeException('Unable to rotate the session.');
            }
        } catch (Throwable $error) {
            $this->revoke($state['access']);
            throw $error;
        }
        $_SESSION = ['auth' => $state + [
            'id' => $account['id'], 'last' => time(), 'restricted' => $account['must_change_password'],
        ]];
        if ($expectedRole === 'patient') {
            $_SESSION['auth']['patient_entry'] = true;
        }
        return $account;
    }

    private static function tokens(#[SensitiveParameter] mixed $tokens): array
    {
        if (!is_string($tokens['access_token'] ?? null) || $tokens['access_token'] === ''
            || !is_string($tokens['refresh_token'] ?? null) || $tokens['refresh_token'] === ''
            || !is_int($tokens['expires_in'] ?? null) || $tokens['expires_in'] < 1) {
            throw new SupabaseException('Invalid authentication response.');
        }
        return ['access' => $tokens['access_token'], 'refresh' => $tokens['refresh_token'],
            'expires' => time() + $tokens['expires_in']];
    }

    private function account(#[SensitiveParameter] string $access, ?array $verifiedIdentity = null): array
    {
        $identity = $verifiedIdentity ?? $this->client->request('GET', '/auth/v1/user', null, $access);
        $id = $identity['id'] ?? '';
        if (!is_string($id) || !preg_match('/\A[0-9a-f-]{36}\z/i', $id)) {
            throw new AuthDenied();
        }
        try {
            $rows = $this->client->request('POST', '/rest/v1/rpc/get_authenticated_account_access', (object) [], $access);
            $account = is_array($rows) && is_array($rows[0] ?? null) ? $rows[0] : [];
            $hasAccess = $account['has_access'] ?? null;
            if (!is_bool($hasAccess)) {
                throw new AuthDenied();
            }
        } catch (SupabaseException $error) {
            if (!in_array($error->apiCode, ['PGRST202', '42883'], true)) {
                throw $error;
            }
            $accounts = $this->client->request(
                'GET',
                '/rest/v1/user_accounts?select=id,role,status,must_change_password&id=eq.' . $id,
                null,
                $access
            );
            $account = $accounts[0] ?? [];
            $restrictedFallback = $account['must_change_password'] ?? null;
            $hasAccess = $restrictedFallback === false
                ? ($this->client->request('POST', '/rest/v1/rpc/has_application_access', (object) [], $access) === true)
                : false;
        }
        $role = $account['role'] ?? '';
        $restricted = $account['must_change_password'] ?? null;
        if (($account['id'] ?? null) !== $id || ($account['status'] ?? null) !== 'active'
            || !is_string($role) || !isset(self::ROUTES[$role]) || !is_bool($restricted)
            || ($restricted && !in_array($role, self::PASSWORD_CHANGE_ROLES, true))
            || (!$restricted && $hasAccess !== true)) {
            throw new AuthDenied();
        }
        unset($account['has_access']);
        $account['email'] = is_string($identity['email'] ?? null) ? $identity['email'] : null;
        return $account;
    }

    public function current(): array
    {
        $state = $_SESSION['auth'] ?? null;
        if (!$state || time() - $state['last'] >= self::IDLE_SECONDS) {
            self::clear();
            throw new AuthDenied();
        }
        try {
            if ($state['expires'] <= time() + 30) {
                $state = $this->refresh($state);
            }
            $account = $this->account($state['access']);
            if ($account['id'] !== $state['id']
                || (($state['restricted'] ?? false) && !$account['must_change_password'])) {
                throw new AuthDenied();
            }
        } catch (AuthDenied | SupabaseException $error) {
            self::clear();
            throw $error;
        }
        $state['last'] = time();
        $state['restricted'] = $account['must_change_password'];
        $_SESSION['auth'] = $state;
        return $account;
    }

    public static function firstLoginPasswords(#[SensitiveParameter] array $input): array
    {
        $values = [];
        foreach (['current_password', 'new_password', 'confirm_password'] as $field) {
            $value = $input[$field] ?? null;
            if (!is_string($value) || $value === '') {
                throw new InvalidArgumentException('Enter all three password fields.');
            }
            $values[] = $value;
        }
        [$current, $new, $confirmation] = $values;
        if (strlen($current) > 1024 || !mb_check_encoding($current, 'UTF-8')) {
            throw new InvalidArgumentException('Enter a valid current password.');
        }
        if (strlen($new) > self::NEW_PASSWORD_MAX_BYTES || !mb_check_encoding($new, 'UTF-8')
            || mb_strlen($new, 'UTF-8') < 12) {
            throw new InvalidArgumentException('Use at least 12 characters and no more than 72 UTF-8 bytes.');
        }
        if ($new === $current) {
            throw new InvalidArgumentException('Choose a new password that differs from your current password.');
        }
        if ($new !== $confirmation) {
            throw new InvalidArgumentException('Your new passwords do not match.');
        }
        return [$current, $new];
    }

    public function changeFirstLoginPassword(
        #[SensitiveParameter] string $current,
        #[SensitiveParameter] string $new,
        string $correlationId
    ): array {
        $id = $_SESSION['auth']['id'] ?? throw new AuthDenied();
        $stage = 'account_lock_or_rate_limit';
        try {
            return LoginLimiter::attempt('first-login:' . $id, function () use ($id, $current, $new, &$stage): array {
                $stage = 'account_revalidation';
                // Recheck after acquiring the per-account lock, including across PHP sessions.
                $account = $this->current();
                if ($account['id'] !== $id || !$account['must_change_password']
                    || !in_array($account['role'], self::PASSWORD_CHANGE_ROLES, true)) {
                    throw new AuthDenied();
                }
                $originalAccess = $_SESSION['auth']['access'];
                $stage = 'rpc_preflight';
                $this->client->assertPasswordCompletionConfigured();
                $stage = 'account_identity';
                $identity = $this->client->request('GET', '/auth/v1/user', null, $_SESSION['auth']['access']);
                $email = $identity['email'] ?? null;
                if (($identity['id'] ?? null) !== $id || !is_string($email) || $email === '') {
                    throw new AuthDenied();
                }

                try {
                    $stage = 'current_password_verification';
                    $proof = $this->passwordSession($id, $email, $current);
                } catch (SupabaseException $error) {
                    if (in_array($error->getCode(), [400, 401, 403, 422], true)) {
                        throw new SupabaseException('The current password is incorrect.', 401, $error);
                    }
                    throw $error;
                }

                try {
                    try {
                        $stage = 'auth_password_update';
                        $updated = $this->client->request('PUT', '/auth/v1/user', [
                            'password' => $new, 'current_password' => $current,
                        ], $proof['access']);
                    } catch (SupabaseException $error) {
                        if (in_array($error->getCode(), [400, 401, 403, 422], true)) {
                            throw new SupabaseException('Supabase declined the password update. Check the current password and choose a new password that meets the password policy.', 422, $error);
                        }
                        throw $error;
                    }
                    if (($updated['id'] ?? null) !== $id) {
                        throw new SupabaseException('Password update could not be confirmed.');
                    }
                    $fresh = null;
                    $installed = false;
                    try {
                        $stage = 'replacement_sign_in';
                        $fresh = $this->passwordSession($id, $email, $new);
                        $stage = 'replacement_account_verification';
                        $freshAccount = $this->account($fresh['access']);
                        if ($freshAccount['role'] !== $account['role'] || !$freshAccount['must_change_password']) {
                            throw new AuthDenied();
                        }
                        $stage = 'php_session_rotation';
                        if (!session_regenerate_id(true)) {
                            throw new RuntimeException('Unable to rotate the session.');
                        }
                        $_SESSION = ['auth' => $fresh + ['id' => $id, 'last' => time(), 'restricted' => false]];
                        $installed = true;
                        $stage = 'completion_rpc';
                        if (!$this->client->completeFirstLoginPasswordChange($id, $account['role'], $fresh['access'])) {
                            throw new RuntimeException('Password completion was not confirmed.');
                        }
                        $stage = 'completed_account_reload';
                        $completed = $this->current();
                        if ($completed['must_change_password']) {
                            throw new RuntimeException('Password completion was not confirmed.');
                        }
                    } catch (Throwable $failure) {
                        if ($installed && isset($_SESSION['auth'])) {
                            $_SESSION['auth']['restricted'] = true;
                        }
                        throw new SupabaseException('Password updated, but setup could not be confirmed. Use your updated password as the current password and choose a different new password when retrying.', 409, $failure);
                    } finally {
                        if ($fresh !== null && (!$installed || !isset($_SESSION['auth']))) {
                            $this->revoke($fresh['access']);
                        }
                    }
                } finally {
                    $this->revoke($proof['access']);
                }
                $stage = 'session_termination';
                $this->revoke($originalAccess);
                $this->logout();
                return $completed;
            });
        } catch (Throwable $failure) {
            $cause = $failure->getPrevious() ?? $failure;
            $category = match (true) {
                $cause instanceof PasswordCompletionPreflightException => $cause->category,
                $cause instanceof AuthDenied => 'access_denied',
                $cause instanceof SupabaseException => 'supabase_request_or_verification',
                default => 'local_operation_failed',
            };
            $status = $cause instanceof SupabaseException ? $cause->getCode() : 0;
            error_log(sprintf('[password_setup] reference=%s stage=%s category=%s http_status=%d',
                $correlationId, $stage, $category, $status));
            throw $failure;
        }
    }

    private function passwordSession(string $id, string $email, #[SensitiveParameter] string $password): array
    {
        $response = $this->client->request('POST', '/auth/v1/token?grant_type=password', [
            'email' => $email, 'password' => $password,
        ]);
        $state = self::tokens($response);
        if (($response['user']['id'] ?? null) !== $id) {
            $this->revoke($state['access']);
            throw new AuthDenied();
        }
        return $state;
    }

    private function refresh(#[SensitiveParameter] array $state): array
    {
        return self::tokens($this->client->request('POST', '/auth/v1/token?grant_type=refresh_token', [
            'refresh_token' => $state['refresh'],
        ])) + $state;
    }

    private function revoke(#[SensitiveParameter] string $access): void
    {
        try {
            $this->client->request('POST', '/auth/v1/logout?scope=local', null, $access);
        } catch (SupabaseException) {
            // Local logout still completes if the remote session cannot be revoked.
        }
    }

    public function logout(): void
    {
        try {
            if (isset($_SESSION['auth'])) {
                $state = $_SESSION['auth'];
                if ($state['expires'] <= time() + 30) {
                    $state = $this->refresh($state);
                }
                $this->revoke($state['access']);
            }
        } catch (SupabaseException) {
            // Refresh may already have expired or been revoked.
        } finally {
            self::clear();
        }
    }

    public static function clear(): void
    {
        $_SESSION = [];
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }
        if (ini_get('session.use_cookies') && !headers_sent()) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires' => time() - 3600, 'path' => $params['path'], 'secure' => $params['secure'],
                'httponly' => true, 'samesite' => 'Lax',
            ]);
        }
        session_destroy();
    }

    public static function destination(array $account): string
    {
        return $account['must_change_password'] ? self::RESTRICTED : self::ROUTES[$account['role']];
    }
}

