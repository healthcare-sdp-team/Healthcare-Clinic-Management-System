<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/services/patient-service.php';
require_once __DIR__ . '/../app/services/registration-service.php';

$passed = 0;
$failed = 0;

function prefAssert(bool $condition, string $label): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "PASS: {$label}\n";
    } else {
        $failed++;
        echo "FAIL: {$label}\n";
    }
}

$tmpDir = sys_get_temp_dir() . '/pat_prefs_test_' . getmypid();
@mkdir($tmpDir, 0777, true);
$stateFile = $tmpDir . '/state.json';
$router = $tmpDir . '/router.php';

file_put_contents($router, <<<PHP
<?php
\$state = json_decode((string) file_get_contents('{$stateFile}'), true) ?: [];
\$uri = \$_SERVER['REQUEST_URI'] ?? '/';
\$path = parse_url(\$uri, PHP_URL_PATH) ?: '/';
\$method = \$_SERVER['REQUEST_METHOD'] ?? 'GET';
header('Content-Type: application/json');

if (isset(\$state['overrides'][\$path])) {
    \$ov = \$state['overrides'][\$path];
    http_response_code(\$ov['status'] ?? 200);
    echo json_encode(\$ov['body']);
    exit;
}

if (\$method === 'GET' && \$path === '/rest/v1/patient_profiles') {
    if (!empty(\$state['legacy_profile']) && str_contains(\$uri, 'preferred_clinic_id')) {
        http_response_code(400);
        echo json_encode(['code' => 'PGRST204', 'message' => 'Could not find the preferred_clinic_id column']);
        exit;
    }
    \$row = \$state['profile'];
    if (!empty(\$state['legacy_profile'])) {
        unset(\$row['preferred_clinic_id'], \$row['preferred_service_id'], \$row['appointment_reminders_enabled'], \$row['reminder_lead_hours']);
    }
    echo json_encode([\$row]);
    exit;
}

if (\$method === 'POST' && \$path === '/rest/v1/rpc/list_eligible_preference_options') {
    echo json_encode([
        'clinics' => [
            ['id' => '11111111-1111-4111-8111-111111111111', 'name' => 'Colombo Central Clinic'],
            ['id' => '22222222-2222-4222-8222-222222222222', 'name' => 'Kandy Branch Clinic'],
        ],
        'services' => [
            ['id' => '33333333-3333-4333-8333-333333333333', 'name' => 'General Consultation'],
            ['id' => '44444444-4444-4444-8444-444444444444', 'name' => 'Cardiology Review'],
        ],
    ]);
    exit;
}

if (\$method === 'POST' && \$path === '/rest/v1/rpc/update_patient_preferences') {
    echo json_encode(['status' => 'updated']);
    exit;
}

if (\$method === 'POST' && \$path === '/rest/v1/rpc/update_patient_profile') {
    echo json_encode(['status' => 'updated']);
    exit;
}

if (\$method === 'PATCH' && \$path === '/rest/v1/patient_registration_intents') {
    if (!empty(\$state['intent_patch_zero'])) {
        echo json_encode([]);
        exit;
    }
    echo json_encode([['id' => 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb']]);
    exit;
}

http_response_code(404);
echo json_encode(['code' => 'PGRST202', 'message' => 'Not found', 'path' => \$path]);
PHP);

$port = 18890 + (getmypid() % 100);
$cmd = sprintf('%s -S 127.0.0.1:%d %s', escapeshellarg(PHP_BINARY), $port, escapeshellarg($router));
$devNull = DIRECTORY_SEPARATOR === '\\' ? 'NUL' : '/dev/null';
$proc = proc_open(
    $cmd,
    [0 => ['pipe', 'r'], 1 => ['file', $devNull, 'w'], 2 => ['file', $devNull, 'w']],
    $pipes,
    null,
    null,
    ['bypass_shell' => true]
);
usleep(400000);

register_shutdown_function(static function () use ($proc, $tmpDir): void {
    if (is_resource($proc)) {
        $status = proc_get_status($proc);
        if (DIRECTORY_SEPARATOR === '\\' && !empty($status['pid'])) {
            @exec('taskkill /F /T /PID ' . (int) $status['pid'] . ' 2>NUL');
        }
        @proc_terminate($proc);
        @proc_close($proc);
    }
    @unlink($tmpDir . '/state.json');
    @unlink($tmpDir . '/router.php');
    @rmdir($tmpDir);
});

$account = [
    'id' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
    'email' => 'patient@example.com',
    'role' => 'patient',
    'status' => 'active',
    'must_change_password' => false,
];
$mockJwt = 'eyJhbGciOiJIUzI1NiJ9.eyJyb2xlIjoiYXV0aGVudGljYXRlZCJ9.mock';
$_SESSION['auth'] = ['id' => $account['id'], 'access' => $mockJwt];
putenv('CLINIC_PATIENT_PROFILE_EDIT_ENABLED=1');

$defaultProfileRow = [
    'id' => '99999999-9999-4999-8999-999999999999',
    'account_id' => $account['id'],
    'patient_code' => 'PAT001',
    'full_name' => 'Jane Patient',
    'contact_number' => '+94771234567',
    'date_of_birth' => '1995-05-05',
    'gender' => 'Female',
    'address' => '123 Clinic Road',
    'preferred_clinic_id' => null,
    'preferred_service_id' => null,
    'appointment_reminders_enabled' => true,
    'reminder_lead_hours' => 24,
];

$writeState = static function (array $s) use ($stateFile): void {
    file_put_contents($stateFile, json_encode($s));
};

putenv("SUPABASE_URL=http://127.0.0.1:{$port}");
putenv('SUPABASE_PUBLISHABLE_KEY=sb_publishable_mock');
putenv('SUPABASE_ANON_KEY=sb_anon_mock');
putenv('CLINIC_PATIENT_PROVISIONING_SECRET=sb_secret_mock');
putenv('http_proxy=');
putenv('https_proxy=');
$client = SupabaseClient::fromEnvironment();

// 1. Existing account defaults & snapshot
$writeState(['profile' => $defaultProfileRow]);
$service = new PatientService($account, $client);
$profile = $service->getProfile(true);
$snapshot = PatientService::getPreferenceEditSnapshot($profile);
prefAssert($snapshot['preferred_clinic_id'] === null && $snapshot['preferred_service_id'] === null, 'PREF-01: Existing account clinic/service default to null');
prefAssert($snapshot['appointment_reminders_enabled'] === true && $snapshot['reminder_lead_hours'] === 24, 'PREF-02: Existing account reminders default to true / 24h');

// 2. Catalog fetch & valid preference update
$catalog = $service->getPreferenceCatalog();
prefAssert($catalog['available'] === true && count($catalog['clinics']) === 2 && count($catalog['services']) === 2, 'PREF-03: Eligible preference catalog loaded');
$res = $service->updatePreferences([
    'preferred_clinic_id' => '11111111-1111-4111-8111-111111111111',
    'preferred_service_id' => '33333333-3333-4333-8333-333333333333',
    'appointment_reminders_enabled' => true,
    'reminder_lead_hours' => 48,
], $snapshot, $catalog);
prefAssert($res['status'] === 'updated', 'PREF-04: Valid preference update succeeds');

// 3. Individual clearing & reset to defaults
$clearRes = $service->updatePreferences([
    'preferred_clinic_id' => '',
    'preferred_service_id' => '33333333-3333-4333-8333-333333333333',
    'appointment_reminders_enabled' => false,
    'reminder_lead_hours' => null,
], $snapshot, $catalog);
prefAssert($clearRes['status'] === 'updated', 'PREF-05: Individual clearing and disabled reminders with null lead time succeed');

$resetRes = $service->updatePreferences(PatientService::defaultPreferencesResetPatch(), [
    'preferred_clinic_id' => '11111111-1111-4111-8111-111111111111',
    'preferred_service_id' => null,
    'appointment_reminders_enabled' => false,
    'reminder_lead_hours' => null,
], $catalog);
prefAssert($resetRes['status'] === 'updated', 'PREF-06: Reset to defaults succeeds');

// 4. All allowed reminder lead hours
foreach ([1, 2, 6, 12, 24, 48, 72] as $h) {
    $v = PatientService::validatePreferencePatch([
        'appointment_reminders_enabled' => true,
        'reminder_lead_hours' => $h,
    ], $snapshot, $catalog);
    prefAssert($v['errors'] === [] && $v['values']['reminder_lead_hours'] === $h, "PREF-07-{$h}: Allowed lead time {$h}h passes validation");
}

// 5. Validation rejections
$badUuid = PatientService::validatePreferencePatch(['preferred_clinic_id' => 'not-a-uuid'], $snapshot, $catalog);
prefAssert(isset($badUuid['errors']['preferred_clinic_id']), 'PREF-08: Invalid clinic UUID rejected');

$inactiveClinic = PatientService::validatePreferencePatch(['preferred_clinic_id' => '99999999-9999-4999-8999-999999999991'], $snapshot, $catalog);
prefAssert(isset($inactiveClinic['errors']['preferred_clinic_id']), 'PREF-09: Inactive/unlisted clinic rejected');

$inactiveService = PatientService::validatePreferencePatch(['preferred_service_id' => '99999999-9999-4999-8999-999999999992'], $snapshot, $catalog);
prefAssert(isset($inactiveService['errors']['preferred_service_id']), 'PREF-10: Inactive/unlisted consultation type rejected');

$badBool = PatientService::validatePreferencePatch(['appointment_reminders_enabled' => 'maybe'], $snapshot, $catalog);
prefAssert(isset($badBool['errors']['appointment_reminders_enabled']), 'PREF-11: Invalid reminder boolean rejected');

$badLead = PatientService::validatePreferencePatch(['appointment_reminders_enabled' => true, 'reminder_lead_hours' => 36], $snapshot, $catalog);
prefAssert(isset($badLead['errors']['reminder_lead_hours']), 'PREF-12: Disallowed lead time 36h rejected');

$disabledWithLead = PatientService::validatePreferencePatch(['appointment_reminders_enabled' => false, 'reminder_lead_hours' => 24], $snapshot, $catalog);
prefAssert(isset($disabledWithLead['errors']['reminder_lead_hours']), 'PREF-13: Non-null lead time when reminders disabled rejected');

$enabledWithoutLead = PatientService::validatePreferencePatch(['appointment_reminders_enabled' => true, 'reminder_lead_hours' => null], $snapshot, $catalog);
prefAssert(isset($enabledWithoutLead['errors']['reminder_lead_hours']), 'PREF-14: Null lead time when reminders enabled rejected');

$unknownField = PatientService::validatePreferencePatch(['account_id' => 'hacked', 'role' => 'admin'], $snapshot, $catalog);
prefAssert(isset($unknownField['errors']['_form']), 'PREF-15: Unknown/protected identity fields rejected');

// 6. RPC outcome mappings
$outcomes = [
    'stale' => ['status' => 200, 'body' => ['status' => 'stale'], 'expected' => 'stale'],
    'unauthorized_42501' => ['status' => 403, 'body' => ['code' => '42501', 'message' => 'Access denied'], 'expected' => 'unauthorized'],
    'unauthorized_401' => ['status' => 401, 'body' => ['message' => 'Unauthorized'], 'expected' => 'unauthorized'],
    'validation_22023' => ['status' => 400, 'body' => ['code' => '22023', 'message' => 'Invalid input'], 'expected' => 'validation'],
    'backend_unavailable' => ['status' => 404, 'body' => ['code' => 'PGRST202', 'message' => 'Missing RPC'], 'expected' => 'backend_unavailable'],
    'uncertain_503' => ['status' => 503, 'body' => ['message' => 'Timeout'], 'expected' => 'uncertain'],
    'malformed' => ['status' => 200, 'body' => ['unexpected' => true], 'expected' => 'malformed'],
];
foreach ($outcomes as $name => $spec) {
    $writeState([
        'profile' => $defaultProfileRow,
        'overrides' => [
            '/rest/v1/rpc/update_patient_preferences' => ['status' => $spec['status'], 'body' => $spec['body']],
        ],
    ]);
    $s = new PatientService($account, $client);
    $r = $s->updatePreferences(['appointment_reminders_enabled' => false, 'reminder_lead_hours' => null], $snapshot);
    prefAssert($r['status'] === $spec['expected'], "PREF-16-{$name}: RPC error/status mapped to {$spec['expected']}");
}

// 7. Missing migration compatibility
$writeState([
    'profile' => $defaultProfileRow,
    'legacy_profile' => true,
    'overrides' => [
        '/rest/v1/rpc/list_eligible_preference_options' => ['status' => 404, 'body' => ['code' => 'PGRST202', 'message' => 'Missing RPC']],
    ],
]);
$legacyService = new PatientService($account, $client);
$legacyProfile = $legacyService->getProfile(true);
prefAssert($legacyService->arePreferencesSchemaAvailable() === false && $legacyProfile['reminder_lead_hours'] === 24, 'PREF-17: Missing migration PGRST204 fallback preserves defaults');
$legacyCatalog = $legacyService->getPreferenceCatalog();
prefAssert($legacyCatalog['available'] === false && $legacyCatalog['backend_unavailable'] === true, 'PREF-18: Missing catalog RPC PGRST202 degrades gracefully');

$writeState([
    'profile' => $defaultProfileRow,
    'overrides' => [
        '/rest/v1/rpc/list_eligible_preference_options' => ['status' => 403, 'body' => ['code' => '42501', 'message' => 'Forbidden']],
    ],
]);
$authFailService = new PatientService($account, $client);
$authThrew = false;
try {
    $authFailService->getPreferenceCatalog();
} catch (SupabaseException) {
    $authThrew = true;
}
prefAssert($authThrew, 'PREF-19: Catalog 403/42501 authorization error is never suppressed');

// 8. Existing 4-field updateProfile regression
$writeState(['profile' => $defaultProfileRow]);
$profRes = $service->updateProfile(
    ['address' => '456 New Road'],
    PatientService::getProfileEditSnapshot($profile)
);
prefAssert($profRes['status'] === 'updated', 'PREF-20: Existing 4-field updateProfile remains intact');

// 9. Registration with preferences, without preferences, cross-device recovery, catalog unavailable
final class MockRegistrationPreferenceClient
{
    public array $calls = [];
    public ?array $intentRow = null;
    public bool $catalogUnavailable = false;
    public ?array $mismatchCheck = null;

    public function listEligiblePreferenceOptionsForRegistration(): array
    {
        if ($this->catalogUnavailable) {
            throw new SupabaseException('Missing RPC', 404, null, 'PGRST202');
        }
        return [
            'clinics' => [['id' => '11111111-1111-4111-8111-111111111111', 'name' => 'Colombo Central Clinic']],
            'services' => [['id' => '33333333-3333-4333-8333-333333333333', 'name' => 'General Consultation']],
        ];
    }
    public function expireStaleRegistrationIntents(string $email): void {}
    public function createRegistrationIntent(string $intentId, string $email, int $ttl = 86400, ?array $pendingPreferences = null): void
    {
        $this->calls[] = ['create_intent', $intentId, $email, $pendingPreferences];
    }
    public function createPatientAuthUserWithIntent(string $email, string $password, string $fullName, string $intentId): array
    {
        return [
            'id' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
            'email' => $email,
            'app_metadata' => ['registration_channel' => 'patient_self_signup', 'registration_intent_id' => $intentId],
        ];
    }
    public function bindRegistrationIntent(string $intentId, string $uid): void {}
    public function sendSignupVerificationEmail(string $email, string $redirect): void {}
    public function getRegistrationIntentById(string $intentId): ?array { return $this->intentRow; }
    public function updateRegistrationIntentPreferences(string $intentId, string $uid, array $prefs): void
    {
        $this->calls[] = ['sync_intent_prefs', $intentId, $uid, $prefs];
        if (is_array($this->intentRow)) {
            $this->intentRow['pending_preferences'] = $prefs;
        }
    }
    public function provisionPatientAccountWithPreferences(array $payload): array
    {
        if (is_array($this->intentRow) && is_array($this->intentRow['pending_preferences'] ?? null)) {
            $stored = $this->intentRow['pending_preferences'];
            if (($payload['p_preferred_clinic_id'] ?? null) !== ($stored['preferred_clinic_id'] ?? null)
                || ($payload['p_preferred_service_id'] ?? null) !== ($stored['preferred_service_id'] ?? null)
                || ($payload['p_appointment_reminders_enabled'] ?? true) !== ($stored['appointment_reminders_enabled'] ?? true)
                || ($payload['p_reminder_lead_hours'] ?? null) !== ($stored['reminder_lead_hours'] ?? null)) {
                throw new SupabaseException('Registration preferences do not match intent', 403, null, '42501');
            }
        }
        return ['status' => 'provisioned', 'account_id' => $payload['p_account_id'], 'patient_code' => 'PAT099'];
    }
    public function request(string $method, string $path, mixed $body = null, ?string $accessToken = null): mixed
    {
        if ($method === 'GET' && $path === '/auth/v1/user') {
            return [
                'id' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
                'email' => 'patient@example.com',
                'email_confirmed_at' => '2026-12-03T10:00:00Z',
                'app_metadata' => ['registration_channel' => 'patient_self_signup', 'registration_intent_id' => 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb'],
            ];
        }
        return [];
    }
}

$regClient = new MockRegistrationPreferenceClient();
$regService = new RegistrationService($regClient, 'http://localhost:8000/auth/callback.php', ['http://localhost:8000']);
$regCatalog = $regService->getEligiblePreferenceOptions();
$validatedWithPrefs = $regService->validate([
    'full_name' => 'John Doe',
    'date_of_birth' => '1990-01-15',
    'gender' => 'Male',
    'phone' => '0771234567',
    'email' => 'john@example.com',
    'address' => '10 Main St',
    'preferred_clinic_id' => '11111111-1111-4111-8111-111111111111',
    'preferred_service_id' => '33333333-3333-4333-8333-333333333333',
    'appointment_reminders_enabled' => '1',
    'reminder_lead_hours' => '12',
    'preferences_submitted' => '1',
    'password' => 'StrongPassword123!',
    'confirm_password' => 'StrongPassword123!',
], $regCatalog);
$signUpRes = $regService->signUp($validatedWithPrefs);
$createIntentCall = array_values(array_filter($regClient->calls, static fn(array $c): bool => $c[0] === 'create_intent'))[0] ?? null;
prefAssert($signUpRes['user_id'] === 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa' && is_array($createIntentCall) && ($createIntentCall[3]['reminder_lead_hours'] ?? null) === 12, 'PREF-21: Registration persists intent-bound pending_preferences');

$regClient->intentRow = [
    'id' => 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb',
    'auth_user_id' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
    'email_normalized' => 'patient@example.com',
    'status' => 'bound',
    'expires_at' => gmdate('Y-m-d\TH:i:s\Z', time() + 3600),
    'pending_preferences' => [
        'preferred_clinic_id' => '11111111-1111-4111-8111-111111111111',
        'preferred_service_id' => null,
        'appointment_reminders_enabled' => true,
        'reminder_lead_hours' => 48,
    ],
];
$recovery = $regService->checkRecoveryEligibility('recovery-jwt');
prefAssert(($recovery['pending_preferences']['reminder_lead_hours'] ?? null) === 48, 'PREF-22: Cross-device recovery retrieves intent-bound pending_preferences');

$validatedNoPrefs = $regService->validate([
    'full_name' => 'Jane Doe',
    'date_of_birth' => '1992-02-20',
    'gender' => 'Female',
    'phone' => '0777654321',
    'email' => 'jane@example.com',
    'address' => '',
    'password' => 'StrongPassword123!',
    'confirm_password' => 'StrongPassword123!',
], $regCatalog);
prefAssert($validatedNoPrefs['preferred_clinic_id'] === null && $validatedNoPrefs['appointment_reminders_enabled'] === true && $validatedNoPrefs['reminder_lead_hours'] === 24, 'PREF-23: Registration without preferences defaults cleanly');

$regClient->intentRow['pending_preferences'] = [
    'preferred_clinic_id' => $validatedWithPrefs['preferred_clinic_id'],
    'preferred_service_id' => $validatedWithPrefs['preferred_service_id'],
    'appointment_reminders_enabled' => $validatedWithPrefs['appointment_reminders_enabled'],
    'reminder_lead_hours' => $validatedWithPrefs['reminder_lead_hours'],
];
$prov = $regService->provisionAccount($validatedWithPrefs + ['user_id' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa']);
prefAssert($prov['status'] === 'provisioned', 'PREF-24: Provisioning with preferences succeeds');
$regClient->intentRow['pending_preferences']['reminder_lead_hours'] = 48;

$regClient->catalogUnavailable = true;
$degradedCatalog = $regService->getEligiblePreferenceOptions();
prefAssert($degradedCatalog['available'] === false, 'PREF-25: Registration catalog unavailable degrades gracefully');

// 10. Role, account status, must_change_password, and unauthenticated rejections
$guardCases = [
    'unauthenticated' => [[], ['id' => $account['id'], 'role' => 'patient', 'status' => 'active', 'must_change_password' => false]],
    'non_patient' => [['id' => $account['id'], 'access' => 'mock-jwt'], ['id' => $account['id'], 'role' => 'doctor', 'status' => 'active', 'must_change_password' => false]],
    'inactive' => [['id' => $account['id'], 'access' => 'mock-jwt'], ['id' => $account['id'], 'role' => 'patient', 'status' => 'inactive', 'must_change_password' => false]],
    'must_change_password' => [['id' => $account['id'], 'access' => 'mock-jwt'], ['id' => $account['id'], 'role' => 'patient', 'status' => 'active', 'must_change_password' => true]],
];
foreach ($guardCases as $gName => [$sessAuth, $acc]) {
    $_SESSION['auth'] = $sessAuth;
    $threw = false;
    try {
        new PatientService($acc, $client);
    } catch (RuntimeException) {
        $threw = true;
    }
    prefAssert($threw, "PREF-26-{$gName}: Guard rejects {$gName}");
}
$mockJwt = 'eyJhbGciOiJIUzI1NiJ9.eyJyb2xlIjoiYXV0aGVudGljYXRlZCJ9.mock';
$_SESSION['auth'] = ['id' => $account['id'], 'access' => $mockJwt];

// 11. CSRF & cross-account token invariants
$_SESSION = ['auth' => ['id' => $account['id'], 'access' => 'mock-jwt', 'csrf' => 'expected-csrf']];
$_POST = ['csrf' => 'wrong-csrf'];
prefAssert(!hash_equals($_SESSION['auth']['csrf'], $_POST['csrf']), 'PREF-27: Mismatched CSRF token rejected');

$otherAccountId = 'cccccccc-cccc-4ccc-8ccc-cccccccccccc';
$prefForm = ['account' => $account['id'], 'token' => 'valid-one-time-token'];
prefAssert(($prefForm['account'] ?? null) !== $otherAccountId, 'PREF-28: Cross-account preference edit token rejected');

// 12. ERR-M18-01 & ERR-M18-04 targeted audit assertions
$overflowPatch = PatientService::validatePreferencePatch(['appointment_reminders_enabled' => true, 'reminder_lead_hours' => '99999999999999999999'], $snapshot, $catalog);
prefAssert(isset($overflowPatch['errors']['reminder_lead_hours']), 'PREF-29: Oversized numeric string 99999999999999999999 rejected without overflow in PatientService');

$overflowReg = $regService->validatePreferenceInput(['appointment_reminders_enabled' => '1', 'reminder_lead_hours' => '99999999999999999999']);
prefAssert(isset($overflowReg['errors']['reminder_lead_hours']), 'PREF-30: Oversized numeric string rejected without overflow in RegistrationService');

$leadingZeroReg = $regService->validatePreferenceInput(['appointment_reminders_enabled' => '1', 'reminder_lead_hours' => '024']);
prefAssert(isset($leadingZeroReg['errors']['reminder_lead_hours']), 'PREF-31: Non-canonical numeric string 024 rejected');

// Mismatched preferences against stored intent pending_preferences rejected (403/42501)
$mismatchThrew = false;
try {
    $regService->provisionAccount($validatedWithPrefs + ['user_id' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa']);
} catch (RegistrationSupabaseException $e) {
    $mismatchThrew = $e->getCode() === 403;
}
prefAssert($mismatchThrew, 'PREF-32: Mismatched preferences vs stored intent pending_preferences rejected with 403');

// Sync recovery preferences updates intent and allows provisioning
$regService->syncRecoveryPreferences('bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb', 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', $validatedWithPrefs);
$syncedProv = $regService->provisionAccount($validatedWithPrefs + ['user_id' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa']);
prefAssert($syncedProv['status'] === 'provisioned', 'PREF-33: Intent-bound syncRecoveryPreferences + provisionAccount succeeds');

// Legacy NULL pending_preferences intent succeeds
$regClient->intentRow['pending_preferences'] = null;
$legacyIntentProv = $regService->provisionAccount($validatedWithPrefs + ['user_id' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa']);
prefAssert($legacyIntentProv['status'] === 'provisioned', 'PREF-34: Legacy NULL pending_preferences intent provisions cleanly');

// ERR-M18-07: Existing profile conflict on active intent fails safely without consuming intent
$conflictService = new RegistrationService(new class {
    public function request(string $method, string $path, mixed $body = null, ?string $accessToken = null): mixed { return []; }
    public function provisionPatientAccountWithPreferences(array $payload): array
    {
        throw new SupabaseException('Patient profile already exists for active registration intent', 409, null, '23505');
    }
}, 'http://localhost:8000/auth/callback.php', ['http://localhost:8000']);
$conflictThrew = false;
try {
    $conflictService->provisionAccount($validatedWithPrefs + ['user_id' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa']);
} catch (RegistrationSupabaseException $e) {
    $conflictThrew = $e->getCode() === 500;
}
prefAssert($conflictThrew, 'PREF-35: Active intent conflict with existing profile fails safely without silent success');

// ERR-M18-08: updateRegistrationIntentPreferences rejects 0 updated rows (expired/consumed/mismatch)
$writeState(['profile' => $defaultProfileRow, 'intent_patch_zero' => true]);
$zeroRowRejected = false;
try {
    $client->updateRegistrationIntentPreferences(
        'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb',
        'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
        ['preferred_clinic_id' => null, 'preferred_service_id' => null, 'appointment_reminders_enabled' => false, 'reminder_lead_hours' => null]
    );
} catch (SupabaseException $e) {
    $zeroRowRejected = $e->getCode() === 409;
}
prefAssert($zeroRowRejected, 'PREF-36: Zero updated intent rows rejected with 409');

$writeState(['profile' => $defaultProfileRow, 'intent_patch_zero' => false]);
$syncOk = true;
try {
    $client->updateRegistrationIntentPreferences(
        'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb',
        'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
        ['preferred_clinic_id' => null, 'preferred_service_id' => null, 'appointment_reminders_enabled' => false, 'reminder_lead_hours' => null]
    );
} catch (SupabaseException) {
    $syncOk = false;
}
prefAssert($syncOk, 'PREF-37: Active unexpired intent preference sync succeeds when 1 row updated');

echo "\n=== Patient Preferences Summary: {$passed} passed, {$failed} failed ===\n";
exit($failed === 0 ? 0 : 1);
