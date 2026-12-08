<?php

declare(strict_types=1);

require_once __DIR__ . '/supabase-client.php';

class RegistrationException extends RuntimeException {}

final class RegistrationValidationException extends RegistrationException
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

final class RegistrationSupabaseException extends RegistrationException {}

final class RegistrationService
{
    private const REGISTRATION_FIELDS = [
        'full_name',
        'date_of_birth',
        'gender',
        'phone',
        'email',
        'address',
    ];

    private const GENDERS = ['Male', 'Female', 'Other'];
    public const REMINDER_LEAD_HOURS = [1, 2, 6, 12, 24, 48, 72];
    public const DEFAULT_REMINDER_LEAD_HOURS = 24;
    private const UUID_PATTERN = '/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/i';
    private const ALLOWED_VERIFY_TYPES = ['signup', 'email'];

    private ?object $client;
    private ?string $configuredCallbackUrl;
    /** @var list<string>|null */
    private ?array $allowedCallbackOrigins;

    /** @param list<string>|null $allowedCallbackOrigins */
    public function __construct(?object $client = null, ?string $configuredCallbackUrl = null, ?array $allowedCallbackOrigins = null)
    {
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

    public function generateIntentId(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }

    public function getEligiblePreferenceOptions(): array
    {
        try {
            $client = $this->getClient();
            $raw = method_exists($client, 'listEligiblePreferenceOptionsForRegistration')
                ? $client->listEligiblePreferenceOptionsForRegistration()
                : $client->request('POST', '/rest/v1/rpc/list_eligible_preference_options', new stdClass());
        } catch (SupabaseException|RuntimeException) {
            return ['available' => false, 'clinics' => [], 'services' => []];
        }

        if (!is_array($raw)) {
            return ['available' => false, 'clinics' => [], 'services' => []];
        }

        $normalize = function (mixed $items): array {
            if (!is_array($items)) {
                return [];
            }
            $out = [];
            foreach ($items as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $id = is_string($item['id'] ?? null) ? strtolower(trim($item['id'])) : '';
                $name = is_string($item['name'] ?? null) ? trim($item['name']) : '';
                if (preg_match(self::UUID_PATTERN, $id) && $name !== '') {
                    $out[$id] = $name;
                }
            }
            return $out;
        };

        return [
            'available' => true,
            'clinics' => $normalize($raw['clinics'] ?? []),
            'services' => $normalize($raw['services'] ?? []),
        ];
    }

    /**
     * Validates optional appointment preferences for registration and completion.
     *
     * @return array{values: array<string, mixed>, errors: array<string, string>}
     */
    public function validatePreferenceInput(array $input, ?array $eligibleCatalog = null): array
    {
        $errors = [];
        $formSubmitted = ($input['preferences_submitted'] ?? null) === '1';

        $clinicRaw = $input['preferred_clinic_id'] ?? null;
        $clinicId = null;
        if ($clinicRaw !== null && $clinicRaw !== '') {
            if (!is_string($clinicRaw)) {
                $errors['preferred_clinic_id'] = 'Select a valid preferred clinic.';
            } else {
                $trimmed = strtolower(trim($clinicRaw));
                if ($trimmed !== '') {
                    if (!preg_match(self::UUID_PATTERN, $trimmed)) {
                        $errors['preferred_clinic_id'] = 'Select a valid preferred clinic.';
                    } elseif ($eligibleCatalog !== null && ($eligibleCatalog['available'] ?? false) === true
                        && !isset($eligibleCatalog['clinics'][$trimmed])) {
                        $errors['preferred_clinic_id'] = 'Selected preferred clinic is no longer available.';
                    } else {
                        $clinicId = $trimmed;
                    }
                }
            }
        }

        $serviceRaw = $input['preferred_service_id'] ?? null;
        $serviceId = null;
        if ($serviceRaw !== null && $serviceRaw !== '') {
            if (!is_string($serviceRaw)) {
                $errors['preferred_service_id'] = 'Select a valid preferred consultation type.';
            } else {
                $trimmed = strtolower(trim($serviceRaw));
                if ($trimmed !== '') {
                    if (!preg_match(self::UUID_PATTERN, $trimmed)) {
                        $errors['preferred_service_id'] = 'Select a valid preferred consultation type.';
                    } elseif ($eligibleCatalog !== null && ($eligibleCatalog['available'] ?? false) === true
                        && !isset($eligibleCatalog['services'][$trimmed])) {
                        $errors['preferred_service_id'] = 'Selected preferred consultation type is no longer available.';
                    } else {
                        $serviceId = $trimmed;
                    }
                }
            }
        }

        $remindersEnabled = true;
        if (array_key_exists('appointment_reminders_enabled', $input)) {
            $rawRem = $input['appointment_reminders_enabled'];
            if (is_bool($rawRem)) {
                $remindersEnabled = $rawRem;
            } elseif (is_string($rawRem)) {
                $norm = strtolower(trim($rawRem));
                if (in_array($norm, ['1', 'true', 'on', 'yes'], true)) {
                    $remindersEnabled = true;
                } elseif (in_array($norm, ['0', 'false', 'off', 'no', ''], true)) {
                    $remindersEnabled = false;
                } else {
                    $errors['appointment_reminders_enabled'] = 'Select a valid appointment reminder preference.';
                }
            } else {
                $errors['appointment_reminders_enabled'] = 'Select a valid appointment reminder preference.';
            }
        } elseif ($formSubmitted) {
            $remindersEnabled = false;
        }

        $leadRaw = $input['reminder_lead_hours'] ?? null;
        $leadHours = $remindersEnabled ? self::DEFAULT_REMINDER_LEAD_HOURS : null;

        if (!$remindersEnabled) {
            if (!$formSubmitted && $leadRaw !== null && $leadRaw !== '') {
                $errors['reminder_lead_hours'] = 'Reminder lead time must be empty when reminders are disabled.';
            }
            $leadHours = null;
        } elseif ($leadRaw !== null && $leadRaw !== '') {
            if (is_int($leadRaw) && in_array($leadRaw, self::REMINDER_LEAD_HOURS, true)) {
                $leadHours = $leadRaw;
            } elseif (is_string($leadRaw) && in_array(trim($leadRaw), ['1', '2', '6', '12', '24', '48', '72'], true)) {
                $leadHours = (int) trim($leadRaw);
            } else {
                $errors['reminder_lead_hours'] = 'Select a valid reminder lead time.';
            }
        }

        return [
            'values' => [
                'preferred_clinic_id' => $clinicId,
                'preferred_service_id' => $serviceId,
                'appointment_reminders_enabled' => $remindersEnabled,
                'reminder_lead_hours' => $leadHours,
            ],
            'errors' => $errors,
        ];
    }

    public function validateProfileFields(array $input, bool $requireEmail = false, ?array $eligibleCatalog = null): array
    {
        $values = [];
        $errors = [];

        foreach (self::REGISTRATION_FIELDS as $field) {
            $values[$field] = is_string($input[$field] ?? null) ? trim($input[$field]) : '';
        }

        if ($values['full_name'] === '' || mb_strlen($values['full_name']) > 100) {
            $errors['full_name'] = 'Enter a valid full name.';
        }

        $dob = DateTimeImmutable::createFromFormat('!Y-m-d', $values['date_of_birth']);
        if (!$dob || $dob->format('Y-m-d') !== $values['date_of_birth'] || $dob > new DateTimeImmutable('today') || $dob->format('Y') === '0000') {
            $errors['date_of_birth'] = 'Enter a valid date of birth.';
        }

        if (!in_array($values['gender'], self::GENDERS, true)) {
            $errors['gender'] = 'Select your gender.';
        }

        if (!preg_match('/^\+?[0-9]{9,15}$/', $values['phone'])) {
            $errors['phone'] = 'Enter a valid phone number.';
        }

        if ($requireEmail && (strlen($values['email']) > 254 || !filter_var($values['email'], FILTER_VALIDATE_EMAIL))) {
            $errors['email'] = 'Enter a valid email address.';
        }

        if (mb_strlen($values['address']) > 500) {
            $errors['address'] = 'Address must not exceed 500 characters.';
        }

        $prefValidation = $this->validatePreferenceInput($input, $eligibleCatalog);
        if ($prefValidation['errors'] !== []) {
            $errors = array_merge($errors, $prefValidation['errors']);
        }

        if ($errors !== []) {
            throw new RegistrationValidationException('Validation failed', 422, null, $errors);
        }

        return [
            'full_name' => $values['full_name'],
            'date_of_birth' => $values['date_of_birth'],
            'gender' => $values['gender'],
            'contact_number' => $values['phone'],
            'email' => $values['email'],
            'address' => $values['address'],
        ] + $prefValidation['values'];
    }

    public function validate(array $input, ?array $eligibleCatalog = null): array
    {
        $errors = [];
        try {
            $profile = $this->validateProfileFields($input, true, $eligibleCatalog);
        } catch (RegistrationValidationException $e) {
            $errors = $e->getErrors();
            $profile = [];
        }

        $password = is_string($input['password'] ?? null) ? $input['password'] : '';
        $confirmPassword = is_string($input['confirm_password'] ?? null) ? $input['confirm_password'] : '';

        if (!mb_check_encoding($password, 'UTF-8') || mb_strlen($password, 'UTF-8') < 12 || strlen($password) > 72) {
            $errors['password'] = 'Use at least 12 characters and no more than 72 UTF-8 bytes.';
        }

        if ($password !== $confirmPassword) {
            $errors['confirm_password'] = 'Passwords do not match.';
        }

        if ($errors !== []) {
            throw new RegistrationValidationException('Validation failed', 422, null, $errors);
        }

        return $profile + ['password' => $password];
    }

    public function registerDirect(#[SensitiveParameter] array $validated, string $attemptId): void
    {
        $client = $this->getClient();
        $email = strtolower(trim($validated['email']));
        $preferences = array_intersect_key($validated, array_flip([
            'preferred_clinic_id',
            'preferred_service_id',
            'appointment_reminders_enabled',
            'reminder_lead_hours',
        ]));

        try {
            $intent = $client->getActiveRegistrationIntentByEmail($email, $attemptId);
            if ($intent === null) {
                $client->createRegistrationIntent($attemptId, $email, 86400, $preferences);
                try {
                    $user = $client->createPatientAuthUserWithIntent(
                        $email, $validated['password'], $validated['full_name'], $attemptId, true
                    );
                } catch (SupabaseException $error) {
                    // A definitive duplicate on a fresh attempt did not create an Auth user.
                    // Keep the intent after an ambiguous failure so a retry can reconcile it.
                    if (in_array($error->apiCode, ['email_exists', 'user_already_exists'], true)) {
                        $client->revokeUnusedPatientRegistrationIntent($attemptId);
                    }
                    throw $error;
                }
                $intentId = $attemptId;
            } else {
                $intentId = (string) ($intent['id'] ?? '');
                $user = $this->authenticateDirectRegistration($client, $email, $validated['password']);
                if ($user === null) {
                    if (($intent['status'] ?? null) !== 'initiated' || ($intent['auth_user_id'] ?? null) !== null) {
                        throw new RegistrationSupabaseException('Registration cannot be resumed', 409);
                    }
                    if ($intentId !== $attemptId) {
                        $storedIntent = $client->getRegistrationIntentById($intentId);
                        $expiry = strtotime((string) ($storedIntent['expires_at'] ?? ''));
                        $storedPreferences = $storedIntent['pending_preferences'] ?? null;
                        $requestedPreferences = $preferences;
                        if (is_array($storedPreferences)) {
                            ksort($storedPreferences);
                            ksort($requestedPreferences);
                        }
                        if ($expiry === false || $expiry > time()
                            || ($storedIntent['status'] ?? null) !== 'initiated'
                            || ($storedIntent['auth_user_id'] ?? null) !== null
                            || ($storedIntent['email_normalized'] ?? null) !== $email
                            || $storedPreferences !== $requestedPreferences) {
                            throw new RegistrationSupabaseException('Registration cannot be resumed', 409);
                        }
                    }
                    // Reuse the original intent so a delayed Auth response cannot bind an obsolete intent.
                    // Auth's unique email constraint arbitrates concurrent identity creation.
                    try {
                        $user = $client->createPatientAuthUserWithIntent(
                            $email, $validated['password'], $validated['full_name'], $intentId, true
                        );
                    } catch (SupabaseException $creationError) {
                        // A concurrent request may have created this identity before this response failed.
                        $user = $this->authenticateDirectRegistration($client, $email, $validated['password']);
                        if ($user === null) {
                            throw $creationError;
                        }
                    }
                }
            }

            $userId = $user['id'] ?? null;
            $metadata = $user['app_metadata'] ?? null;
            if (!is_string($userId) || !preg_match(self::UUID_PATTERN, $userId)
                || !is_string($user['email'] ?? null) || strtolower(trim($user['email'])) !== $email
                || empty($user['email_confirmed_at']) || !is_array($metadata)
                || ($metadata['registration_channel'] ?? null) !== 'patient_self_signup'
                || ($metadata['patient_direct_registration'] ?? null) !== true
                || ($metadata['registration_intent_id'] ?? null) !== $intentId) {
                throw new RegistrationSupabaseException('Registration identity unavailable', 409);
            }

            if ($intent !== null) {
                $storedIntent = $client->getRegistrationIntentById($intentId);
                if ($storedIntent === null || ($storedIntent['email_normalized'] ?? null) !== $email
                    || !in_array($storedIntent['status'] ?? null, ['initiated', 'bound', 'consumed'], true)
                    || (($storedIntent['auth_user_id'] ?? null) !== null && $storedIntent['auth_user_id'] !== $userId)) {
                    throw new RegistrationSupabaseException('Registration cannot be resumed', 409);
                }
                if ($storedIntent['status'] !== 'consumed') {
                    $client->renewDirectPatientRegistrationIntent($intentId, $userId);
                }
                // Reuse the choices bound to this Auth identity before the first provisioning attempt.
                $preferences = is_array($storedIntent['pending_preferences'] ?? null)
                    ? $storedIntent['pending_preferences'] : [];
            }

            $profile = array_replace($validated, $preferences, ['user_id' => $userId]);
            unset($profile['password']);
            $result = $this->provisionAccount($profile);
            if (($result['account_id'] ?? null) !== $userId) {
                throw new RegistrationSupabaseException('Unexpected registration account', 502);
            }
        } catch (SupabaseException $error) {
            $status = $error->getCode();
            if (in_array($error->apiCode, ['email_exists', 'user_already_exists'], true)) {
                $status = 409;
            }
            throw new RegistrationSupabaseException(
                'Unable to complete Patient registration',
                in_array($status, [409, 422], true) ? 409 : 503,
                $error
            );
        }
    }

    private function authenticateDirectRegistration(object $client, string $email, #[SensitiveParameter] string $password): ?array
    {
        try {
            $tokens = $client->request('POST', '/auth/v1/token?grant_type=password', [
                'email' => $email,
                'password' => $password,
            ]);
        } catch (SupabaseException $error) {
            if ($error->apiCode === 'invalid_credentials') {
                return null;
            }
            if ($error->apiCode === 'email_not_confirmed') {
                throw new RegistrationSupabaseException('Registration cannot be resumed', 409, $error);
            }
            throw $error;
        }
        $token = $tokens['access_token'] ?? null;
        if (!is_string($token) || $token === '') {
            throw new RegistrationSupabaseException('Invalid registration authentication response', 502);
        }
        try {
            $user = $client->request('GET', '/auth/v1/user', null, $token);
            return is_array($user) ? $user : null;
        } finally {
            $this->revokeTemporaryToken($client, $token, localOnly: true);
        }
    }

    /**
     * Approved V2 Registration Flow:
     * 1. Persist 'initiated' intent BEFORE Auth creation.
     * 2. Create Auth user via POST /auth/v1/admin/users with creation-time app_metadata.
     * 3. Bind exact returned Auth UID to intent.
     * 4. Send confirmation email via POST /auth/v1/resend.
     */
    public function signUp(array $validated): array
    {
        $callbackUrl = $this->getCallbackUrl();
        $client = $this->getClient();
        $normalizedEmail = strtolower(trim((string) $validated['email']));
        $intentId = $this->generateIntentId();

        $pendingPreferences = [
            'preferred_clinic_id' => $validated['preferred_clinic_id'] ?? null,
            'preferred_service_id' => $validated['preferred_service_id'] ?? null,
            'appointment_reminders_enabled' => (bool) ($validated['appointment_reminders_enabled'] ?? true),
            'reminder_lead_hours' => ($validated['appointment_reminders_enabled'] ?? true)
                ? (int) ($validated['reminder_lead_hours'] ?? self::DEFAULT_REMINDER_LEAD_HOURS)
                : null,
        ];

        try {
            if (method_exists($client, 'expireStaleRegistrationIntents')) {
                $client->expireStaleRegistrationIntents($normalizedEmail);
            }
            if (method_exists($client, 'createRegistrationIntent')) {
                $paramCount = (new ReflectionMethod($client, 'createRegistrationIntent'))->getNumberOfParameters();
                if ($paramCount >= 4) {
                    $client->createRegistrationIntent($intentId, $normalizedEmail, 86400, $pendingPreferences);
                } else {
                    $client->createRegistrationIntent($intentId, $normalizedEmail);
                }
            }
        } catch (SupabaseException $error) {
            $status = $error->getCode();
            if ($status === 409) {
                throw new RegistrationSupabaseException('Duplicate or active registration', 409, $error);
            }
            throw new RegistrationSupabaseException('Unable to initiate registration', ($status >= 400 && $status < 600) ? $status : 503, $error);
        }

        try {
            if (method_exists($client, 'createPatientAuthUserWithIntent')) {
                $user = $client->createPatientAuthUserWithIntent(
                    $normalizedEmail,
                    $validated['password'],
                    $validated['full_name'] ?? '',
                    $intentId
                );
            } else {
                // Mock-client fallback when injected test double only implements request()
                $resp = $client->request('POST', '/auth/v1/admin/users', [
                    'email' => $normalizedEmail,
                    'password' => $validated['password'],
                    'email_confirm' => false,
                    'user_metadata' => ['full_name' => $validated['full_name'] ?? ''],
                    'app_metadata' => [
                        'registration_channel' => 'patient_self_signup',
                        'registration_intent_id' => $intentId,
                    ],
                ]);
                $user = is_array($resp) && isset($resp['user']) ? $resp['user'] : $resp;
            }
        } catch (SupabaseException $error) {
            $status = $error->getCode();
            throw new RegistrationSupabaseException('Registration request failed', ($status >= 400 && $status < 600) ? $status : 502, $error);
        }

        $userId = is_array($user) ? ($user['id'] ?? null) : null;
        if (!is_string($userId) || !preg_match(self::UUID_PATTERN, $userId)) {
            throw new RegistrationSupabaseException('Invalid Auth user creation response', 502);
        }

        // Verify creation-time metadata matches our intent when returned
        if (isset($user['app_metadata']) && is_array($user['app_metadata'])) {
            if (($user['app_metadata']['registration_channel'] ?? null) !== 'patient_self_signup'
                || ($user['app_metadata']['registration_intent_id'] ?? null) !== $intentId) {
                throw new RegistrationSupabaseException('Auth identity metadata mismatch', 502);
            }
        }

        if (method_exists($client, 'bindRegistrationIntent')) {
            try {
                $client->bindRegistrationIntent($intentId, $userId);
            } catch (SupabaseException) {
                // Safe: Auth user already carries creation-time registration_intent_id;
                // provision_patient_account() will atomically bind 'initiated' -> 'bound' -> 'consumed'.
            }
        }

        $emailSent = true;
        try {
            if (method_exists($client, 'sendSignupVerificationEmail')) {
                $client->sendSignupVerificationEmail($normalizedEmail, $callbackUrl);
            } else {
                $client->request('POST', '/auth/v1/resend', [
                    'type' => 'signup',
                    'email' => $normalizedEmail,
                    'options' => ['email_redirect_to' => $callbackUrl],
                ]);
            }
        } catch (SupabaseException) {
            // Do not fail registration or create duplicate Auth user if email delivery transiently fails.
            $emailSent = false;
        }

        return [
            'intent_id' => $intentId,
            'user_id' => strtolower($userId),
            'email' => $normalizedEmail,
            'requires_verification' => true,
            'email_sent' => $emailSent,
        ];
    }

    /**
     * Safely resends a signup verification email only for an existing, unconfirmed
     * Patient self-signup account with an active, unexpired registration intent.
     * Never creates duplicate Auth users or profiles, and never leaks account status.
     */
    public function resendVerificationEmail(string $email): bool
    {
        $normalizedEmail = strtolower(trim($email));
        if ($normalizedEmail === '' || strlen($normalizedEmail) > 254 || !filter_var($normalizedEmail, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        $client = $this->getClient();
        $callbackUrl = $this->getCallbackUrl();

        try {
            if (method_exists($client, 'getActiveRegistrationIntentByEmail')) {
                $intent = $client->getActiveRegistrationIntentByEmail($normalizedEmail);
                if (!is_array($intent)) {
                    return false;
                }
                $status = $intent['status'] ?? '';
                if (!in_array($status, ['initiated', 'bound'], true)) {
                    return false;
                }
                if (is_string($intent['expires_at'] ?? null) && strtotime($intent['expires_at']) <= time()) {
                    return false;
                }
                $authUserId = $intent['auth_user_id'] ?? null;
                if (is_string($authUserId) && preg_match(self::UUID_PATTERN, $authUserId) && method_exists($client, 'getAuthUserById')) {
                    $user = $client->getAuthUserById($authUserId);
                    if (!is_array($user)) {
                        return false;
                    }
                    $confirmedAt = $user['email_confirmed_at'] ?? null;
                    $channel = is_array($user['app_metadata'] ?? null) ? ($user['app_metadata']['registration_channel'] ?? null) : null;
                    if ((is_string($confirmedAt) && $confirmedAt !== '') || $channel !== 'patient_self_signup') {
                        return false;
                    }
                }
            }

            if (method_exists($client, 'sendSignupVerificationEmail')) {
                $client->sendSignupVerificationEmail($normalizedEmail, $callbackUrl);
            } else {
                $client->request('POST', '/auth/v1/resend', [
                    'type' => 'signup',
                    'email' => $normalizedEmail,
                    'options' => ['email_redirect_to' => $callbackUrl],
                ]);
            }
            return true;
        } catch (SupabaseException) {
            return false;
        }
    }

    /**
     * Verifies a single-use token_hash via POST /auth/v1/verify, validates the Auth identity
     * and creation-time registration binding, and immediately revokes the temporary token
     * so the user must perform normal login afterward.
     */
    public function verifyTokenHash(#[SensitiveParameter] string $tokenHash, string $type): array
    {
        $tokenHash = trim($tokenHash);
        $type = trim($type);

        if (!in_array($type, self::ALLOWED_VERIFY_TYPES, true)) {
            throw new RegistrationSupabaseException('Unsupported verification type', 400);
        }
        if ($tokenHash === '' || !preg_match('/\A[A-Za-z0-9._-]{16,512}\z/', $tokenHash)) {
            throw new RegistrationSupabaseException('Invalid verification token format', 400);
        }

        $client = $this->getClient();
        try {
            $response = method_exists($client, 'verifySignupTokenHash')
                ? $client->verifySignupTokenHash($tokenHash, $type)
                : $client->request('POST', '/auth/v1/verify', ['token_hash' => $tokenHash, 'type' => $type]);
        } catch (SupabaseException $error) {
            $status = $error->getCode();
            throw new RegistrationSupabaseException('Verification failed', ($status >= 400 && $status < 600) ? $status : 502, $error);
        }

        $accessToken = $response['access_token'] ?? null;
        if (!is_string($accessToken) || $accessToken === '') {
            throw new RegistrationSupabaseException('Invalid verification session response', 502);
        }

        try {
            $userResponse = $client->request('GET', '/auth/v1/user', null, $accessToken);
        } catch (SupabaseException $error) {
            $this->revokeTemporaryToken($client, $accessToken);
            $status = $error->getCode();
            throw new RegistrationSupabaseException('Unable to verify user identity', ($status >= 400 && $status < 600) ? $status : 502, $error);
        }

        // Discard/revoke temporary token immediately; email verification never grants a Patient session.
        $this->revokeTemporaryToken($client, $accessToken);

        $userId = $userResponse['id'] ?? null;
        $email = $userResponse['email'] ?? null;
        $emailConfirmedAt = $userResponse['email_confirmed_at'] ?? null;
        $appMeta = $userResponse['app_metadata'] ?? null;
        $channel = is_array($appMeta) ? ($appMeta['registration_channel'] ?? null) : null;
        $intentId = is_array($appMeta) ? ($appMeta['registration_intent_id'] ?? null) : null;

        if (is_array($appMeta) && ($appMeta['patient_direct_registration'] ?? null) === true) {
            throw new RegistrationSupabaseException('Direct signup resumes through Patient registration', 403);
        }

        if (!is_string($userId) || !preg_match(self::UUID_PATTERN, $userId)
            || !is_string($email) || $email === ''
            || !is_string($emailConfirmedAt) || $emailConfirmedAt === ''
            || $channel !== 'patient_self_signup'
            || !is_string($intentId) || !preg_match(self::UUID_PATTERN, $intentId)) {
            throw new RegistrationSupabaseException('Verified identity lacks trusted registration binding', 403);
        }

        return [
            'user_id' => strtolower($userId),
            'email' => strtolower($email),
            'intent_id' => strtolower($intentId),
            'email_confirmed_at' => $emailConfirmedAt,
        ];
    }

    private function revokeTemporaryToken(object $client, #[SensitiveParameter] string $accessToken, bool $localOnly = false): void
    {
        try {
            $client->request('POST', $localOnly ? '/auth/v1/logout?scope=local' : '/auth/v1/logout', null, $accessToken);
        } catch (Throwable) {
            // Best-effort revocation; token is never persisted in $_SESSION.
        }
    }

    public function syncRecoveryPreferences(string $intentId, string $userId, array $profileData): void
    {
        $prefValidation = $this->validatePreferenceInput($profileData);
        if ($prefValidation['errors'] !== []) {
            throw new RegistrationValidationException('Recovery preference data is invalid.', 422, null, $prefValidation['errors']);
        }
        $client = $this->getClient();
        if (method_exists($client, 'updateRegistrationIntentPreferences')) {
            try {
                $client->updateRegistrationIntentPreferences($intentId, $userId, $prefValidation['values']);
            } catch (SupabaseException $error) {
                $status = $error->getCode();
                throw new RegistrationSupabaseException(
                    'Unable to update registration preferences',
                    ($status >= 400 && $status < 600) ? $status : 503,
                    $error
                );
            }
        }
    }

    public function provisionAccount(array $profileData): array
    {
        $userId = is_string($profileData['user_id'] ?? null) ? trim($profileData['user_id']) : '';
        $fullName = is_string($profileData['full_name'] ?? null) ? trim($profileData['full_name']) : '';
        $dob = is_string($profileData['date_of_birth'] ?? null) ? trim($profileData['date_of_birth']) : '';
        $gender = is_string($profileData['gender'] ?? null) ? trim($profileData['gender']) : '';
        $contact = is_string($profileData['contact_number'] ?? null) ? trim($profileData['contact_number']) : '';
        $address = is_string($profileData['address'] ?? null) ? trim($profileData['address']) : '';

        if (!preg_match(self::UUID_PATTERN, $userId)
            || $fullName === ''
            || $dob === ''
            || !in_array($gender, self::GENDERS, true)
            || !preg_match('/^\+?[0-9]{9,15}$/', $contact)) {
            throw new RegistrationValidationException('Provisioning profile data is incomplete or invalid.', 422);
        }

        $prefValidation = $this->validatePreferenceInput($profileData);
        if ($prefValidation['errors'] !== []) {
            throw new RegistrationValidationException('Provisioning preference data is invalid.', 422, null, $prefValidation['errors']);
        }
        $prefs = $prefValidation['values'];
        $hasCustomPrefs = $prefs['preferred_clinic_id'] !== null
            || $prefs['preferred_service_id'] !== null
            || $prefs['appointment_reminders_enabled'] !== true
            || $prefs['reminder_lead_hours'] !== self::DEFAULT_REMINDER_LEAD_HOURS;

        $basePayload = [
            'p_account_id' => strtolower($userId),
            'p_full_name' => $fullName,
            'p_date_of_birth' => $dob,
            'p_gender' => $gender,
            'p_contact_number' => $contact,
            'p_address' => $address,
        ];
        $prefPayload = $basePayload + [
            'p_preferred_clinic_id' => $prefs['preferred_clinic_id'],
            'p_preferred_service_id' => $prefs['preferred_service_id'],
            'p_appointment_reminders_enabled' => $prefs['appointment_reminders_enabled'],
            'p_reminder_lead_hours' => $prefs['reminder_lead_hours'],
        ];

        try {
            $client = $this->getClient();
            if (method_exists($client, 'provisionPatientAccountWithPreferences')) {
                $response = $client->provisionPatientAccountWithPreferences($prefPayload);
            } elseif (method_exists($client, 'provisionPatientAccount') && !$hasCustomPrefs) {
                $response = $client->provisionPatientAccount($basePayload);
            } elseif (!$hasCustomPrefs) {
                $response = $client->request('POST', '/rest/v1/rpc/provision_patient_account', $basePayload);
            } else {
                $response = $client->request('POST', '/rest/v1/rpc/provision_patient_account_with_preferences', $prefPayload);
            }
        } catch (SupabaseException $error) {
            if (in_array($error->getCode(), [401, 403], true) || $error->apiCode === '42501') {
                throw new RegistrationSupabaseException('Provisioning not authorized', 403, $error);
            }
            if ($error->apiCode === '22023') {
                throw new RegistrationValidationException('Provisioning validation failed', 422, $error);
            }
            if (in_array($error->apiCode, ['PGRST202', '42883'], true) || in_array($error->getCode(), [503, 504], true)) {
                throw new RegistrationSupabaseException('Provisioning function unavailable', 503, $error);
            }
            throw new RegistrationSupabaseException('Provisioning failed', 500, $error);
        }

        if (!is_array($response) || ($response['status'] ?? null) !== 'provisioned') {
            throw new RegistrationSupabaseException('Provisioning returned unexpected result', 500);
        }

        return [
            'status' => 'provisioned',
            'account_id' => $response['account_id'] ?? strtolower($userId),
            'patient_code' => $response['patient_code'] ?? null,
        ];
    }

    /**
     * Verifies whether an authenticated Supabase user is eligible for Patient self-registration recovery.
     * Enforces email_confirmed_at, creation-time app_metadata, and exact intent binding.
     */
    public function checkRecoveryEligibility(#[SensitiveParameter] string $accessToken): array
    {
        if ($accessToken === '') {
            throw new RegistrationSupabaseException('Authentication token is required', 401);
        }

        $client = $this->getClient();
        try {
            $userResponse = $client->request('GET', '/auth/v1/user', null, $accessToken);
        } catch (SupabaseException $error) {
            $status = $error->getCode();
            throw new RegistrationSupabaseException('Unable to verify identity', ($status >= 400 && $status < 600) ? $status : 401, $error);
        }

        $userId = $userResponse['id'] ?? null;
        $email = $userResponse['email'] ?? null;
        $emailConfirmedAt = $userResponse['email_confirmed_at'] ?? null;
        $appMeta = $userResponse['app_metadata'] ?? null;
        $channel = is_array($appMeta) ? ($appMeta['registration_channel'] ?? null) : null;
        $intentId = is_array($appMeta) ? ($appMeta['registration_intent_id'] ?? null) : null;

        if (is_array($appMeta) && ($appMeta['patient_direct_registration'] ?? null) === true) {
            $this->revokeTemporaryToken($client, $accessToken, localOnly: true);
            throw new RegistrationSupabaseException('Direct signup resumes through Patient registration', 403);
        }

        if (!is_string($userId) || !preg_match(self::UUID_PATTERN, $userId) || !is_string($email) || $email === '') {
            throw new RegistrationSupabaseException('Invalid authentication identity', 401);
        }
        if (!is_string($emailConfirmedAt) || $emailConfirmedAt === '') {
            throw new RegistrationSupabaseException('Email address is not verified', 403);
        }
        if ($channel !== 'patient_self_signup' || !is_string($intentId) || !preg_match(self::UUID_PATTERN, $intentId)) {
            throw new RegistrationSupabaseException('Account lacks trusted registration binding', 403);
        }

        $normalizedUid = strtolower($userId);
        $normalizedEmail = strtolower(trim($email));

        $pendingPreferences = null;
        if (method_exists($client, 'getRegistrationIntentById')) {
            $intent = $client->getRegistrationIntentById($intentId);
            if ($intent === null) {
                throw new RegistrationSupabaseException('Registration intent not found', 403);
            }
            $intentStatus = $intent['status'] ?? '';
            if ($intentStatus === 'revoked' || $intentStatus === 'expired') {
                throw new RegistrationSupabaseException('Registration intent is no longer valid', 403);
            }
            if (is_string($intent['expires_at'] ?? null) && strtotime($intent['expires_at']) <= time()) {
                throw new RegistrationSupabaseException('Registration intent has expired', 403);
            }
            if ($intentStatus === 'initiated') {
                if (($intent['auth_user_id'] ?? null) !== null || ($intent['email_normalized'] ?? '') !== $normalizedEmail) {
                    throw new RegistrationSupabaseException('Registration intent mismatch', 403);
                }
            } elseif (strtolower((string) ($intent['auth_user_id'] ?? '')) !== $normalizedUid) {
                throw new RegistrationSupabaseException('Registration intent UID mismatch', 403);
            }
            if (is_array($intent['pending_preferences'] ?? null)) {
                $pendingPreferences = $intent['pending_preferences'];
            }
        }

        try {
            $accounts = $client->request(
                'GET',
                '/rest/v1/user_accounts?select=id,role,status&id=eq.' . $normalizedUid,
                null,
                $accessToken
            );
        } catch (SupabaseException $error) {
            throw new RegistrationSupabaseException('Unable to check account status', 503, $error);
        }

        if (is_array($accounts) && isset($accounts[0]) && is_array($accounts[0])) {
            $existing = $accounts[0];
            if (($existing['role'] ?? '') !== 'patient' || ($existing['status'] ?? '') !== 'active') {
                throw new RegistrationSupabaseException('Account is not eligible for patient recovery', 403);
            }
        }

        return [
            'user_id' => $normalizedUid,
            'email' => $normalizedEmail,
            'intent_id' => strtolower($intentId),
            'pending_preferences' => $pendingPreferences,
        ];
    }

    public function authenticateForRecovery(string $email, #[SensitiveParameter] string $password): array
    {
        try {
            $tokens = $this->getClient()->request('POST', '/auth/v1/token?grant_type=password', [
                'email' => $email,
                'password' => $password,
            ]);
        } catch (SupabaseException $error) {
            throw new RegistrationSupabaseException('Authentication failed', 401, $error);
        }

        $accessToken = $tokens['access_token'] ?? null;
        $refreshToken = $tokens['refresh_token'] ?? null;
        $expiresIn = $tokens['expires_in'] ?? null;
        if (!is_string($accessToken) || $accessToken === '' || !is_string($refreshToken) || $refreshToken === '' || !is_int($expiresIn) || $expiresIn < 1) {
            throw new RegistrationSupabaseException('Invalid authentication response', 502);
        }

        $identity = $this->checkRecoveryEligibility($accessToken);

        return [
            'user_id' => $identity['user_id'],
            'email' => $identity['email'],
            'intent_id' => $identity['intent_id'],
            'access_token' => $accessToken,
            'refresh_token' => $refreshToken,
            'expires_in' => $expiresIn,
        ];
    }

    public function createSession(array $accountData, string $accessToken, string $refreshToken, int $expiresIn): void
    {
        $accountId = is_string($accountData['account_id'] ?? null) ? $accountData['account_id'] : '';
        if ($accessToken === '' || $refreshToken === '' || $expiresIn < 1 || !preg_match(self::UUID_PATTERN, $accountId)) {
            throw new RuntimeException('Cannot create session with invalid authentication tokens.');
        }

        if (!session_regenerate_id(true)) {
            throw new RuntimeException('Unable to rotate the session.');
        }

        $_SESSION = ['auth' => [
            'access' => $accessToken,
            'refresh' => $refreshToken,
            'expires' => time() + $expiresIn,
            'id' => strtolower($accountId),
            'last' => time(),
            'restricted' => false,
        ]];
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
            $allowedOrigins = array_values(array_filter(array_map('trim', explode(',', $rawAllowed)), static fn (string $v): bool => $v !== ''));
        }

        return self::validateTrustedCallbackUrl($rawUrl, $allowedOrigins);
    }

    /** @param list<string> $allowedOrigins */
    public static function validateTrustedCallbackUrl(string $rawUrl, array $allowedOrigins = []): string
    {
        $url = trim($rawUrl);
        if ($url === '' || preg_match('/[\x00-\x20\x7f?#]/', $url) === 1) {
            throw new RegistrationSupabaseException('Trusted registration callback URL is missing or invalid.', 503);
        }

        $parts = parse_url($url);
        if (!is_array($parts) || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            throw new RegistrationSupabaseException('Trusted registration callback URL is malformed.', 503);
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));
        $port = $parts['port'] ?? null;
        $path = (string) ($parts['path'] ?? '');

        if (!in_array($scheme, ['http', 'https'], true) || $host === '' || $path !== '/auth/callback.php') {
            throw new RegistrationSupabaseException('Trusted registration callback URL has an invalid scheme, host, or path.', 503);
        }

        $isLoopback = in_array($host, ['127.0.0.1', 'localhost', '[::1]'], true);
        if ($scheme === 'http' && (!$isLoopback || !is_int($port) || $port < 1 || $port > 65535)) {
            throw new RegistrationSupabaseException('Non-loopback or portless HTTP callback URL is not permitted.', 503);
        }

        $origin = $scheme . '://' . $host . (is_int($port) ? ':' . $port : '');
        $normalizedAllowed = array_map(static fn (string $o): string => strtolower(rtrim(trim($o), '/')), $allowedOrigins);
        if (!in_array($origin, $normalizedAllowed, true)) {
            throw new RegistrationSupabaseException('Callback URL origin is not in the trusted allowlist.', 503);
        }

        return $origin . '/auth/callback.php';
    }
}
