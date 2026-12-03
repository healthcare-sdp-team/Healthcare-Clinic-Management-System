<?php

declare(strict_types=1);

require_once __DIR__ . '/supabase-client.php';
require_once __DIR__ . '/registration-service.php';

class PasswordRecoveryException extends RuntimeException {}

final class PasswordRecoveryValidationException extends PasswordRecoveryException
{
    /** @param array<string, string> $errors */
    public function __construct(
        string $message = 'Validation failed',
        int $code = 422,
        ?Throwable $previous = null,
        private readonly array $errors = []
    ) {
        parent::__construct($message, $code, $previous);
    }

    /** @return array<string, string> */
    public function getErrors(): array
    {
        return $this->errors;
    }
}

final class PasswordRecoverySupabaseException extends PasswordRecoveryException {}

/**
 * Isolated Supabase Auth password recovery workflow.
 * Never sets $_SESSION['auth'] and never exposes whether an email exists.
 */
final class PasswordRecoveryService
{
    private const RECOVERY_TTL_SECONDS = 900;
    private const UUID_PATTERN = '/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/i';

    private ?object $client;
    private ?string $configuredCallbackUrl;
    /** @var list<string>|null */
    private ?array $allowedCallbackOrigins;

    /** @param list<string>|null $allowedCallbackOrigins */
    public function __construct(
        ?object $client = null,
        ?string $configuredCallbackUrl = null,
        ?array $allowedCallbackOrigins = null
    ) {
        if ($client !== null && !method_exists($client, 'request')) {
            throw new InvalidArgumentException('Client must provide a request() method.');
        }
        $this->client = $client;
        $this->configuredCallbackUrl = $configuredCallbackUrl;
        $this->allowedCallbackOrigins = $allowedCallbackOrigins;
    }

    private function getClient(): object
    {
        return $this->client ??= SupabaseClient::fromEnvironment();
    }

    public function validateEmail(string $rawEmail): string
    {
        $email = trim($rawEmail);
        if ($email === '' || strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new PasswordRecoveryValidationException(
                'Enter a valid email address.',
                422,
                null,
                ['email' => 'Enter a valid email address.']
            );
        }
        return strtolower($email);
    }

    public function validateNewPassword(
        #[SensitiveParameter] string $password,
        #[SensitiveParameter] string $confirmPassword
    ): void {
        $errors = [];
        if (!mb_check_encoding($password, 'UTF-8') || mb_strlen($password, 'UTF-8') < 12 || strlen($password) > 72) {
            $errors['password'] = 'Use at least 12 characters and no more than 72 UTF-8 bytes.';
        } elseif ($password !== $confirmPassword) {
            $errors['confirm_password'] = 'Please make sure both passwords are identical.';
        }

        if ($errors !== []) {
            throw new PasswordRecoveryValidationException(
                reset($errors),
                422,
                null,
                $errors
            );
        }
    }

    public function getCallbackUrl(): string
    {
        $config = require __DIR__ . '/../config/supabase.php';
        $rawUrl = $this->configuredCallbackUrl !== null
            ? $this->configuredCallbackUrl
            : (string) ($config['CLINIC_PATIENT_AUTH_CALLBACK_URL'] ?? '');

        $allowedOrigins = $this->allowedCallbackOrigins;
        if ($allowedOrigins === null) {
            $rawAllowed = (string) ($config['CLINIC_PATIENT_AUTH_CALLBACK_ALLOWED_ORIGINS'] ?? '');
            $allowedOrigins = array_values(array_filter(
                array_map('trim', explode(',', $rawAllowed)),
                static fn (string $v): bool => $v !== ''
            ));
        }

        try {
            return RegistrationService::validateTrustedCallbackUrl($rawUrl, $allowedOrigins);
        } catch (RegistrationSupabaseException $exception) {
            throw new PasswordRecoverySupabaseException(
                $exception->getMessage(),
                $exception->getCode(),
                $exception
            );
        }
    }

    public function requestPasswordReset(string $rawEmail): void
    {
        $email = $this->validateEmail($rawEmail);
        $callbackUrl = $this->getCallbackUrl();
        $client = $this->getClient();

        try {
            if (method_exists($client, 'sendPasswordRecoveryEmail')) {
                $client->sendPasswordRecoveryEmail($email, $callbackUrl);
            } else {
                $client->request(
                    'POST',
                    '/auth/v1/recover?redirect_to=' . rawurlencode($callbackUrl),
                    ['email' => $email]
                );
            }
        } catch (SupabaseException $exception) {
            $status = $exception->getCode();
            // Treat 400/404/422 neutrally to prevent account enumeration; surface only transport/5xx errors.
            if ($status >= 500 || $status === 0) {
                throw new PasswordRecoverySupabaseException(
                    'Password recovery service is temporarily unavailable.',
                    $status === 0 ? 503 : $status,
                    $exception
                );
            }
        }
    }

    /**
     * Verify a recovery token_hash and return an isolated recovery session (never an app auth session).
     *
     * @return array{user_id: string, access_token: string, started_at: int, expires_at: int}
     */
    public function verifyRecoveryToken(#[SensitiveParameter] string $tokenHash): array
    {
        if (!preg_match('/\A[A-Za-z0-9._-]{16,512}\z/', $tokenHash)) {
            throw new PasswordRecoverySupabaseException('Invalid recovery token format.', 400);
        }

        $client = $this->getClient();
        try {
            $response = method_exists($client, 'verifyRecoveryTokenHash')
                ? $client->verifyRecoveryTokenHash($tokenHash)
                : $client->request('POST', '/auth/v1/verify', [
                    'token_hash' => $tokenHash,
                    'type' => 'recovery',
                ]);
        } catch (SupabaseException $exception) {
            throw new PasswordRecoverySupabaseException(
                'Invalid or expired recovery link.',
                $exception->getCode() >= 400 ? $exception->getCode() : 400,
                $exception
            );
        }

        $accessToken = is_string($response['access_token'] ?? null) ? $response['access_token'] : '';
        $userId = is_string($response['user']['id'] ?? null) ? strtolower($response['user']['id']) : '';
        $email = is_string($response['user']['email'] ?? null) ? strtolower(trim($response['user']['email'])) : '';
        if ($accessToken === '' || !preg_match(self::UUID_PATTERN, $userId)) {
            throw new PasswordRecoverySupabaseException('Invalid recovery verification response.', 502);
        }

        $now = time();
        return [
            'user_id' => $userId,
            'email' => $email,
            'access_token' => $accessToken,
            'started_at' => $now,
            'expires_at' => $now + self::RECOVERY_TTL_SECONDS,
        ];
    }

    public static function hasValidRecoverySession(mixed $session): bool
    {
        return is_array($session)
            && is_string($session['user_id'] ?? null)
            && preg_match(self::UUID_PATTERN, $session['user_id']) === 1
            && is_string($session['access_token'] ?? null)
            && $session['access_token'] !== ''
            && is_int($session['expires_at'] ?? null)
            && $session['expires_at'] > time();
    }

    private function isVerifiedPatientAccount(#[SensitiveParameter] string $accessToken, string $expectedUserId): bool
    {
        $normalizedUid = strtolower(trim($expectedUserId));
        if ($accessToken === '' || preg_match(self::UUID_PATTERN, $normalizedUid) !== 1) {
            return false;
        }

        $client = $this->getClient();
        try {
            try {
                $rows = $client->request('POST', '/rest/v1/rpc/get_authenticated_account_access', (object) [], $accessToken);
            } catch (SupabaseException $error) {
                if (!in_array($error->apiCode, ['PGRST202', '42883'], true)) {
                    throw $error;
                }
                $rows = $client->request(
                    'GET',
                    '/rest/v1/user_accounts?select=id,role,status&id=eq.' . rawurlencode($normalizedUid),
                    null,
                    $accessToken
                );
            }
        } catch (Throwable $lookupError) {
            error_log('Password reset succeeded for recovery UID prefix ' . substr($normalizedUid, 0, 8) . ', but Patient role verification failed with status ' . (int) $lookupError->getCode() . '.');
            return false;
        }

        $account = is_array($rows) && is_array($rows[0] ?? null) ? $rows[0] : [];
        $accountId = is_string($account['id'] ?? null) ? strtolower(trim($account['id'])) : '';
        $role = is_string($account['role'] ?? null) ? strtolower(trim($account['role'])) : '';
        $status = is_string($account['status'] ?? null) ? strtolower(trim($account['status'])) : '';

        return $accountId !== ''
            && $accountId === $normalizedUid
            && $role === 'patient'
            && $status === 'active';
    }

    public function resetPassword(
        #[SensitiveParameter] string $accessToken,
        #[SensitiveParameter] string $newPassword,
        #[SensitiveParameter] string $confirmPassword,
        string $expectedUserId = ''
    ): bool {
        if ($accessToken === '') {
            throw new PasswordRecoverySupabaseException('Your password reset session has expired.', 401);
        }
        $this->validateNewPassword($newPassword, $confirmPassword);

        $client = $this->getClient();
        try {
            if (method_exists($client, 'updateUserPassword')) {
                $client->updateUserPassword($accessToken, $newPassword);
            } else {
                $client->request('PUT', '/auth/v1/user', ['password' => $newPassword], $accessToken);
            }
        } catch (SupabaseException $exception) {
            $status = $exception->getCode();
            if ($status === 401 || $status === 403) {
                throw new PasswordRecoverySupabaseException('Your password reset link has expired. Request a new one.', 401, $exception);
            }
            throw new PasswordRecoverySupabaseException(
                'Unable to update password. Please try again.',
                $status >= 400 ? $status : 503,
                $exception
            );
        }

        $isVerifiedPatient = $expectedUserId !== ''
            ? $this->isVerifiedPatientAccount($accessToken, $expectedUserId)
            : false;

        // Best-effort global revocation of the recovery session token.
        try {
            if (method_exists($client, 'signOutSession')) {
                $client->signOutSession($accessToken);
            } else {
                $client->request('POST', '/auth/v1/logout?scope=global', null, $accessToken);
            }
        } catch (SupabaseException $revocationError) {
            // Password update already succeeded; log safe status code only and still destroy local recovery session.
            error_log('Password reset succeeded, but best-effort global session revocation failed with status ' . $revocationError->getCode() . '.');
        }

        return $isVerifiedPatient;
    }
}
