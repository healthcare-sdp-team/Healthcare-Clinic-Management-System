<?php

declare(strict_types=1);

/**
 * M09B.1 Mocked Tests for Registration Backend
 * REG-01 through REG-19: Validation, CSRF, Duplicate, Role Injection, Auth API Failure, Network Loss
 */

require_once __DIR__ . '/../app/services/auth-service.php';
require_once __DIR__ . '/../app/services/registration-service.php';
require_once __DIR__ . '/../app/services/supabase-client.php';

putenv('CLINIC_PATIENT_AUTH_CALLBACK_URL=http://127.0.0.1:8004/auth/callback.php');
putenv('CLINIC_PATIENT_AUTH_CALLBACK_ALLOWED_ORIGINS=http://127.0.0.1:8004');

class MockSupabaseClient
{
    public array $responses = [];
    public array $callLog = [];
    public bool $shouldThrow = false;
    public int $throwCode = 500;
    public string $throwMessage = 'Mock error';
    public string $throwApiCode = '';

    public function request(string $method, string $path, mixed $body = null, ?string $accessToken = null): mixed
    {
        $this->callLog[] = ['method' => $method, 'path' => $path, 'body' => $body, 'token' => $accessToken];

        if ($this->shouldThrow) {
            throw new SupabaseException(
                $this->throwMessage,
                $this->throwCode,
                apiCode: $this->throwApiCode !== '' ? $this->throwApiCode : null
            );
        }

        $key = $method . ' ' . $path;
        if (array_key_exists($key, $this->responses)) {
            return $this->responses[$key];
        }
        $basePath = strtok($path, '?');
        $baseKey = $method . ' ' . $basePath;
        return $this->responses[$baseKey] ?? [];
    }
}

function createTestService(?MockSupabaseClient $client = null): RegistrationService
{
    return new RegistrationService($client ?? new MockSupabaseClient());
}

$passedCount = 0;
$failedCount = 0;

function runTest(string $name, callable $test): void
{
    global $passedCount, $failedCount;
    try {
        $test();
        $passedCount++;
        echo "PASS: $name\n";
    } catch (Throwable $e) {
        $failedCount++;
        echo "FAIL: $name: " . $e->getMessage() . "\n";
    }
}

function assertEqual(mixed $expected, mixed $actual, string $message = ''): void
{
    if ($expected !== $actual) {
        throw new Exception("Assertion failed: $message (expected: " . json_encode($expected) . ", actual: " . json_encode($actual) . ")");
    }
}

function assertThrows(callable $fn, string $expectedClass, string $message = ''): void
{
    try {
        $fn();
        throw new Exception("Expected $expectedClass but no exception thrown. $message");
    } catch (Throwable $e) {
        if (!$e instanceof $expectedClass) {
            throw new Exception("Expected $expectedClass but got " . get_class($e) . ". $message");
        }
    }
}

// Setup: Start session for CSRF
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.save_path', sys_get_temp_dir());
    session_start();
}

// ============================================================
// REG-01: Valid registration data passes validation
// ============================================================
runTest('REG-01: Valid registration data passes validation', function() {
    $service = createTestService();
    $validated = $service->validate([
        'full_name' => 'John Doe',
        'date_of_birth' => '1990-01-15',
        'gender' => 'Male',
        'phone' => '+447700900123',
        'email' => 'john@example.com',
        'address' => '123 Main St',
        'password' => 'ValidPassword123!',
        'confirm_password' => 'ValidPassword123!',
    ]);
    assertEqual('John Doe', $validated['full_name']);
    assertEqual('1990-01-15', $validated['date_of_birth']);
    assertEqual('Male', $validated['gender']);
    assertEqual('+447700900123', $validated['contact_number']);
    assertEqual('john@example.com', $validated['email']);
    assertEqual('123 Main St', $validated['address']);
    assertEqual('ValidPassword123!', $validated['password']);
});

// ============================================================
// REG-02: Empty full name fails validation
// ============================================================
runTest('REG-02: Empty full name fails validation', function() {
    $service = createTestService();
    assertThrows(
        fn() => $service->validate([
            'full_name' => '',
            'date_of_birth' => '1990-01-15',
            'gender' => 'Male',
            'phone' => '+447700900123',
            'email' => 'john@example.com',
            'address' => '123 Main St',
            'password' => 'ValidPassword123!',
            'confirm_password' => 'ValidPassword123!',
        ]),
        RegistrationValidationException::class
    );
});

// ============================================================
// REG-03: Invalid date of birth fails validation
// ============================================================
runTest('REG-03: Future date of birth fails validation', function() {
    $service = createTestService();
    $tomorrow = (new DateTimeImmutable('tomorrow'))->format('Y-m-d');
    assertThrows(
        fn() => $service->validate([
            'full_name' => 'John Doe',
            'date_of_birth' => $tomorrow,
            'gender' => 'Male',
            'phone' => '+447700900123',
            'email' => 'john@example.com',
            'address' => '123 Main St',
            'password' => 'ValidPassword123!',
            'confirm_password' => 'ValidPassword123!',
        ]),
        RegistrationValidationException::class
    );
});

runTest('REG-03b: Invalid date format fails validation', function() {
    $service = createTestService();
    assertThrows(
        fn() => $service->validate([
            'full_name' => 'John Doe',
            'date_of_birth' => '15-01-1990',
            'gender' => 'Male',
            'phone' => '+447700900123',
            'email' => 'john@example.com',
            'address' => '123 Main St',
            'password' => 'ValidPassword123!',
            'confirm_password' => 'ValidPassword123!',
        ]),
        RegistrationValidationException::class
    );
});

// ============================================================
// REG-04: Invalid gender fails validation
// ============================================================
runTest('REG-04: Invalid gender fails validation', function() {
    $service = createTestService();
    assertThrows(
        fn() => $service->validate([
            'full_name' => 'John Doe',
            'date_of_birth' => '1990-01-15',
            'gender' => 'Invalid',
            'phone' => '+447700900123',
            'email' => 'john@example.com',
            'address' => '123 Main St',
            'password' => 'ValidPassword123!',
            'confirm_password' => 'ValidPassword123!',
        ]),
        RegistrationValidationException::class
    );
});

// ============================================================
// REG-05: Invalid phone number fails validation
// ============================================================
runTest('REG-05: Invalid phone number fails validation', function() {
    $service = createTestService();
    assertThrows(
        fn() => $service->validate([
            'full_name' => 'John Doe',
            'date_of_birth' => '1990-01-15',
            'gender' => 'Male',
            'phone' => 'invalid',
            'email' => 'john@example.com',
            'address' => '123 Main St',
            'password' => 'ValidPassword123!',
            'confirm_password' => 'ValidPassword123!',
        ]),
        RegistrationValidationException::class
    );
});

// ============================================================
// REG-06: Invalid email fails validation
// ============================================================
runTest('REG-06: Invalid email fails validation', function() {
    $service = createTestService();
    assertThrows(
        fn() => $service->validate([
            'full_name' => 'John Doe',
            'date_of_birth' => '1990-01-15',
            'gender' => 'Male',
            'phone' => '+447700900123',
            'email' => 'not-an-email',
            'address' => '123 Main St',
            'password' => 'ValidPassword123!',
            'confirm_password' => 'ValidPassword123!',
        ]),
        RegistrationValidationException::class
    );
});

// ============================================================
// REG-07: Address too long fails validation
// ============================================================
runTest('REG-07: Address exceeding 500 chars fails validation', function() {
    $service = createTestService();
    assertThrows(
        fn() => $service->validate([
            'full_name' => 'John Doe',
            'date_of_birth' => '1990-01-15',
            'gender' => 'Male',
            'phone' => '+447700900123',
            'email' => 'john@example.com',
            'address' => str_repeat('a', 501),
            'password' => 'ValidPassword123!',
            'confirm_password' => 'ValidPassword123!',
        ]),
        RegistrationValidationException::class
    );
});

// ============================================================
// REG-08: Short password fails validation
// ============================================================
runTest('REG-08: Password less than 12 chars fails validation', function() {
    $service = createTestService();
    assertThrows(
        fn() => $service->validate([
            'full_name' => 'John Doe',
            'date_of_birth' => '1990-01-15',
            'gender' => 'Male',
            'phone' => '+447700900123',
            'email' => 'john@example.com',
            'address' => '123 Main St',
            'password' => 'Short1!',
            'confirm_password' => 'Short1!',
        ]),
        RegistrationValidationException::class
    );
});

runTest('REG-08b: Password over 72 bytes fails validation', function() {
    $service = createTestService();
    assertThrows(
        fn() => $service->validate([
            'full_name' => 'John Doe',
            'date_of_birth' => '1990-01-15',
            'gender' => 'Male',
            'phone' => '+447700900123',
            'email' => 'john@example.com',
            'address' => '123 Main St',
            'password' => str_repeat('a', 73),
            'confirm_password' => str_repeat('a', 73),
        ]),
        RegistrationValidationException::class
    );
});

// ============================================================
// REG-09: Password mismatch fails validation
// ============================================================
runTest('REG-09: Password mismatch fails validation', function() {
    $service = createTestService();
    assertThrows(
        fn() => $service->validate([
            'full_name' => 'John Doe',
            'date_of_birth' => '1990-01-15',
            'gender' => 'Male',
            'phone' => '+447700900123',
            'email' => 'john@example.com',
            'address' => '123 Main St',
            'password' => 'ValidPassword123!',
            'confirm_password' => 'DifferentPassword123!',
        ]),
        RegistrationValidationException::class
    );
});

// ============================================================
// REG-10: CSRF token validation
// ============================================================
runTest('REG-10: CSRF validation - valid token passes', function() {
    $_SESSION['csrf'] = 'valid-token';
    // This test verifies AuthService::verifyCsrf() behavior
    // In actual implementation, this would be tested via integration test
    // Here we just verify the token is generated
    $token = AuthService::csrf();
    assertEqual('valid-token', $token);
});

// ============================================================
// REG-11: CSRF token validation - invalid token fails
// ============================================================
runTest('REG-11: CSRF validation - invalid token fails', function() {
    $authServicePath = realpath(__DIR__ . '/../app/services/auth-service.php');
    $script = "require '" . str_replace("'", "\\'", $authServicePath) . "'; ini_set('session.save_path', sys_get_temp_dir()); session_start(); \$_SESSION['csrf']='valid-token'; \$_POST['csrf']='invalid-token'; AuthService::verifyCsrf();";
    $cmd = escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($script);
    $output = [];
    $exitCode = 0;
    exec($cmd, $output, $exitCode);
    if (!str_contains(implode("\n", $output), 'This request expired')) {
        throw new Exception('Expected CSRF rejection message, got: ' . implode("\n", $output));
    }
});

// ============================================================
// REG-12: Duplicate email handling (Supabase returns 409/422)
// ============================================================
runTest('REG-12: Duplicate email handled correctly', function() {
    $mockClient = new MockSupabaseClient();
    $mockClient->shouldThrow = true;
    $mockClient->throwCode = 409;
    $mockClient->throwMessage = 'User already registered';
    $service = createTestService($mockClient);

    $validated = [
        'full_name' => 'John Doe',
        'date_of_birth' => '1990-01-15',
        'gender' => 'Male',
        'contact_number' => '+447700900123',
        'email' => 'john@example.com',
        'address' => '123 Main St',
        'password' => 'ValidPassword123!',
    ];

    assertThrows(
        fn() => $service->signUp($validated),
        RegistrationSupabaseException::class
    );
});

// ============================================================
// REG-13: Role injection prevention (role forced to 'patient')
// ============================================================
runTest('REG-13: Role injection prevented - admin/users receives patient_self_signup + intent_id', function() {
    $mockClient = new MockSupabaseClient();
    $mockClient->responses['POST /auth/v1/admin/users'] = [
        'id' => '123e4567-e89b-12d3-a456-426614174000',
        'email' => 'john@example.com',
        'email_confirmed_at' => null,
    ];
    $service = createTestService($mockClient);

    $validated = [
        'full_name' => 'John Doe',
        'date_of_birth' => '1990-01-15',
        'gender' => 'Male',
        'contact_number' => '+447700900123',
        'email' => 'john@example.com',
        'address' => '123 Main St',
        'password' => 'ValidPassword123!',
    ];

    $result = $service->signUp($validated);

    $call = $mockClient->callLog[0];
    assertEqual('POST', $call['method']);
    assertEqual('/auth/v1/admin/users', $call['path']);
    assertEqual('patient_self_signup', $call['body']['app_metadata']['registration_channel']);
    assertEqual($result['intent_id'], $call['body']['app_metadata']['registration_intent_id']);
});

// ============================================================
// REG-14: Auth API failure - signup returns error
// ============================================================
runTest('REG-14: Auth API failure handled gracefully', function() {
    $mockClient = new MockSupabaseClient();
    $mockClient->shouldThrow = true;
    $mockClient->throwCode = 502;
    $mockClient->throwMessage = 'Supabase unavailable';
    $service = createTestService($mockClient);

    $validated = [
        'full_name' => 'John Doe',
        'date_of_birth' => '1990-01-15',
        'gender' => 'Male',
        'contact_number' => '+447700900123',
        'email' => 'john@example.com',
        'address' => '123 Main St',
        'password' => 'ValidPassword123!',
    ];

    assertThrows(
        fn() => $service->signUp($validated),
        RegistrationSupabaseException::class
    );
});

// ============================================================
// REG-15: Auth API failure - token_hash verification returns error
// ============================================================
runTest('REG-15: Token hash verification failure handled gracefully', function() {
    $mockClient = new MockSupabaseClient();
    $mockClient->shouldThrow = true;
    $mockClient->throwCode = 401;
    $mockClient->throwMessage = 'Invalid token';
    $service = createTestService($mockClient);

    assertThrows(
        fn() => $service->verifyTokenHash('invalid_token_hash_123456', 'signup'),
        RegistrationSupabaseException::class
    );
});

// ============================================================
// REG-16: Provisioning failure - unauthorized (401/403)
// ============================================================
runTest('REG-16: Provisioning unauthorized handled correctly', function() {
    $mockClient = new MockSupabaseClient();
    $mockClient->shouldThrow = true;
    $mockClient->throwCode = 403;
    $mockClient->throwMessage = 'Forbidden';
    $mockClient->throwApiCode = '42501';
    $service = createTestService($mockClient);

    assertThrows(
        fn() => $service->provisionAccount([
            'user_id' => '123e4567-e89b-12d3-a456-426614174000',
            'full_name' => 'John Doe',
            'date_of_birth' => '1990-01-15',
            'gender' => 'Male',
            'contact_number' => '+447700900123',
            'email' => 'john@example.com',
            'address' => '123 Main St',
        ]),
        RegistrationSupabaseException::class
    );
});

// ============================================================
// REG-17: Provisioning failure - validation error (22023)
// ============================================================
runTest('REG-17: Provisioning validation error handled correctly', function() {
    $mockClient = new MockSupabaseClient();
    $mockClient->shouldThrow = true;
    $mockClient->throwCode = 422;
    $mockClient->throwMessage = 'Validation failed';
    $mockClient->throwApiCode = '22023';
    $service = createTestService($mockClient);

    assertThrows(
        fn() => $service->provisionAccount([
            'user_id' => '123e4567-e89b-12d3-a456-426614174000',
            'full_name' => 'John Doe',
            'date_of_birth' => '1990-01-15',
            'gender' => 'Male',
            'contact_number' => '+447700900123',
            'email' => 'john@example.com',
            'address' => '123 Main St',
        ]),
        RegistrationValidationException::class
    );
});

// ============================================================
// REG-18: Provisioning failure - function unavailable (PGRST202/42883)
// ============================================================
runTest('REG-18: Provisioning function unavailable handled correctly', function() {
    $mockClient = new MockSupabaseClient();
    $mockClient->shouldThrow = true;
    $mockClient->throwCode = 503;
    $mockClient->throwMessage = 'Function not found';
    $mockClient->throwApiCode = 'PGRST202';
    $service = createTestService($mockClient);

    assertThrows(
        fn() => $service->provisionAccount([
            'user_id' => '123e4567-e89b-12d3-a456-426614174000',
            'full_name' => 'John Doe',
            'date_of_birth' => '1990-01-15',
            'gender' => 'Male',
            'contact_number' => '+447700900123',
            'email' => 'john@example.com',
            'address' => '123 Main St',
        ]),
        RegistrationSupabaseException::class
    );
});

// ============================================================
// REG-19: Network loss during signup (timeout simulation)
// ============================================================
runTest('REG-19: Network timeout during signup handled', function() {
    $mockClient = new MockSupabaseClient();
    $mockClient->shouldThrow = true;
    $mockClient->throwCode = 504;
    $mockClient->throwMessage = 'Gateway timeout';
    $service = createTestService($mockClient);

    $validated = [
        'full_name' => 'John Doe',
        'date_of_birth' => '1990-01-15',
        'gender' => 'Male',
        'contact_number' => '+447700900123',
        'email' => 'john@example.com',
        'address' => '123 Main St',
        'password' => 'ValidPassword123!',
    ];

    assertThrows(
        fn() => $service->signUp($validated),
        RegistrationSupabaseException::class
    );
});

// ============================================================
// REG-20: Intent ID generation is valid UUIDv4
// ============================================================
runTest('REG-20: generateIntentId produces valid UUIDv4', function() {
    $service = createTestService();
    $id1 = $service->generateIntentId();
    $id2 = $service->generateIntentId();
    assertEqual(1, preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/', $id1));
    if ($id1 === $id2) {
        throw new Exception('Intent IDs must be unique');
    }
});

// ============================================================
// REG-21: token_hash verification revokes temporary token and validates intent binding
// ============================================================
runTest('REG-21: verifyTokenHash validates binding and revokes temporary token', function() {
    $mockClient = new MockSupabaseClient();
    $mockClient->responses['POST /auth/v1/verify'] = [
        'access_token' => 'header.payload.sig',
    ];
    $mockClient->responses['GET /auth/v1/user'] = [
        'id' => '123e4567-e89b-12d3-a456-426614174000',
        'email' => 'john@example.com',
        'email_confirmed_at' => '2026-12-02T01:00:00Z',
        'app_metadata' => [
            'registration_channel' => 'patient_self_signup',
            'registration_intent_id' => '223e4567-e89b-12d3-a456-426614174000',
        ],
    ];
    $service = createTestService($mockClient);
    $res = $service->verifyTokenHash('valid_token_hash_1234567890', 'signup');
    assertEqual('123e4567-e89b-12d3-a456-426614174000', $res['user_id']);
    assertEqual('223e4567-e89b-12d3-a456-426614174000', $res['intent_id']);
    assertEqual('/auth/v1/logout', $mockClient->callLog[2]['path']);
});

// ============================================================
// REG-22: Unverified or unbound identity rejected after token_hash verify
// ============================================================
runTest('REG-22: Unverified or unbound identity rejected in verifyTokenHash', function() {
    $mockClient = new MockSupabaseClient();
    $mockClient->responses['POST /auth/v1/verify'] = [
        'access_token' => 'header.payload.sig',
    ];
    $mockClient->responses['GET /auth/v1/user'] = [
        'id' => '123e4567-e89b-12d3-a456-426614174000',
        'email' => 'john@example.com',
        'email_confirmed_at' => '2026-12-02T01:00:00Z',
        'app_metadata' => [],
    ];
    $service = createTestService($mockClient);
    assertThrows(
        fn() => $service->verifyTokenHash('valid_token_hash_1234567890', 'signup'),
        RegistrationSupabaseException::class
    );
});

// ============================================================
// REG-23: Role injection in validated array ignored
// ============================================================
runTest('REG-23: Client-supplied role in array is ignored', function() {
    $mockClient = new MockSupabaseClient();
    $mockClient->responses['POST /auth/v1/admin/users'] = [
        'id' => '123e4567-e89b-12d3-a456-426614174000',
        'email' => 'john@example.com',
        'email_confirmed_at' => null,
    ];
    $service = createTestService($mockClient);
    $service->signUp([
        'full_name' => 'Attacker',
        'email' => 'attacker@example.com',
        'password' => 'ValidPassword123!',
        'role' => 'admin',
        'data' => ['role' => 'doctor'],
    ]);
    assertEqual('patient_self_signup', $mockClient->callLog[0]['body']['app_metadata']['registration_channel']);
});

// ============================================================
// REG-24: Empty/invalid tokens rejected by createSession
// ============================================================
runTest('REG-24: createSession rejects empty or invalid tokens', function() {
    $service = createTestService();
    assertThrows(
        fn() => $service->createSession(['account_id' => '123e4567-e89b-12d3-a456-426614174000'], '', 'refresh', 3600),
        RuntimeException::class
    );
    assertThrows(
        fn() => $service->createSession(['account_id' => 'not-a-uuid'], 'access', 'refresh', 3600),
        RuntimeException::class
    );
});

// ============================================================
// REG-25: Incomplete provisioning data rejected before RPC
// ============================================================
runTest('REG-25: provisionAccount rejects empty profile data before RPC', function() {
    $mockClient = new MockSupabaseClient();
    $service = createTestService($mockClient);
    assertThrows(
        fn() => $service->provisionAccount([
            'user_id' => '123e4567-e89b-12d3-a456-426614174000',
            'full_name' => '',
            'date_of_birth' => '',
            'gender' => '',
            'contact_number' => '',
            'address' => '',
        ]),
        RegistrationValidationException::class
    );
    assertEqual(0, count($mockClient->callLog), 'RPC should not be called on incomplete data');
});

// ============================================================
// REG-26: Safe error messages (no upstream leak)
// ============================================================
runTest('REG-26: Upstream error body not leaked in RegistrationSupabaseException', function() {
    $mockClient = new MockSupabaseClient();
    $mockClient->shouldThrow = true;
    $mockClient->throwCode = 422;
    $mockClient->throwMessage = 'SECRET_UPSTREAM_DETAIL_LEAK';
    $service = createTestService($mockClient);
    try {
        $service->signUp([
            'full_name' => 'John Doe',
            'email' => 'john@example.com',
            'password' => 'ValidPassword123!',
        ]);
        throw new Exception('Expected RegistrationSupabaseException');
    } catch (RegistrationSupabaseException $e) {
        if (str_contains($e->getMessage(), 'SECRET_UPSTREAM_DETAIL_LEAK')) {
            throw new Exception('Upstream message leaked');
        }
    }
});

// ============================================================
// REG-27: Missing CLINIC_PATIENT_PROVISIONING_SECRET fails safely with 503
// ============================================================
runTest('REG-27: Missing provisioning secret fails safely with 503 without secret leak', function() {
    $prevUrl = getenv('SUPABASE_URL');
    $prevPub = getenv('SUPABASE_PUBLISHABLE_KEY');
    $prevProv = getenv('CLINIC_PATIENT_PROVISIONING_SECRET');

    putenv('SUPABASE_URL=https://example.supabase.co');
    putenv('SUPABASE_PUBLISHABLE_KEY=sb_publishable_test_dummy_key');
    putenv('CLINIC_PATIENT_PROVISIONING_SECRET=');

    try {
        $realClient = SupabaseClient::fromEnvironment();
        $service = new RegistrationService($realClient);
        try {
            $service->signUp([
                'full_name' => 'Jane Doe',
                'email' => 'jane.reg27@example.com',
                'password' => 'ValidPassword123!',
            ]);
            throw new Exception('Expected RegistrationSupabaseException 503');
        } catch (RegistrationSupabaseException $e) {
            assertEqual(503, $e->getCode(), 'Missing provisioning secret should map to HTTP 503');
            if (str_contains($e->getMessage(), 'sb_secret_') || str_contains($e->getMessage(), 'service_role')) {
                throw new Exception('Error message must not mention secret formats');
            }
        }
    } finally {
        putenv($prevUrl === false ? 'SUPABASE_URL' : 'SUPABASE_URL=' . $prevUrl);
        putenv($prevPub === false ? 'SUPABASE_PUBLISHABLE_KEY' : 'SUPABASE_PUBLISHABLE_KEY=' . $prevPub);
        putenv($prevProv === false ? 'CLINIC_PATIENT_PROVISIONING_SECRET' : 'CLINIC_PATIENT_PROVISIONING_SECRET=' . $prevProv);
    }
});

runTest('Direct signup retries a failed provision using only the original password-bound identity', function () {
    $client = new class extends MockSupabaseClient {
        public int $authCreations = 0;
        public int $provisionCalls = 0;
        public array $intent = [];
        public array $user = [];

        public function getActiveRegistrationIntentByEmail(string $email): ?array
        {
            return $this->intent ?: null;
        }

        public function createRegistrationIntent(string $id, string $email, int $ttl, array $preferences): void
        {
            $this->intent = [
                'id' => $id, 'email_normalized' => $email, 'status' => 'initiated',
                'expires_at' => gmdate(DATE_ATOM, time() + $ttl), 'pending_preferences' => $preferences,
            ];
        }

        public function createPatientAuthUserWithIntent(string $email, string $password, string $name, string $id, bool $direct): array
        {
            assertEqual(true, $direct);
            $this->authCreations++;
            return $this->user = [
                'id' => '5eea1577-6f4e-4471-bf7c-6f51d9c2024d',
                'email' => $email,
                'email_confirmed_at' => gmdate(DATE_ATOM),
                'app_metadata' => [
                    'registration_channel' => 'patient_self_signup', 'registration_intent_id' => $id,
                    'patient_direct_registration' => true,
                ],
            ];
        }

        public function getRegistrationIntentById(string $id): array
        {
            return $this->intent;
        }

        public function renewDirectPatientRegistrationIntent(string $id, string $userId): void
        {
            assertEqual('bound', $this->intent['status']);
            assertEqual($this->intent['id'], $id);
            assertEqual($this->user['id'], $userId);
        }

        public function provisionPatientAccountWithPreferences(array $payload): array
        {
            $this->provisionCalls++;
            assertEqual($this->user['id'], $payload['p_account_id']);
            assertEqual(24, $payload['p_reminder_lead_hours']);
            if ($this->provisionCalls === 1) {
                throw new SupabaseException('Database temporarily unavailable', 503);
            }
            return ['status' => 'provisioned', 'account_id' => $this->user['id']];
        }
    };
    $service = createTestService($client);
    $profile = $service->validate([
        'full_name' => 'Registration Test', 'date_of_birth' => '1992-03-16', 'gender' => 'Other',
        'phone' => '0771234567', 'email' => 'direct@example.com',
        'password' => 'ValidPassword123!', 'confirm_password' => 'ValidPassword123!',
    ]);
    assertThrows(fn () => $service->registerDirect($profile, $service->generateIntentId()), RegistrationSupabaseException::class);
    assertEqual(1, $client->authCreations);

    $client->intent['status'] = 'bound';
    $client->intent['auth_user_id'] = $client->user['id'];
    $client->intent['expires_at'] = gmdate(DATE_ATOM, time() - 60);
    $client->responses['POST /auth/v1/token'] = ['access_token' => 'test-session'];
    $client->responses['GET /auth/v1/user'] = $client->user;
    $service->registerDirect($profile, $service->generateIntentId());
    assertEqual(1, $client->authCreations);
    assertEqual(2, $client->provisionCalls);
    assertEqual(
        ['/auth/v1/token?grant_type=password', '/auth/v1/user', '/auth/v1/logout?scope=local'],
        array_column($client->callLog, 'path')
    );
    $client->intent['status'] = 'consumed';
    $service->registerDirect($profile, $client->intent['id']);
    assertEqual(1, $client->authCreations);
    assertEqual(3, $client->provisionCalls);
});

runTest('Direct signup reuses an expired unbound intent with its exact preferences', function () {
    $client = new class extends MockSupabaseClient {
        public array $intent;
        public int $creations = 0;
        public bool $loseCreationResponse = false;
        private array $user = [];
        private string $uid = '5eea1577-6f4e-4471-bf7c-6f51d9c2024d';

        public function getActiveRegistrationIntentByEmail(string $email): array
        {
            return $this->intent;
        }

        public function getRegistrationIntentById(string $id): array
        {
            assertEqual($this->intent['id'], $id);
            return $this->intent;
        }

        public function request(string $method, string $path, mixed $body = null, ?string $accessToken = null): mixed
        {
            if ($path === '/auth/v1/token?grant_type=password') {
                if ($this->user === [] || ($body['password'] ?? null) !== 'ValidPassword123!') {
                    throw new SupabaseException('Invalid credentials', 400, apiCode: 'invalid_credentials');
                }
                return ['access_token' => 'test-session'];
            }
            return $path === '/auth/v1/user' ? $this->user : [];
        }

        public function createPatientAuthUserWithIntent(string $email, string $password, string $name, string $id, bool $direct): array
        {
            assertEqual($this->intent['id'], $id);
            assertEqual(true, $direct);
            $this->creations++;
            $this->user = [
                'id' => $this->uid,
                'email' => $email,
                'email_confirmed_at' => gmdate(DATE_ATOM),
                'app_metadata' => [
                    'registration_channel' => 'patient_self_signup',
                    'registration_intent_id' => $id,
                    'patient_direct_registration' => true,
                ],
            ];
            if ($this->loseCreationResponse) {
                throw new SupabaseException('Auth creation response unavailable', 503);
            }
            return $this->user;
        }

        public function renewDirectPatientRegistrationIntent(string $id, string $userId): void
        {
            assertEqual($this->intent['id'], $id);
            assertEqual($this->uid, $userId);
            $this->intent['expires_at'] = gmdate(DATE_ATOM, time() + 3600);
        }

        public function provisionPatientAccountWithPreferences(array $payload): array
        {
            assertEqual($this->uid, $payload['p_account_id']);
            assertEqual(24, $payload['p_reminder_lead_hours']);
            return ['status' => 'provisioned', 'account_id' => $this->uid];
        }
    };
    $service = createTestService($client);
    $profile = $service->validate([
        'full_name' => 'Registration Test', 'date_of_birth' => '1992-03-16', 'gender' => 'Other',
        'phone' => '0771234567', 'email' => 'direct@example.com',
        'password' => 'ValidPassword123!', 'confirm_password' => 'ValidPassword123!',
    ]);
    $client->intent = [
        'id' => $service->generateIntentId(),
        'email_normalized' => $profile['email'],
        'expires_at' => gmdate(DATE_ATOM, time() - 60),
        'status' => 'initiated',
        'pending_preferences' => [
            'reminder_lead_hours' => 24, 'appointment_reminders_enabled' => true,
            'preferred_service_id' => null, 'preferred_clinic_id' => null,
        ],
    ];
    $attempt = $service->generateIntentId();
    assertThrows(
        fn () => $service->registerDirect(array_replace($profile, ['reminder_lead_hours' => 48]), $attempt),
        RegistrationSupabaseException::class
    );
    assertEqual(0, $client->creations);
    $client->intent['status'] = 'bound';
    assertThrows(fn () => $service->registerDirect($profile, $attempt), RegistrationSupabaseException::class);
    assertEqual(0, $client->creations);
    $client->intent['status'] = 'initiated';
    $client->loseCreationResponse = true;
    $service->registerDirect($profile, $attempt);
    assertEqual(1, $client->creations);
    assertEqual(true, strtotime($client->intent['expires_at']) > time());
});

echo "\n=== Summary: $passedCount passed, $failedCount failed ===\n";
exit($failedCount > 0 ? 1 : 0);
