<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/services/patient-service.php';

$passed = 0;
$failed = 0;

function dirAssert(bool $condition, string $label): void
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

$tmpDir = sys_get_temp_dir() . '/pat_dir_test_' . getmypid();
@mkdir($tmpDir, 0777, true);
$stateFile = $tmpDir . '/state.json';
$logFile = $tmpDir . '/requests.log';
$router = $tmpDir . '/router.php';

file_put_contents($router, <<<PHP
<?php
\$state = json_decode((string) file_get_contents('{$stateFile}'), true) ?: [];
\$uri = \$_SERVER['REQUEST_URI'] ?? '/';
\$path = parse_url(\$uri, PHP_URL_PATH) ?: '/';
\$method = \$_SERVER['REQUEST_METHOD'] ?? 'GET';
file_put_contents('{$logFile}', \$method . ' ' . \$path . "\\n", FILE_APPEND);
header('Content-Type: application/json');

if (isset(\$state['overrides'][\$path])) {
    \$ov = \$state['overrides'][\$path];
    http_response_code(\$ov['status'] ?? 200);
    echo json_encode(\$ov['body']);
    exit;
}

if (\$method === 'GET' && \$path === '/rest/v1/patient_profiles') {
    echo json_encode([\$state['profile']]);
    exit;
}

if (\$method === 'POST' && \$path === '/rest/v1/rpc/list_patient_services_and_availability') {
    echo json_encode(\$state['directory']);
    exit;
}

if (\$method === 'POST' && \$path === '/rest/v1/rpc/list_public_doctors') {
    echo json_encode(\$state['doctors'] ?? []);
    exit;
}

if (\$method === 'POST' && \$path === '/rest/v1/rpc/list_eligible_clinic_services') {
    echo json_encode(\$state['clinic_services'] ?? []);
    exit;
}

http_response_code(404);
echo json_encode(['code' => 'PGRST202', 'message' => 'Not found', 'path' => \$path]);
PHP);

$port = 18990 + (getmypid() % 100);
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
    @unlink($tmpDir . '/requests.log');
    @unlink($tmpDir . '/router.php');
    @rmdir($tmpDir);
});

putenv("SUPABASE_URL=http://127.0.0.1:{$port}");
putenv('SUPABASE_PUBLISHABLE_KEY=sb_publishable_mock');
putenv('SUPABASE_ANON_KEY=sb_anon_mock');
putenv('http_proxy=');
putenv('https_proxy=');

$account = [
    'id' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
    'email' => 'patient@example.com',
    'role' => 'patient',
    'status' => 'active',
    'must_change_password' => false,
];
$mockJwt = 'eyJhbGciOiJIUzI1NiJ9.eyJyb2xlIjoiYXV0aGVudGljYXRlZCJ9.mock';
$_SESSION['auth'] = ['id' => $account['id'], 'access' => $mockJwt];

$clinicAId = '11111111-1111-4111-8111-111111111111';
$clinicBId = '22222222-2222-4222-8222-222222222222';
$svcAId = '33333333-3333-4333-8333-333333333333';
$svcBId = '44444444-4444-4444-8444-444444444444';

$profileRow = [
    'id' => '99999999-9999-4999-8999-999999999999',
    'account_id' => $account['id'],
    'patient_code' => 'PAT001',
    'full_name' => 'Jane Patient',
    'contact_number' => '+94771234567',
    'date_of_birth' => '1995-05-05',
    'gender' => 'Female',
    'address' => '123 Clinic Road',
    'preferred_clinic_id' => $clinicAId,
    'preferred_service_id' => $svcAId,
    'appointment_reminders_enabled' => true,
    'reminder_lead_hours' => 24,
];

$directoryPayload = [
    'services' => [
        ['id' => $svcAId, 'service_code' => 'SRV001', 'name' => 'General Consultation', 'description' => 'Primary care visit'],
        ['id' => $svcBId, 'service_code' => 'SRV002', 'name' => 'Cardiology Follow-up', 'description' => 'Heart specialist review'],
    ],
    'clinics' => [
        ['id' => $clinicAId, 'clinic_code' => 'CLN001', 'name' => 'Colombo Central Clinic', 'timezone' => 'Asia/Colombo'],
        ['id' => $clinicBId, 'clinic_code' => 'CLN002', 'name' => 'Kandy Branch Clinic', 'timezone' => 'Asia/Colombo'],
    ],
    // Doctor DOC001 offers Service A at Clinic A (with open slots today) and Service B at Clinic B (0 open slots)
    'offerings' => [
        [
            'doctor_code' => 'DOC001',
            'doctor_name' => 'Dr. Alice',
            'clinic_id' => $clinicAId,
            'clinic_code' => 'CLN001',
            'clinic_name' => 'Colombo Central Clinic',
            'clinic_timezone' => 'Asia/Colombo',
            'service_id' => $svcAId,
            'service_code' => 'SRV001',
            'service_name' => 'General Consultation',
            'clinic_service_id' => '55555555-5555-4555-8555-555555555555',
            'has_open_slots' => true,
            'open_slot_count' => 3,
            'available_today' => true,
            'available_next_7_days' => true,
            'next_available_at' => '2026-12-04T09:00:00+05:30',
        ],
        [
            'doctor_code' => 'DOC001',
            'doctor_name' => 'Dr. Alice',
            'clinic_id' => $clinicBId,
            'clinic_code' => 'CLN002',
            'clinic_name' => 'Kandy Branch Clinic',
            'clinic_timezone' => 'Asia/Colombo',
            'service_id' => $svcBId,
            'service_code' => 'SRV002',
            'service_name' => 'Cardiology Follow-up',
            'clinic_service_id' => '66666666-6666-4666-8666-666666666666',
            'has_open_slots' => false,
            'open_slot_count' => 0,
            'available_today' => false,
            'available_next_7_days' => false,
            'next_available_at' => null,
        ],
    ],
];

$doctorsPayload = [
    [
        'doctor_code' => 'DOC001',
        'full_name' => 'Dr. Alice',
        'specialisations' => ['General Medicine', 'Cardiology'],
        'assignments' => [
            ['clinic_code' => 'CLN001', 'clinic' => 'Colombo Central Clinic', 'service_code' => 'SRV001', 'service' => 'General Consultation'],
            ['clinic_code' => 'CLN002', 'clinic' => 'Kandy Branch Clinic', 'service_code' => 'SRV002', 'service' => 'Cardiology Follow-up'],
        ],
    ],
];

$writeState = static function (array $s) use ($stateFile): void {
    file_put_contents($stateFile, json_encode($s));
};

$client = SupabaseClient::fromEnvironment();

// 1. Directory RPC load & caching
$writeState(['profile' => $profileRow, 'directory' => $directoryPayload, 'doctors' => $doctorsPayload]);
$svc = new PatientService($account, $client);
$dir = $svc->getServicesDirectory();
dirAssert($dir['availability_known'] === true && count($dir['services']) === 2 && count($dir['offerings']) === 2, 'DIR-01: Services directory loads services, clinics, and offerings');

// 2. Cross-assignment correctness: Clinic A + Service B must NOT match DOC001
$crossAssignMatch = false;
foreach ($dir['offerings'] as $off) {
    if (PatientService::offeringMatchesFilters($off, 'CLN001', 'SRV002', '', true)) {
        $crossAssignMatch = true;
    }
}
dirAssert(!$crossAssignMatch, 'DIR-02: Cross-assignment Clinic A + Service B rejected');

// 3. Cross-clinic availability isolation: Clinic B + has_open_slots must NOT match DOC001
$crossClinicAvail = false;
foreach ($dir['offerings'] as $off) {
    if (PatientService::offeringMatchesFilters($off, 'CLN002', '', 'has_open_slots', true)) {
        $crossClinicAvail = true;
    }
}
dirAssert(!$crossClinicAvail, 'DIR-03: Clinic B + has_open_slots does not leak Clinic A open slots');

// 4. Valid combined match: Clinic A + Service A + today
$validToday = false;
foreach ($dir['offerings'] as $off) {
    if (PatientService::offeringMatchesFilters($off, 'CLN001', 'SRV001', 'today', true)) {
        $validToday = true;
    }
}
dirAssert($validToday, 'DIR-04: Valid Clinic A + Service A + today matches');

// 5. M18 preference resolution (valid & inactive)
$resolved = PatientService::resolveDirectoryPreferences($profileRow, $dir);
dirAssert(($resolved['clinic']['code'] ?? '') === 'CLN001' && ($resolved['service']['code'] ?? '') === 'SRV001' && !$resolved['clinic_unavailable'], 'DIR-05: Active M18 preferences resolve to canonical codes and display names');

$inactiveProfile = $profileRow;
$inactiveProfile['preferred_clinic_id'] = '77777777-7777-4777-8777-777777777777';
$resolvedInactive = PatientService::resolveDirectoryPreferences($inactiveProfile, $dir);
dirAssert($resolvedInactive['clinic'] === null && $resolvedInactive['clinic_unavailable'] === true, 'DIR-06: Inactive saved preference flagged without exposing UUID');

// 6. Missing RPC PGRST202 fallback preserves discovery with availability_known=false
$writeState([
    'profile' => $profileRow,
    'doctors' => $doctorsPayload,
    'clinic_services' => [
        ['clinic_service_id' => '55555555-5555-4555-8555-555555555555', 'clinic_name' => 'Colombo Central Clinic', 'service_name' => 'General Consultation'],
    ],
    'overrides' => [
        '/rest/v1/rpc/list_patient_services_and_availability' => ['status' => 404, 'body' => ['code' => 'PGRST202', 'message' => 'Missing RPC']],
    ],
]);
$fallbackSvc = new PatientService($account, $client);
$fallbackDir = $fallbackSvc->getServicesDirectory();
dirAssert($fallbackDir['availability_known'] === false && count($fallbackDir['services']) === 2 && $fallbackDir['offerings'][0]['has_open_slots'] === null, 'DIR-07: PGRST202 fallback keeps services with unknown (null) availability');

// 7. Authorization failure (403/42501) fails closed and never falls back
$writeState([
    'profile' => $profileRow,
    'overrides' => [
        '/rest/v1/rpc/list_patient_services_and_availability' => ['status' => 403, 'body' => ['code' => '42501', 'message' => 'Access denied']],
    ],
]);
$authFailSvc = new PatientService($account, $client);
$authThrew = false;
try {
    $authFailSvc->getServicesDirectory();
} catch (SupabaseException) {
    $authThrew = true;
}
dirAssert($authThrew, 'DIR-08: 403/42501 authorization error fails closed');

// 8. Navigation order check
$nav = require __DIR__ . '/../app/config/patient-navigation.php';
$ids = array_column($nav[0]['children'] ?? [], 'id');
dirAssert($ids === ['dashboard', 'services', 'doctors', 'appointments', 'notifications', 'consultations', 'profile', 'support'], 'DIR-09: Sidebar navigation places services between dashboard and doctors');

// 9. Dashboard Healthcare Services link check (static verification of index.php output markup)
$indexSrc = (string) file_get_contents(__DIR__ . '/../public/patient/index.php');
dirAssert(str_contains($indexSrc, '/patient/services.php') && str_contains($indexSrc, 'View All Services'), 'DIR-10: Dashboard includes View All Services and interactive service links');

// 10. SQLSTATE 42883 missing-RPC fallback
$writeState([
    'profile' => $profileRow,
    'doctors' => $doctorsPayload,
    'clinic_services' => [
        ['clinic_service_id' => '55555555-5555-4555-8555-555555555555', 'clinic_name' => 'Colombo Central Clinic', 'service_name' => 'General Consultation'],
    ],
    'overrides' => [
        '/rest/v1/rpc/list_patient_services_and_availability' => ['status' => 404, 'body' => ['code' => '42883', 'message' => 'function does not exist']],
    ],
]);
$svc42883 = new PatientService($account, $client);
$dir42883 = $svc42883->getServicesDirectory();
dirAssert($dir42883['availability_known'] === false && count($dir42883['services']) === 2 && $dir42883['offerings'][0]['available_today'] === null, 'DIR-11: SQLSTATE 42883 fallback keeps services with unknown (null) availability');

// 11. Unrelated DB error (500/50000) fails closed without falling back
$writeState([
    'profile' => $profileRow,
    'overrides' => [
        '/rest/v1/rpc/list_patient_services_and_availability' => ['status' => 500, 'body' => ['code' => '50000', 'message' => 'Internal database error']],
    ],
]);
$dbErrSvc = new PatientService($account, $client);
$dbErrThrew = false;
try {
    $dbErrSvc->getServicesDirectory();
} catch (SupabaseException) {
    $dbErrThrew = true;
}
dirAssert($dbErrThrew, 'DIR-12: Unrelated 500/50000 database error fails closed');

// 12. Confirmed zero availability vs unknown (null) availability
$zeroOffering = [
    'clinic_id' => $clinicBId,
    'clinic_code' => 'CLN002',
    'clinic_name' => 'Kandy Branch Clinic',
    'service_id' => $svcBId,
    'service_code' => 'SRV002',
    'service_name' => 'Cardiology Follow-up',
    'has_open_slots' => false,
    'available_today' => false,
    'available_next_7_days' => false,
];
$nullOffering = [
    'clinic_id' => $clinicBId,
    'clinic_code' => 'CLN002',
    'clinic_name' => 'Kandy Branch Clinic',
    'service_id' => $svcBId,
    'service_code' => 'SRV002',
    'service_name' => 'Cardiology Follow-up',
    'has_open_slots' => null,
    'available_today' => null,
    'available_next_7_days' => null,
];
dirAssert(
    PatientService::offeringMatchesFilters($zeroOffering, 'CLN002', 'SRV002', 'has_open_slots', true) === false
    && PatientService::offeringMatchesFilters($zeroOffering, 'CLN002', 'SRV002', '', true) === true
    && PatientService::offeringMatchesFilters($nullOffering, 'CLN002', 'SRV002', 'has_open_slots', false) === true,
    'DIR-13: Confirmed zero availability excluded by open-slot filter while unknown availability is ignored'
);

// 13. Combined clinic + service + availability filtering
$weekOnlyOffering = [
    'clinic_id' => $clinicAId,
    'clinic_code' => 'CLN001',
    'clinic_name' => 'Colombo Central Clinic',
    'service_id' => $svcAId,
    'service_code' => 'SRV001',
    'service_name' => 'General Consultation',
    'has_open_slots' => true,
    'available_today' => false,
    'available_next_7_days' => true,
];
dirAssert(
    PatientService::offeringMatchesFilters($weekOnlyOffering, 'CLN001', 'SRV001', 'next_7_days', true) === true
    && PatientService::offeringMatchesFilters($weekOnlyOffering, 'CLN001', 'SRV001', 'today', true) === false,
    'DIR-14: Combined clinic + service + availability filters evaluate together accurately'
);

// 14. Invalid availability filter parameter handled safely
dirAssert(
    PatientService::offeringMatchesFilters($weekOnlyOffering, 'CLN001', 'SRV001', 'bogus_filter', true) === true
    && PatientService::offeringMatchesFilters($weekOnlyOffering, 'UNKNOWN_CLINIC', 'SRV001', '', true) === false,
    'DIR-15: Invalid availability value does not crash and unknown clinic filter matches nothing'
);

// 15. Output escaping & empty/error states in services.php and doctors.php
$servicesSrc = (string) file_get_contents(__DIR__ . '/../public/patient/services.php');
$doctorsSrc = (string) file_get_contents(__DIR__ . '/../public/patient/doctors.php');
$bookSrc = (string) file_get_contents(__DIR__ . '/../public/patient/book-appointment.php');
$docProfileSrc = (string) file_get_contents(__DIR__ . '/../public/patient/doctor-profile.php');
dirAssert(
    str_contains($servicesSrc, 'dashboardEscape(')
    && str_contains($servicesSrc, 'No healthcare services found')
    && str_contains($servicesSrc, 'Unable to load healthcare services')
    && str_contains($doctorsSrc, 'dashboardEscape('),
    'DIR-16: Services and Doctors pages escape output and define empty/error states'
);

// 16. Booking URL parameter compatibility across all navigation paths
dirAssert(
    str_contains($bookSrc, "bookingInput(\$input, 'code')")
    && str_contains($bookSrc, "bookingInput(\$input, 'clinic_service')")
    && str_contains($docProfileSrc, "\$_GET['code']")
    && str_contains($servicesSrc, "'code' =>")
    && str_contains($servicesSrc, "'clinic_service' =>")
    && str_contains($doctorsSrc, "'code' => \$doctorCode")
    && str_contains($doctorsSrc, "'clinic_service' => \$matchingBookServiceId"),
    'DIR-17: Booking and doctor profile links match exact code and clinic_service contract'
);

// 17. Preference application causes zero profile writes in request log
$reqLog = (string) @file_get_contents($logFile);
dirAssert(
    !str_contains($reqLog, 'PATCH ') && !str_contains($reqLog, 'update_patient_preferences'),
    'DIR-18: Resolving or applying preferences performs zero profile write requests'
);

// 18. Empty directory payload returns clean empty structures
$writeState([
    'profile' => $profileRow,
    'directory' => ['services' => [], 'clinics' => [], 'offerings' => []],
]);
$emptySvc = new PatientService($account, $client);
$emptyDir = $emptySvc->getServicesDirectory();
dirAssert(
    $emptyDir['availability_known'] === true
    && $emptyDir['services'] === []
    && $emptyDir['clinics'] === []
    && $emptyDir['offerings'] === [],
    'DIR-19: Empty directory payload returns clean empty arrays with known availability'
);

// 19. Server-rendered and JavaScript filtering consistency in doctors.php
dirAssert(
    str_contains($doctorsSrc, "'csId' => (string) (\$o['clinic_service_id'] ?? '')")
    && str_contains($doctorsSrc, "bookParams.set('code', item.doctorCode)")
    && str_contains($doctorsSrc, "bookParams.set('clinic_service', matchedOfferings[0].csId)"),
    'DIR-20: Doctors page JS filtering keeps booking clinic_service parameter consistent with PHP'
);

$locationsPath = '/rest/v1/rpc/list_patient_clinic_locations';
$writeState(['overrides' => [$locationsPath => ['body' => [
    ['clinic_id' => $clinicAId, 'address' => '  Eligible address  '],
    ['clinic_id' => $clinicAId, 'address' => 'Repeated address'],
    ['clinic_id' => $clinicBId, 'address' => '   '],
    ['clinic_id' => 'invalid', 'address' => 'Invalid identifier'],
    'malformed row',
]]]]);
$locations = new PatientService($account, $client);
$expectedLocations = [$clinicAId => 'Eligible address'];
dirAssert(
    $locations->getClinicAddresses() === $expectedLocations
    && $locations->getClinicAddresses() === $expectedLocations
    && substr_count((string) file_get_contents($logFile), "POST $locationsPath\n") === 1,
    'Clinic addresses use canonical IDs, ignore malformed or repeated rows and make one lookup'
);
$writeState(['overrides' => [$locationsPath => ['status' => 503, 'body' => ['code' => 'PGRST503']]]]);
$unavailableLocations = new PatientService($account, $client);
dirAssert(
    $unavailableLocations->getClinicAddresses() === []
    && $unavailableLocations->getClinicAddresses() === []
    && substr_count((string) file_get_contents($logFile), "POST $locationsPath\n") === 2,
    'An unavailable address RPC keeps the clinic-name fallback and does not retry in the same request'
);

echo "\n=== Patient Services Directory Summary: {$passed} passed, {$failed} failed ===\n";
exit($failed === 0 ? 0 : 1);
