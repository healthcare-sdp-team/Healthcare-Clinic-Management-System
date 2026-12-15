<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/services/patient-service.php';

$passed = 0;
$failed = 0;

function m20Assert(bool $condition, string $label): void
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

$tmpDir = sys_get_temp_dir() . '/pat_m20_test_' . getmypid();
@mkdir($tmpDir, 0777, true);
$stateFile = $tmpDir . '/state.json';
$logFile = $tmpDir . '/requests.log';
$rpcBodyFile = $tmpDir . '/rpc_body.json';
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

if (\$method === 'POST' && \$path === '/auth/v1/token') {
    \$credentials = json_decode((string) file_get_contents('php://input'), true);
    if ((\$credentials['email'] ?? null) !== 'patient@example.test'
        || (\$credentials['password'] ?? null) !== 'm20-fixture-password') {
        http_response_code(401);
        echo '{}';
        exit;
    }
    echo json_encode([
        'access_token' => 'eyJhbGciOiJIUzI1NiJ9.eyJyb2xlIjoiYXV0aGVudGljYXRlZCJ9.mock',
        'refresh_token' => 'fixture-refresh',
        'expires_in' => 3600,
    ]);
    exit;
}

if (\$method === 'GET' && \$path === '/auth/v1/user') {
    echo json_encode(['id' => '22222222-2222-4222-8222-222222222222', 'email' => 'patient@example.test']);
    exit;
}

if (\$method === 'POST' && \$path === '/rest/v1/rpc/get_authenticated_account_access') {
    echo json_encode([['id' => '22222222-2222-4222-8222-222222222222', 'role' => 'patient', 'status' => 'active', 'must_change_password' => false, 'has_access' => true]]);
    exit;
}

if (\$method === 'GET' && \$path === '/rest/v1/notifications') {
    \$notifications = \$state['dashboard_bundle']['notifications'] ?? [];
    header('Content-Range: */' . count(\$notifications));
    echo json_encode(\$notifications);
    exit;
}

if (\$method === 'POST' && \$path === '/rest/v1/rpc/get_patient_dashboard_bundle' && isset(\$state['dashboard_bundle'])) {
    echo json_encode(\$state['dashboard_bundle'] + ['appointments' => \$state['appointments']]);
    exit;
}

if (\$method === 'POST' && \$path === '/rest/v1/rpc/list_eligible_clinic_services' && isset(\$state['dashboard_bundle'])) {
    echo json_encode(\$state['dashboard_bundle']['services']);
    exit;
}

if (\$method === 'POST' && \$path === '/rest/v1/rpc/list_public_doctors' && isset(\$state['dashboard_bundle'])) {
    echo '[]';
    exit;
}

if (\$method === 'GET' && \$path === '/rest/v1/rpc/list_patient_consultations' && isset(\$state['dashboard_bundle'])) {
    header('Content-Range: */0');
    echo '[]';
    exit;
}

if (\$method === 'GET' && \$path === '/rest/v1/patient_profiles') {
    echo json_encode([\$state['profile']]);
    exit;
}

if (\$method === 'GET' && \$path === '/rest/v1/appointments') {
    \$rows = \$state['appointments'] ?? [];
    if (!empty(\$state['use_appointment_rest_pages'])) {
        \$total = count(\$rows);
        \$cursor = \$_GET['appointment_code'] ?? '';
        if (str_starts_with(\$cursor, 'gt.')) {
            \$rows = array_values(array_filter(\$rows, static fn(array \$row): bool =>
                strcmp(\$row['appointment_code'], substr(\$cursor, 3)) > 0
            ));
        }
        \$rows = array_slice(\$rows, 0, (int) (\$_GET['limit'] ?? 100));
        header('Content-Range: */' . \$total);
        echo json_encode(\$rows);
        exit;
    }
    if (isset(\$state['dashboard_bundle'])) {
        foreach (['appointment_code', 'id'] as \$column) {
            if (isset(\$_GET[\$column])) {
                \$filter = \$_GET[\$column];
                \$rows = array_values(array_filter(\$rows, static function (array \$row) use (\$column, \$filter): bool {
                    if (str_starts_with(\$filter, 'in.(') && str_ends_with(\$filter, ')')) {
                        return in_array(\$row[\$column], explode(',', substr(\$filter, 4, -1)), true);
                    }
                    return 'eq.' . \$row[\$column] === \$filter;
                }));
            }
        }
    }
    echo json_encode(\$rows);
    exit;
}

if (\$path === '/rest/v1/rpc/list_scheduling_patient_appointments') {
    echo json_encode(\$state['appointment_labels'] ?? []);
    exit;
}

if (\$method === 'POST' && \$path === '/rest/v1/rpc/resolve_patient_appointment_doctor_codes') {
    echo json_encode(\$state['doctor_codes'] ?? []);
    exit;
}

if (\$method === 'POST' && \$path === '/rest/v1/rpc/list_doctor_booking_slots') {
    echo json_encode(\$state['booking_slots'] ?? []);
    exit;
}

if (\$method === 'POST' && \$path === '/rest/v1/rpc/get_patient_appointments_bundle') {
    \$raw = json_decode((string) file_get_contents('php://input'), true) ?: [];
    \$after = \$raw['after_appointment_code'] ?? null;
    if (!empty(\$state['use_stress_pages'])) {
        echo json_encode(\$state['stress_pages'][\$after === null ? 0 : 1]);
    } elseif (isset(\$state['dashboard_bundle'])) {
        echo json_encode([
            'profile' => \$state['profile'],
            'unread_count' => \$state['dashboard_bundle']['unread_count'],
            'appointments' => \$state['appointments'],
            'has_more_appointments' => false,
        ]);
    } elseif (\$after !== null && isset(\$state['bundle_page_2'])) {
        echo json_encode(\$state['bundle_page_2']);
    } else {
        echo json_encode(\$state['bundle_page_1'] ?? []);
    }
    exit;
}

if (\$method === 'POST' && \$path === '/rest/v1/rpc/reschedule_patient_appointment') {
    \$body = (string) file_get_contents('php://input');
    file_put_contents('{$rpcBodyFile}', \$body);
    if (isset(\$state['dashboard_bundle'])) {
        \$input = json_decode(\$body, true);
        \$appointments = array_column(\$state['appointments'], null, 'id');
        \$slots = array_column(\$state['booking_slots'], null, 'slot_id');
        \$appointment = \$appointments[\$input['appointment'] ?? ''] ?? null;
        \$slot = \$slots[\$input['new_slot'] ?? ''] ?? null;
        if (\$appointment === null || \$slot === null || \$appointment['version'] !== (\$input['expected_version'] ?? null)
            || !in_array(\$appointment['status'], ['pending', 'confirmed'], true)
            || \$slot['slot_id'] === \$appointment['slot_id']
            || \$slot['doctor_code'] !== \$appointment['doctor_code']) {
            http_response_code(409);
            echo json_encode(['code' => '40001', 'message' => 'Fixture appointment or slot changed']);
            exit;
        }
        unset(\$slots[\$slot['slot_id']]);
        \$slots[\$appointment['slot_id']] = array_replace(\$slot, [
            'slot_id' => \$appointment['slot_id'],
            'start_at' => \$appointment['appointment_start'],
            'end_at' => \$appointment['appointment_end'],
        ]);
        \$updated = array_replace(\$appointment, [
            'slot_id' => \$slot['slot_id'],
            'appointment_start' => \$slot['start_at'],
            'appointment_end' => \$slot['end_at'],
            'version' => \$appointment['version'] + 1,
        ]);
        \$appointments[\$updated['id']] = \$updated;
        \$state['appointments'] = array_values(\$appointments);
        \$state['booking_slots'] = array_values(\$slots);
        if (file_put_contents('{$stateFile}', json_encode(\$state, JSON_THROW_ON_ERROR), LOCK_EX) === false) {
            http_response_code(500);
            echo json_encode(['code' => '50000', 'message' => 'Unable to persist fixture state']);
            exit;
        }
        echo json_encode(\$updated['version']);
        exit;
    }
    echo json_encode(\$state['reschedule_result'] ?? 2);
    exit;
}

http_response_code(404);
echo json_encode(['code' => 'PGRST202', 'message' => 'Not found']);
PHP);

$readyFile = getenv('M20_FIXTURE_READY') ?: null;
$port = $readyFile === null ? 19200 + (getmypid() % 100) : 19090;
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
    @unlink($tmpDir . '/rpc_body.json');
    @unlink($tmpDir . '/router.php');
    @rmdir($tmpDir);
});

putenv("SUPABASE_URL=http://127.0.0.1:{$port}");
putenv('SUPABASE_PUBLISHABLE_KEY=sb_publishable_mock');
putenv('SUPABASE_ANON_KEY=sb_anon_mock');
putenv('CLINIC_SUPABASE_EXECUTION_MODE=mock');

$patientId = '11111111-1111-4111-8111-111111111111';
$account = ['id' => '22222222-2222-4222-8222-222222222222', 'email' => 'patient@example.com', 'role' => 'patient', 'status' => 'active', 'must_change_password' => false];
$mockJwt = 'eyJhbGciOiJIUzI1NiJ9.eyJyb2xlIjoiYXV0aGVudGljYXRlZCJ9.mock';
if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}
$_SESSION['auth'] = ['id' => $account['id'], 'access' => $mockJwt];

$apptId = '33333333-3333-4333-8333-333333333333';
$doctorId = '44444444-4444-4444-8444-444444444444';
$clinicId = '55555555-5555-4555-8555-555555555555';
$clinicServiceId = '66666666-6666-4666-8666-666666666666';
$origSlotId = '77777777-7777-4777-8777-777777777777';
$newSlotId = '88888888-8888-4888-8888-888888888888';
$overlapSlotId = '99999999-9999-4999-8999-999999999999';

$profileRow = [
    'id' => $patientId,
    'account_id' => $account['id'],
    'patient_code' => 'PAT006',
    'full_name' => 'Test Patient',
    'contact_number' => '+94771234567',
];

$futureStart = (new DateTimeImmutable('+3 days', new DateTimeZone('UTC')))->format('Y-m-d\TH:i:sP');
$futureEnd = (new DateTimeImmutable('+3 days +30 minutes', new DateTimeZone('UTC')))->format('Y-m-d\TH:i:sP');

$baseAppt = [
    'id' => $apptId,
    'appointment_code' => 'APT015',
    'patient_id' => $patientId,
    'doctor_id' => $doctorId,
    'clinic_id' => $clinicId,
    'clinic_service_id' => $clinicServiceId,
    'slot_id' => $origSlotId,
    'appointment_start' => $futureStart,
    'appointment_end' => $futureEnd,
    'status' => 'confirmed',
    'booking_reason' => 'Follow up',
    'created_at' => '2026-12-01T00:00:00Z',
    'version' => 1,
];

$baseLabel = [
    'id' => $apptId,
    'appointment_code' => 'APT015',
    'doctor' => 'Dr. Nimal Perera',
    'clinic' => 'Colombo Central Clinic',
    'service' => 'Cardiology Follow-up',
    'reschedule_id' => null,
    'proposed_start' => null,
    'expires_at' => null,
    'reschedule_reason' => null,
];

$writeState = static function (array $s) use ($stateFile, $logFile): void {
    @unlink($logFile);
    file_put_contents($stateFile, json_encode($s));
};

$client = SupabaseClient::fromEnvironment();

// RSCH-01: Successful rescheduling
$writeState([
    'profile' => $profileRow,
    'appointments' => [$baseAppt],
    'appointment_labels' => [$baseLabel],
    'doctor_codes' => [['appointment_id' => $apptId, 'doctor_code' => 'DOC007']],
    'reschedule_result' => 2,
]);
$svc = new PatientService($account, $client);
$res1 = $svc->rescheduleAppointment('APT015', $newSlotId, 1, 'Need afternoon slot');
m20Assert($res1['outcome'] === 'rescheduled' && $res1['version'] === 2, 'RSCH-01: Successful rescheduling returns outcome=rescheduled and incremented version');

// RSCH-02: Optional null/empty reason succeeds
$res2 = $svc->rescheduleAppointment('APT015', $newSlotId, 1, '   ');
m20Assert($res2['outcome'] === 'rescheduled', 'RSCH-02: Optional blank/null reason succeeds');

// RSCH-03: Invalid reason > 500 chars rejected locally with 0 RPC calls
@unlink($logFile);
$res3 = $svc->rescheduleAppointment('APT015', $newSlotId, 1, str_repeat('a', 501));
$log3 = (string) @file_get_contents($logFile);
m20Assert($res3['outcome'] === 'invalid_reason' && !str_contains($log3, 'reschedule_patient_appointment'), 'RSCH-03: Reason > 500 chars rejected locally without RPC call');

// RSCH-04: Cross-account / unowned appointment returns unavailable
$writeState([
    'profile' => $profileRow,
    'appointments' => [],
]);
$svc4 = new PatientService($account, $client);
$res4 = $svc4->rescheduleAppointment('APT015', $newSlotId, 1, null);
m20Assert($res4['outcome'] === 'unavailable', 'RSCH-04: Missing or foreign appointment returns unavailable');

// RSCH-05: 42501 unauthorized RPC rejection fails closed
$writeState([
    'profile' => $profileRow,
    'appointments' => [$baseAppt],
    'appointment_labels' => [$baseLabel],
    'overrides' => [
        '/rest/v1/rpc/reschedule_patient_appointment' => ['status' => 403, 'body' => ['code' => '42501', 'message' => 'Access denied']],
    ],
]);
$svc5 = new PatientService($account, $client);
$res5 = $svc5->rescheduleAppointment('APT015', $newSlotId, 1, null);
m20Assert($res5['outcome'] === 'unavailable', 'RSCH-05: 42501 authorization error fails closed');

// RSCH-06: Completed/cancelled/in_progress/no_show rejected locally
$badStatuses = ['completed', 'cancelled', 'in_progress', 'no_show'];
$statusAllBlocked = true;
foreach ($badStatuses as $st) {
    $badAppt = $baseAppt;
    $badAppt['status'] = $st;
    $writeState(['profile' => $profileRow, 'appointments' => [$badAppt], 'appointment_labels' => [$baseLabel]]);
    $rSt = (new PatientService($account, $client))->rescheduleAppointment('APT015', $newSlotId, 1, null);
    if ($rSt['outcome'] !== 'unavailable') $statusAllBlocked = false;
}
m20Assert($statusAllBlocked, 'RSCH-06: Completed, cancelled, in_progress, and no_show appointments rejected');

// RSCH-07: Past appointment rejected locally
$pastAppt = $baseAppt;
$pastAppt['appointment_start'] = '2020-01-01T09:00:00Z';
$pastAppt['appointment_end'] = '2020-01-01T09:30:00Z';
$writeState(['profile' => $profileRow, 'appointments' => [$pastAppt], 'appointment_labels' => [$baseLabel]]);
$res7 = (new PatientService($account, $client))->rescheduleAppointment('APT015', $newSlotId, 1, null);
m20Assert($res7['outcome'] === 'unavailable', 'RSCH-07: Past appointment rejected');

// RSCH-08: Same-slot request rejected locally
$writeState(['profile' => $profileRow, 'appointments' => [$baseAppt], 'appointment_labels' => [$baseLabel]]);
$res8 = (new PatientService($account, $client))->rescheduleAppointment('APT015', $origSlotId, 1, null);
m20Assert($res8['outcome'] === 'invalid_slot', 'RSCH-08: Same-slot rescheduling rejected');

// RSCH-09: Active pending Doctor reschedule blocks Patient rescheduling
$pendingLabel = $baseLabel;
$pendingLabel['reschedule_id'] = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
$pendingLabel['proposed_start'] = (new DateTimeImmutable('+4 days'))->format('Y-m-d\TH:i:sP');
$pendingLabel['expires_at'] = (new DateTimeImmutable('+1 day'))->format('Y-m-d\TH:i:sP');
$pendingLabel['reschedule_reason'] = 'Doctor clinic shift';
$writeState(['profile' => $profileRow, 'appointments' => [$baseAppt], 'appointment_labels' => [$pendingLabel]]);
$res9 = (new PatientService($account, $client))->rescheduleAppointment('APT015', $newSlotId, 1, null);
m20Assert($res9['outcome'] === 'active_reschedule', 'RSCH-09: Active Doctor rescheduling proposal blocks Patient rescheduling');

// RSCH-10: Expired/resolved Doctor reschedule (reschedule_id=null) allows rescheduling
$writeState(['profile' => $profileRow, 'appointments' => [$baseAppt], 'appointment_labels' => [$baseLabel]]);
$details10 = (new PatientService($account, $client))->getRescheduleContext('APT015');
m20Assert($details10 !== null && PatientService::canRescheduleAppointment($details10), 'RSCH-10: Appointment without active Doctor proposal is eligible');

// RSCH-11: Stale version rejected
$res11 = (new PatientService($account, $client))->rescheduleAppointment('APT015', $newSlotId, 99, null);
m20Assert($res11['outcome'] === 'changed', 'RSCH-11: Stale expected_version returns changed');

// RSCH-12: Patient appointment overlap (23P01) + getRescheduleAvailableDates excludes overlap & current slot
$writeState([
    'profile' => $profileRow,
    'appointments' => [$baseAppt],
    'appointment_labels' => [$baseLabel],
    'overrides' => [
        '/rest/v1/rpc/reschedule_patient_appointment' => ['status' => 409, 'body' => ['code' => '23P01', 'message' => 'Overlapping active appointment']],
    ],
]);
$res12 = (new PatientService($account, $client))->rescheduleAppointment('APT015', $newSlotId, 1, null);
m20Assert($res12['outcome'] === 'overlap', 'RSCH-12: 23P01 overlap returns outcome=overlap');

// RSCH-13: Concurrent booking conflict (40001) returns changed without retry
$writeState([
    'profile' => $profileRow,
    'appointments' => [$baseAppt],
    'appointment_labels' => [$baseLabel],
    'overrides' => [
        '/rest/v1/rpc/reschedule_patient_appointment' => ['status' => 409, 'body' => ['code' => '40001', 'message' => 'Slot unavailable']],
    ],
]);
$res13 = (new PatientService($account, $client))->rescheduleAppointment('APT015', $newSlotId, 1, null);
$log13 = (string) @file_get_contents($logFile);
m20Assert($res13['outcome'] === 'changed' && substr_count($log13, 'reschedule_patient_appointment') === 1, 'RSCH-13: 40001 conflict returns changed with single RPC attempt');

// RSCH-14: Missing RPC (PGRST202 & 42883) fails closed with 0 cancel/book fallback calls
$missingOk = true;
foreach (['PGRST202', '42883'] as $errCode) {
    $writeState([
        'profile' => $profileRow,
        'appointments' => [$baseAppt],
        'appointment_labels' => [$baseLabel],
        'overrides' => [
            '/rest/v1/rpc/reschedule_patient_appointment' => ['status' => 404, 'body' => ['code' => $errCode, 'message' => 'missing']],
        ],
    ]);
    $rMiss = (new PatientService($account, $client))->rescheduleAppointment('APT015', $newSlotId, 1, null);
    $lMiss = (string) @file_get_contents($logFile);
    if ($rMiss['outcome'] !== 'feature_unavailable' || str_contains($lMiss, 'cancel_patient_appointment') || str_contains($lMiss, 'book_doctor_appointment')) {
        $missingOk = false;
    }
}
m20Assert($missingOk, 'RSCH-14: PGRST202 and 42883 fail closed without cancel/book fallback');

// RSCH-15: Uncertain 500 error returns unconfirmed with 1 attempt
$writeState([
    'profile' => $profileRow,
    'appointments' => [$baseAppt],
    'appointment_labels' => [$baseLabel],
    'overrides' => [
        '/rest/v1/rpc/reschedule_patient_appointment' => ['status' => 500, 'body' => ['code' => '50000', 'message' => 'Internal error']],
    ],
]);
$res15 = (new PatientService($account, $client))->rescheduleAppointment('APT015', $newSlotId, 1, null);
$log15 = (string) @file_get_contents($logFile);
m20Assert($res15['outcome'] === 'unconfirmed' && substr_count($log15, 'reschedule_patient_appointment') === 1, 'RSCH-15: 500 error returns unconfirmed without retry');

// RSCH-16: getRescheduleAvailableDates excludes current slot and overlapping active appointment
$slotDay = (new DateTimeImmutable('+5 days', new DateTimeZone('Asia/Colombo')))->format('Y-m-d');
$slot1Start = $slotDay . 'T04:00:00+00:00';
$slot1End = $slotDay . 'T04:30:00+00:00';
$slot2Start = $slotDay . 'T05:00:00+00:00';
$slot2End = $slotDay . 'T05:30:00+00:00';
$otherAppt = $baseAppt;
$otherAppt['id'] = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';
$otherAppt['appointment_code'] = 'APT016';
$otherAppt['appointment_start'] = $slot2Start;
$otherAppt['appointment_end'] = $slot2End;
$writeState([
    'profile' => $profileRow,
    'booking_slots' => [
        ['slot_id' => $origSlotId, 'doctor_code' => 'DOC007', 'clinic_name' => 'Colombo Central Clinic', 'service_name' => 'Cardiology', 'start_at' => $slot1Start, 'end_at' => $slot1End],
        ['slot_id' => $overlapSlotId, 'doctor_code' => 'DOC007', 'clinic_name' => 'Colombo Central Clinic', 'service_name' => 'Cardiology', 'start_at' => $slot2Start, 'end_at' => $slot2End],
        ['slot_id' => $newSlotId, 'doctor_code' => 'DOC007', 'clinic_name' => 'Colombo Central Clinic', 'service_name' => 'Cardiology', 'start_at' => $slot1Start, 'end_at' => $slot1End],
    ],
    'bundle_page_1' => [
        'profile' => $profileRow,
        'unread_count' => 0,
        'appointments' => [$baseAppt + ['doctor_name' => 'Dr. Nimal', 'clinic_name' => 'Colombo', 'service_name' => 'Cardiology', 'doctor_code' => 'DOC007'], $otherAppt + ['doctor_name' => 'Dr. Nimal', 'clinic_name' => 'Colombo', 'service_name' => 'Cardiology', 'doctor_code' => 'DOC007']],
        'has_more_appointments' => false,
    ],
]);
$availDates = (new PatientService($account, $client))->getRescheduleAvailableDates($baseAppt + ['doctor_code' => 'DOC007']);
$keptIds = array_column($availDates[$slotDay] ?? [], 'slot_id');
m20Assert($keptIds === [$newSlotId], 'RSCH-16: Available reschedule slots exclude current slot and overlapping active appointment');

// RSCH-17: Controller security checks (CSRF, single-use token, PRG 303, details integration)
$reschedSrc = (string) file_get_contents(__DIR__ . '/../public/patient/reschedule-appointment.php');
$detailsSrc = (string) file_get_contents(__DIR__ . '/../public/patient/appointment-details.php');
m20Assert(
    str_contains($reschedSrc, 'AuthService::verifyCsrf()')
    && str_contains($reschedSrc, 'patient_direct_reschedule_forms')
    && str_contains($reschedSrc, 'hash_equals(')
    && str_contains($reschedSrc, '303')
    && str_contains($detailsSrc, 'canRescheduleAppointment(')
    && str_contains($detailsSrc, 'reschedule-appointment.php?reference='),
    'RSCH-17: Reschedule controller uses CSRF, single-use token, PRG 303, and integrates cleanly with appointment-details.php'
);

// FLT-01: Bundle pagination > 100 appointments (105 appointments across 2 pages)
$page1Appts = [];
for ($i = 1; $i <= 100; $i++) {
    $page1Appts[] = [
        'id' => sprintf('00000000-0000-4000-8000-%012d', $i),
        'appointment_code' => sprintf('APT%03d', $i),
        'patient_id' => $patientId,
        'doctor_id' => $doctorId,
        'clinic_id' => $clinicId,
        'clinic_service_id' => $clinicServiceId,
        'slot_id' => $origSlotId,
        'appointment_start' => '2026-12-10T09:00:00Z',
        'appointment_end' => '2026-12-10T09:30:00Z',
        'created_at' => sprintf('2026-12-01T00:%02d:%02dZ', intdiv($i, 60), $i % 60),
        'status' => 'confirmed',
        'version' => 1,
        'doctor_name' => 'Dr. Nimal',
        'clinic_name' => 'Colombo Central Clinic',
        'service_name' => 'Cardiology',
        'doctor_code' => 'DOC007',
    ];
}
$page2Appts = [];
for ($i = 101; $i <= 105; $i++) {
    $page2Appts[] = [
        'id' => sprintf('00000000-0000-4000-8000-%012d', $i),
        'appointment_code' => sprintf('APT%03d', $i),
        'patient_id' => $patientId,
        'doctor_id' => $doctorId,
        'clinic_id' => $clinicId,
        'clinic_service_id' => $clinicServiceId,
        'slot_id' => $origSlotId,
        'appointment_start' => '2026-12-11T09:00:00Z',
        'appointment_end' => '2026-12-11T09:30:00Z',
        'created_at' => match ($i) {
            103 => '2026-12-02T05:30:00.000001+05:30',
            104 => '2026-12-02T00:00:00.000001Z',
            105 => '2026-12-02T00:00:00.000002Z',
            default => sprintf('2026-12-01T00:01:%02dZ', $i % 60),
        },
        'status' => 'pending',
        'version' => 1,
        'doctor_name' => 'Dr. Nimal',
        'clinic_name' => 'Colombo Central Clinic',
        'service_name' => 'Cardiology',
        'doctor_code' => 'DOC007',
    ];
}
$page2Appts[4]['appointment_start'] = '2026-12-10T08:00:00Z';
$page2Appts[4]['appointment_end'] = '2026-12-10T08:30:00Z';
$page2Appts[4]['clinic_name'] = 'Sorting Clinic';
$page2Appts[4]['service_name'] = 'Sorting Service';
$page2Appts[3]['clinic_name'] = 'Sorting Clinic';
$page2Appts[3]['service_name'] = 'Sorting Service';
$writeState([
    'bundle_page_1' => ['profile' => $profileRow, 'unread_count' => 0, 'appointments' => $page1Appts, 'has_more_appointments' => true],
    'bundle_page_2' => ['profile' => $profileRow, 'unread_count' => 0, 'appointments' => $page2Appts, 'has_more_appointments' => false],
]);
$fullBundle = (new PatientService($account, $client))->loadAppointmentsBundle(100);
m20Assert(count($fullBundle['appointments']) === 105, 'FLT-01: Bundle pagination loads all 105 appointments across multiple pages');

// FLT-02..FLT-06: Verify appointments.php filter, date normalization, sorting, pagination, escaping, and JS parity
$apptsSrc = (string) file_get_contents(__DIR__ . '/../public/patient/appointments.php');
m20Assert(
    str_contains($apptsSrc, "'timeframe'")
    && str_contains($apptsSrc, "'date_from'")
    && str_contains($apptsSrc, "'date_to'")
    && str_contains($apptsSrc, "'doctor'")
    && str_contains($apptsSrc, "'clinic'")
    && str_contains($apptsSrc, "'service'")
    && str_contains($apptsSrc, "'sort'")
    && str_contains($apptsSrc, '$perPage = 10;')
    && str_contains($apptsSrc, 'const perPage = 10;')
    && str_contains($apptsSrc, 'if ($dateFrom !== \'\' && $dateTo !== \'\' && $dateFrom > $dateTo)')
    && str_contains($apptsSrc, 'if (dateFrom && dateTo && dateFrom > dateTo)')
    && str_contains($apptsSrc, 'strcmp((string) $a[\'reference\'], (string) $b[\'reference\'])')
    && str_contains($apptsSrc, 'compareText(a.dataset.ref, b.dataset.ref)')
    && str_contains($apptsSrc, 'max(1, min($totalPages, (int) $rawPage))')
    && str_contains($apptsSrc, 'dashboardEscape('),
    'FLT-02: Enhanced filters, date swap normalization, deterministic tie-breaking, 10/page pagination, and escaping present in PHP and JS'
);

// RSCH-18: Non-empty trimmed reason, exact 500-char reason, multibyte UTF-8 reason, and null-byte rejection
$writeState([
    'profile' => $profileRow,
    'appointments' => [$baseAppt],
    'appointment_labels' => [$baseLabel],
    'doctor_codes' => [['appointment_id' => $apptId, 'doctor_code' => 'DOC007']],
    'reschedule_result' => 2,
]);
$svcReason = new PatientService($account, $client);
$rTrim = $svcReason->rescheduleAppointment('APT015', $newSlotId, 1, '   Prefer morning   ');
$bodyTrim = json_decode((string) @file_get_contents($rpcBodyFile), true);
m20Assert($rTrim['outcome'] === 'rescheduled' && ($bodyTrim['reason'] ?? null) === 'Prefer morning', 'RSCH-18: Trimmed non-empty reason sent in RPC payload');

$exact500 = str_repeat('x', 500);
$r500 = $svcReason->rescheduleAppointment('APT015', $newSlotId, 1, $exact500);
$body500 = json_decode((string) @file_get_contents($rpcBodyFile), true);
$mbReason = 'Consultation shifted — 日本語テスト';
$rMb = $svcReason->rescheduleAppointment('APT015', $newSlotId, 1, $mbReason);
$bodyMb = json_decode((string) @file_get_contents($rpcBodyFile), true);
m20Assert(
    $r500['outcome'] === 'rescheduled' && ($body500['reason'] ?? '') === $exact500
    && $rMb['outcome'] === 'rescheduled' && ($bodyMb['reason'] ?? '') === $mbReason,
    'RSCH-19: Exact 500-char and multibyte UTF-8 reasons succeed'
);

@unlink($logFile);
$rNull = $svcReason->rescheduleAppointment('APT015', $newSlotId, 1, "bad\0reason");
$logNull = (string) @file_get_contents($logFile);
m20Assert($rNull['outcome'] === 'invalid_reason' && !str_contains($logNull, 'reschedule_patient_appointment'), 'RSCH-20: Null-byte reason rejected at PHP boundary with 0 RPC calls');

// HTTP end-to-end controller tests (reschedule-appointment.php & appointments.php)
$appRouter = $tmpDir . '/app_router.php';
$appSessDir = $tmpDir . '/sessions';
@mkdir($appSessDir, 0777, true);
$publicDir = realpath(__DIR__ . '/../public');
$appDir = realpath(__DIR__ . '/../app');
$appRouterSrc = <<<'APPPHP'
<?php
require_once '__APP__/services/auth-service.php';
$uri = $_SERVER['REQUEST_URI'] ?? '/';
$path = parse_url($uri, PHP_URL_PATH) ?: '/';
if (str_starts_with($path, '/assets/')) {
    return false;
}
if ($path === '/__test_login') {
    AuthService::start();
    $uid = $_GET['uid'] ?? '22222222-2222-4222-8222-222222222222';
    $_SESSION['auth'] = [
        'id' => $uid,
        'access' => 'eyJhbGciOiJIUzI1NiJ9.eyJyb2xlIjoiYXV0aGVudGljYXRlZCJ9.mock',
        'refresh' => 'mock-refresh',
        'expires' => time() + 3600,
        'last' => time(),
    ];
    echo 'OK';
    exit;
}
if ($path === '/__test_expire_token') {
    AuthService::start();
    if (isset($_SESSION['patient_direct_reschedule_forms']['APT015'])) {
        $_SESSION['patient_direct_reschedule_forms']['APT015']['expires_at'] = time() - 10;
    }
    echo 'OK';
    exit;
}
$target = '__PUBLIC__' . $path;
if (is_file($target)) {
    require $target;
    exit;
}
http_response_code(404);
APPPHP;
$appRouterSrc = str_replace(
    ['__PUBLIC__', '__APP__'],
    [str_replace('\\', '/', (string) $publicDir), str_replace('\\', '/', (string) $appDir)],
    $appRouterSrc
);
file_put_contents($appRouter, $appRouterSrc);
$appPort = $port + 1;
$appCmd = sprintf(
    '%s -d session.save_path=%s -S 127.0.0.1:%d -t %s %s',
    escapeshellarg(PHP_BINARY),
    escapeshellarg($appSessDir),
    $appPort,
    escapeshellarg($publicDir),
    escapeshellarg($appRouter)
);
$appProc = proc_open($appCmd, [0 => ['pipe', 'r'], 1 => ['file', $devNull, 'w'], 2 => ['file', $devNull, 'w']], $appPipes, null, null, ['bypass_shell' => true]);
usleep(400000);

$httpReq = static function (string $method, string $urlPath, string $cookie = '', array $post = []) use ($appPort): array {
    $headers = [];
    if ($cookie !== '') $headers[] = "Cookie: {$cookie}";
    $opts = ['http' => ['method' => $method, 'ignore_errors' => true, 'follow_location' => 0]];
    if ($method === 'POST') {
        $headers[] = 'Content-Type: application/x-www-form-urlencoded';
        $opts['http']['content'] = http_build_query($post);
    }
    if ($headers !== []) $opts['http']['header'] = implode("\r\n", $headers);
    $ctx = stream_context_create($opts);
    $body = (string) @file_get_contents("http://127.0.0.1:{$appPort}{$urlPath}", false, $ctx);
    $respHeaders = $http_response_header ?? [];
    $status = 0;
    $location = '';
    $setCookies = [];
    foreach ($respHeaders as $h) {
        if (preg_match('/^HTTP\/\S+\s+(\d+)/', $h, $m)) $status = (int) $m[1];
        if (stripos($h, 'Location:') === 0) $location = trim(substr($h, 9));
        if (stripos($h, 'Set-Cookie:') === 0) {
            $kv = explode(';', trim(substr($h, 11)))[0];
            $setCookies[] = $kv;
        }
    }
    return ['status' => $status, 'location' => $location, 'cookies' => $setCookies, 'body' => $body];
};

$acceptanceState = [
    'profile' => $profileRow,
    'appointments' => [$baseAppt],
    'bundle_page_1' => [
        'profile' => $profileRow,
        'unread_count' => 0,
        'appointments' => [$baseAppt],
        'has_more_appointments' => false,
    ],
    'appointment_labels' => [$baseLabel],
    'doctor_codes' => [['appointment_id' => $apptId, 'doctor_code' => 'DOC007']],
    'booking_slots' => [
        ['slot_id' => $newSlotId, 'doctor_code' => 'DOC007', 'clinic_name' => 'Colombo Central Clinic', 'service_name' => 'Cardiology', 'start_at' => $slot1Start, 'end_at' => $slot1End],
    ],
    'reschedule_result' => 2,
];

$loginRes = $httpReq('GET', '/__test_login');
$cookie = implode('; ', $loginRes['cookies']);
$writeState(array_replace($acceptanceState, ['bundle_page_1' => []]));
$failedRescheduleRead = $httpReq('GET', '/patient/reschedule-appointment.php?reference=APT015', $cookie);
m20Assert($failedRescheduleRead['status'] === 503 && !str_contains($failedRescheduleRead['body'], 'name="reschedule_submit_token"'),
    'RSCH: unavailable conflict data prevents rescheduling options from being offered');
$writeState($acceptanceState);
$getResched = $httpReq('GET', '/patient/reschedule-appointment.php?reference=APT015', $cookie);
preg_match('/name="csrf"\s+value="([^"]+)"/', $getResched['body'], $mCsrf);
preg_match('/name="reschedule_submit_token"\s+value="([^"]+)"/', $getResched['body'], $mTok);
$csrf = $mCsrf[1] ?? '';
$tok = $mTok[1] ?? '';
m20Assert($getResched['status'] === 200 && $csrf !== '' && $tok !== '', 'RSCH-21: reschedule-appointment.php GET renders CSRF and single-use token');

// Invalid CSRF -> 403
$badCsrf = $httpReq('POST', '/patient/reschedule-appointment.php?reference=APT015', $cookie, [
    'csrf' => 'invalid-csrf',
    'reschedule_submit_token' => $tok,
    'appointment_date' => $slotDay,
    'slot_id' => $newSlotId,
]);
m20Assert($badCsrf['status'] === 403, 'RSCH-22: Invalid CSRF rejected with HTTP 403');

// Valid POST -> 303 redirect to appointment-details.php
$goodPost = $httpReq('POST', '/patient/reschedule-appointment.php?reference=APT015', $cookie, [
    'csrf' => $csrf,
    'reschedule_submit_token' => $tok,
    'appointment_date' => $slotDay,
    'slot_id' => $newSlotId,
    'reason' => 'Confirmed shift',
]);
m20Assert($goodPost['status'] === 303 && str_contains($goodPost['location'], '/patient/appointment-details.php?reference=APT015'), 'RSCH-23: Valid POST redirects 303 to appointment-details.php');

// Replayed token -> 303 back to reschedule-appointment.php (never calls RPC again)
@unlink($logFile);
$replayPost = $httpReq('POST', '/patient/reschedule-appointment.php?reference=APT015', $cookie, [
    'csrf' => $csrf,
    'reschedule_submit_token' => $tok,
    'appointment_date' => $slotDay,
    'slot_id' => $newSlotId,
]);
$replayLog = (string) @file_get_contents($logFile);
m20Assert($replayPost['status'] === 303 && str_contains($replayPost['location'], '/patient/reschedule-appointment.php?reference=APT015') && !str_contains($replayLog, 'reschedule_patient_appointment'), 'RSCH-24: Replayed single-use token rejected without calling RPC');

// Expired token -> 303 back to reschedule-appointment.php without calling RPC
$getResched2 = $httpReq('GET', '/patient/reschedule-appointment.php?reference=APT015', $cookie);
preg_match('/name="csrf"\s+value="([^"]+)"/', $getResched2['body'], $mCsrf2);
preg_match('/name="reschedule_submit_token"\s+value="([^"]+)"/', $getResched2['body'], $mTok2);
$httpReq('GET', '/__test_expire_token', $cookie);
@unlink($logFile);
$expPost = $httpReq('POST', '/patient/reschedule-appointment.php?reference=APT015', $cookie, [
    'csrf' => $mCsrf2[1] ?? '',
    'reschedule_submit_token' => $mTok2[1] ?? '',
    'appointment_date' => $slotDay,
    'slot_id' => $newSlotId,
]);
$expLog = (string) @file_get_contents($logFile);
m20Assert($expPost['status'] === 303 && str_contains($expPost['location'], '/patient/reschedule-appointment.php?reference=APT015') && !str_contains($expLog, 'reschedule_patient_appointment'), 'RSCH-25: Expired single-use token rejected without calling RPC');

// FLT-03..FLT-05: Actual HTTP execution of appointments.php over 105 appointments
$writeState([
    'bundle_page_1' => ['profile' => $profileRow, 'unread_count' => 0, 'appointments' => $page1Appts, 'has_more_appointments' => true],
    'bundle_page_2' => ['profile' => $profileRow, 'unread_count' => 0, 'appointments' => $page2Appts, 'has_more_appointments' => false],
]);
$apptsPage1 = $httpReq('GET', '/patient/appointments.php?page=1', $cookie);
$apptsPage999 = $httpReq('GET', '/patient/appointments.php?page=999', $cookie);
$apptsFiltered = $httpReq('GET', '/patient/appointments.php?status=pending&date_from=2026-12-12&date_to=2026-12-10&sort=date_asc', $cookie);
m20Assert(
    $apptsPage1['status'] === 200
    && str_contains($apptsPage1['body'], 'Page 1 of 11')
    && $apptsPage999['status'] === 200
    && str_contains($apptsPage999['body'], 'Page 11 of 11')
    && $apptsFiltered['status'] === 200
    && str_contains($apptsFiltered['body'], '<span id="appointment-result-count">5</span>'),
    'FLT-03: appointments.php HTTP pagination (10/page over 105 rows), out-of-range clamping, and reversed-date filter work end-to-end'
);

$visibleRefs = static function (array $response): array {
    preg_match_all('/data-ref="(APT\d+)">/', $response['body'], $matches);
    return $matches[1];
};
$getSortedPage = static fn(string $query = ''): array => $httpReq('GET', '/patient/appointments.php' . $query, $cookie);
$newest = ['APT105', 'APT103', 'APT104', ...array_map(static fn(int $i): string => sprintf('APT%03d', $i), range(102, 96))];
$oldest = array_map(static fn(int $i): string => sprintf('APT%03d', $i), range(1, 10));
m20Assert(str_contains($apptsPage1['body'], '<option value="date_desc" selected>'), 'AS01: Newest First is selected by default');
m20Assert($visibleRefs($apptsPage1) === $newest, 'AS02–AS04/AS06/AS13–AS14: Default sorts by creation before pagination, including precision and ties across API pages');
m20Assert($visibleRefs($getSortedPage('?sort=date_asc')) === $oldest, 'AS05: Oldest First uses ascending creation time');
m20Assert($visibleRefs($getSortedPage('?status=pending&sort=date_asc')) === ['APT101', 'APT102', 'APT103', 'APT104', 'APT105'], 'AS10: Status filter preserves ascending creation order');
m20Assert($visibleRefs($getSortedPage('?clinic=Sorting+Clinic&service=Sorting+Service')) === ['APT105', 'APT104'], 'AS11: Clinic and service filters preserve descending creation order');
m20Assert($visibleRefs($apptsFiltered) === ['APT101', 'APT102', 'APT103', 'APT104', 'APT105'], 'AS12: Reversed scheduled date range preserves creation order');
m20Assert(
    str_contains($apptsPage1['body'], '<span id="appointment-result-count">105</span>')
    && count($visibleRefs($apptsPage999)) === 5
    && array_intersect($visibleRefs($apptsPage999), $visibleRefs($apptsPage1)) === [],
    'AS15/AS18: Counts and page boundaries remain accurate without duplicates'
);
m20Assert($visibleRefs($getSortedPage()) === $newest, 'AS16: Refresh preserves creation order');
$noMatch = $getSortedPage('?search=No+synthetic+match');
m20Assert($visibleRefs($noMatch) === [] && str_contains($noMatch['body'], '<span id="appointment-result-count">0</span>'), 'AS17: Empty filtered results remain empty');

$changedRow = $page2Appts[4];
foreach ([
    'AS07 confirmation' => ['status' => 'confirmed', 'confirmed_at' => '2026-12-03T00:00:00Z'],
    'AS08 rescheduling' => ['appointment_start' => '2026-12-30T12:00:00Z', 'appointment_end' => '2026-12-30T12:30:00Z'],
    'AS09 cancellation' => ['status' => 'cancelled', 'cancelled_at' => '2026-12-04T00:00:00Z'],
] as $case => $changes) {
    $changedRow = array_replace($changedRow, $changes, ['updated_at' => '2026-12-04T00:00:00Z']);
    $changedPage = array_replace($page2Appts, [4 => $changedRow]);
    $writeState([
        'bundle_page_1' => ['profile' => $profileRow, 'unread_count' => 0, 'appointments' => $page1Appts, 'has_more_appointments' => true],
        'bundle_page_2' => ['profile' => $profileRow, 'unread_count' => 0, 'appointments' => $changedPage, 'has_more_appointments' => false],
    ]);
    m20Assert($visibleRefs($getSortedPage()) === $newest, $case . ' preserves creation order');
}

$writeState([
    'profile' => $profileRow,
    'appointments' => array_merge($page1Appts, $page2Appts),
    'use_appointment_rest_pages' => true,
    'overrides' => [
        '/rest/v1/rpc/get_patient_appointments_bundle' => ['status' => 404, 'body' => ['code' => 'PGRST202']],
    ],
]);
$fallbackPage = $getSortedPage();
m20Assert(
    $fallbackPage['status'] === 200 && $visibleRefs($fallbackPage) === $newest
    && str_contains($fallbackPage['body'], '<span id="appointment-result-count">105</span>'),
    'AS13–AS15: Active REST fallback includes the newest row from its second API page'
);

$labels = [
    'doctor_name' => $baseLabel['doctor'],
    'clinic_name' => $baseLabel['clinic'],
    'service_name' => $baseLabel['service'],
    'doctor_code' => 'DOC007',
];
$recent = array_replace($baseAppt, $labels, [
    'id' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaa1',
    'appointment_code' => 'APT014',
    'appointment_start' => gmdate(DATE_ATOM, time() - 86400),
    'appointment_end' => gmdate(DATE_ATOM, time() - 84600),
    'status' => 'completed',
]);
$notification = [
    'id' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaa2',
    'type' => 'appointment_confirmed',
    'title' => 'Synthetic appointment confirmed',
    'message' => 'Your fixture appointment APT015 is confirmed.',
    'reference_type' => 'appointment',
    'reference_id' => $apptId,
    'is_read' => false,
    'created_at' => gmdate(DATE_ATOM),
];
$acceptanceState['appointments'] = [$baseAppt + $labels, $recent];
$acceptanceState['dashboard_bundle'] = [
    'profile' => $profileRow,
    'unread_count' => 1,
    'notifications' => [$notification],
    'services' => [[
        'clinic_service_id' => $clinicServiceId,
        'clinic_name' => $labels['clinic_name'],
        'service_name' => $labels['service_name'],
    ]],
];
$acceptanceState['booking_slots'][] = array_replace($acceptanceState['booking_slots'][0], [
    'slot_id' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaa3',
    'start_at' => (new DateTimeImmutable($slot2Start))->modify('+1 day')->format(DATE_ATOM),
    'end_at' => (new DateTimeImmutable($slot2End))->modify('+1 day')->format(DATE_ATOM),
]);
$page1Appts = array_map(static fn(array $appointment): array => array_replace($appointment, $labels), $page1Appts);
$page1Appts[14] = $baseAppt + $labels;
$stressPageOne = [
    'profile' => $profileRow, 'unread_count' => 1,
    'appointments' => $page1Appts, 'has_more_appointments' => true,
];
$stressPageTwo = [
    'profile' => $profileRow, 'unread_count' => 1,
    'appointments' => array_map(static fn(array $appointment): array => array_replace($appointment, [
        'doctor_name' => 'Zed Fixture', 'clinic_name' => 'Zed Clinic', 'service_name' => 'Zed Service',
    ]), $page2Appts),
    'has_more_appointments' => false,
];
$acceptanceState['stress_pages'] = [$stressPageOne, $stressPageTwo];
$writeState($acceptanceState);
$dashboard = $httpReq('GET', '/patient/index.php', $cookie);
$dashboardLog = (string) file_get_contents($logFile);
m20Assert(
    $dashboard['status'] === 200
    && str_contains($dashboard['body'], '<strong>Patient Dashboard</strong>')
    && str_contains($dashboard['body'], 'Test Patient')
    && str_contains($dashboard['body'], 'APT014')
    && str_contains($dashboard['body'], 'APT015')
    && str_contains($dashboard['body'], 'Synthetic appointment confirmed')
    && str_contains($dashboard['body'], 'Cardiology Follow-up')
    && !str_contains($dashboard['body'], 'Patient Profile Notice')
    && substr_count($dashboardLog, 'POST /rest/v1/rpc/get_patient_dashboard_bundle') === 1,
    'DASH-01: Authenticated Dashboard renders complete synthetic bundle data'
);

$manualList = $httpReq('GET', '/patient/appointments.php', $cookie);
m20Assert(
    $manualList['status'] === 200
    && str_contains($manualList['body'], '<span id="appointment-result-count">2</span>')
    && str_contains($manualList['body'], 'data-ref="APT014"')
    && str_contains($manualList['body'], 'data-ref="APT015"'),
    'DASH-02: The Dashboard and acceptance list use the same two appointment records'
);

$freshForm = $httpReq('GET', '/patient/reschedule-appointment.php?reference=APT015', $cookie);
preg_match('/name="csrf"\s+value="([^"]+)"/', $freshForm['body'], $freshCsrf);
preg_match('/name="reschedule_submit_token"\s+value="([^"]+)"/', $freshForm['body'], $freshToken);
$persistedPost = $httpReq('POST', '/patient/reschedule-appointment.php?reference=APT015', $cookie, [
    'csrf' => $freshCsrf[1] ?? '',
    'reschedule_submit_token' => $freshToken[1] ?? '',
    'appointment_date' => $slotDay,
    'slot_id' => $newSlotId,
]);
$saved = json_decode((string) file_get_contents($stateFile), true)['appointments'][0];
$persistedDetails = $httpReq('GET', '/patient/appointment-details.php?reference=APT015', $cookie);
$refreshedDetails = $httpReq('GET', '/patient/appointment-details.php?reference=APT015', $cookie);
$time = (new DateTimeImmutable($slot1Start))->setTimezone(new DateTimeZone('Asia/Colombo'));
m20Assert(
    $persistedPost['status'] === 303
    && str_contains($persistedPost['location'], '/patient/appointment-details.php?reference=APT015')
    && $saved['slot_id'] === $newSlotId
    && $saved['appointment_start'] === $slot1Start && $saved['appointment_end'] === $slot1End
    && $saved['version'] === 2
    && str_contains($persistedDetails['body'], 'Appointment Rescheduled')
    && !str_contains($refreshedDetails['body'], 'Appointment Rescheduled')
    && str_contains($refreshedDetails['body'], $time->format('d M Y'))
    && str_contains($refreshedDetails['body'], $time->format('g:i A')),
    'RSCH-26: Mocked reschedule persists the selected slot and details refresh keeps the new time'
);
$writeState($acceptanceState);

if ($readyFile !== null && $failed === 0) {
    if (getenv('M21_REMINDER_FIXTURE') === '1') {
        $acceptanceState['dashboard_bundle']['notifications'] = [array_replace($notification, [
            'type' => 'appointment_reminder',
            'title' => 'Appointment reminder',
            'message' => 'Your appointment APT015 is coming up. Open Appointment Details for the current date and time.',
        ])];
        $writeState($acceptanceState);
    }
    file_put_contents($readyFile, json_encode(['port' => $appPort, 'state' => $stateFile]));
    $deadline = time() + 7200;
    while (time() < $deadline && !is_file($readyFile . '.stop')) {
        usleep(500000);
    }
}

if (is_resource($appProc)) {
    $st = proc_get_status($appProc);
    if (DIRECTORY_SEPARATOR === '\\' && !empty($st['pid'])) {
        @exec('taskkill /F /T /PID ' . (int) $st['pid'] . ' 2>NUL');
    }
    @proc_terminate($appProc);
    @proc_close($appProc);
}
@unlink($appRouter);
foreach (glob($appSessDir . '/*') ?: [] as $sf) @unlink($sf);
@rmdir($appSessDir);

echo "\n=== Patient Reschedule & Filters Summary: {$passed} passed, {$failed} failed ===\n";
exit($failed === 0 ? 0 : 1);
