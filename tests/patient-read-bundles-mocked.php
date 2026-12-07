<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/services/patient-service.php';

$passed = 0;
$failed = 0;

function bundleAssert(bool $condition, string $label): void
{
    global $passed, $failed;
    if ($condition) {
        echo "PASS: {$label}\n";
        $passed++;
    } else {
        echo "FAIL: {$label}\n";
        $failed++;
    }
}

$tmpDir = sys_get_temp_dir() . '/pat_bundles_test_' . getmypid();
@mkdir($tmpDir, 0777, true);
$stateFile = $tmpDir . '/state.json';
$callsFile = $tmpDir . '/calls.json';
$router = $tmpDir . '/router.php';

file_put_contents($router, <<<PHP
<?php
\$state = json_decode((string) file_get_contents('{$stateFile}'), true) ?: [];
\$calls = json_decode((string) @file_get_contents('{$callsFile}'), true) ?: [];
\$uri = \$_SERVER['REQUEST_URI'] ?? '/';
\$path = parse_url(\$uri, PHP_URL_PATH) ?: '/';
\$calls[] = \$path;
file_put_contents('{$callsFile}', json_encode(\$calls));
header('Content-Type: application/json');

if (isset(\$state['overrides'][\$path])) {
    \$ov = \$state['overrides'][\$path];
    \$body = json_decode((string) file_get_contents('php://input'), true);
    if (isset(\$body['after_appointment_code'], \$ov['continuation'])) {
        \$ov = \$ov['continuation'];
    }
    http_response_code(\$ov['status'] ?? 200);
    echo json_encode(\$ov['body']);
    exit;
}

if (\$path === '/rest/v1/patient_profiles') {
    echo json_encode([[\$state['profile']][0]]);
    exit;
}
if (\$path === '/rest/v1/notifications') {
    header('Content-Range: 0-0/2');
    echo json_encode(\$state['notifications'] ?? []);
    exit;
}
if (\$path === '/rest/v1/rpc/list_eligible_clinic_services') {
    echo json_encode([]);
    exit;
}
if (\$path === '/rest/v1/rpc/list_scheduling_patient_appointments') {
    echo json_encode([]);
    exit;
}
if (\$path === '/rest/v1/appointments') {
    header('Content-Range: */0');
    echo json_encode([]);
    exit;
}
if (\$path === '/rest/v1/rpc/list_patient_consultations') {
    header('Content-Range: */0');
    echo json_encode([]);
    exit;
}
echo json_encode([]);
PHP
);

$port = 8047;
$proc = proc_open(
    [PHP_BINARY, '-S', "127.0.0.1:{$port}", $router],
    [0 => ['pipe', 'r'], 1 => ['file', $tmpDir . '/server.log', 'a'], 2 => ['file', $tmpDir . '/server.log', 'a']],
    $pipes
);
usleep(400000);

$accId = '11111111-1111-4111-8111-111111111111';
$patId = '22222222-2222-4222-8222-222222222222';
$otherPatId = '33333333-3333-4333-8333-333333333333';
$consultId = '44444444-4444-4444-8444-444444444444';
$apptId = '55555555-5555-4555-8555-555555555555';
$tok = 'eyJhbGciOiJIUzI1NiJ9.' . rtrim(strtr(base64_encode(json_encode(['role' => 'authenticated'])), '+/', '-_'), '=') . '.sig';

putenv("SUPABASE_URL=http://127.0.0.1:{$port}");
putenv('SUPABASE_PUBLISHABLE_KEY=sb_publishable_bundle_test');

if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}
$_SESSION['auth'] = ['id' => $accId, 'access' => $tok, 'refresh' => 'r', 'expires' => time() + 600, 'last' => time(), 'restricted' => false];

$profile = ['id' => $patId, 'account_id' => $accId, 'patient_code' => 'PAT001', 'full_name' => 'Bundle Patient', 'contact_number' => '+94770000000'];

$setState = static function (array $overrides, array $extra = []) use ($stateFile, $callsFile, $profile): void {
    file_put_contents($callsFile, '[]');
    file_put_contents($stateFile, json_encode(array_merge(['profile' => $profile, 'overrides' => $overrides], $extra)));
};
$getCalls = static fn (): array => json_decode((string) file_get_contents($callsFile), true) ?: [];

try {
    $account = ['id' => $accId, 'role' => 'patient', 'status' => 'active', 'must_change_password' => false];

    // 1. Valid bundle responses (1 RPC call each, exact contracts)
    $setState([
        '/rest/v1/rpc/get_patient_dashboard_bundle' => ['status' => 200, 'body' => [
            'profile' => $profile, 'unread_count' => 2,
            'notifications' => [['id' => $apptId, 'type' => 'appointment_confirmed', 'title' => 'Confirmed', 'message' => 'Ok', 'reference_type' => 'appointment', 'reference_id' => $apptId, 'is_read' => false, 'created_at' => '2026-12-03T08:00:00Z']],
            'services' => [['id' => 's1', 'name' => 'General']],
            'appointments' => [['id' => $apptId, 'appointment_code' => 'APT001', 'patient_id' => $patId, 'appointment_start' => '2026-12-10T09:00:00Z', 'appointment_end' => '2026-12-10T09:30:00Z', 'status' => 'confirmed']],
        ]],
    ]);
    $svc = new PatientService($account, SupabaseClient::fromEnvironment());
    $dash = $svc->loadDashboardBundle(5);
    bundleAssert(
        $dash['unread_count'] === 2 && count($dash['notifications']) === 1 && count($dash['appointments']) === 1 && count($getCalls()) === 1,
        'BUNDLE-01: loadDashboardBundle() loads all dashboard sections in 1 RPC call'
    );

    $setState([
        '/rest/v1/rpc/get_patient_appointments_bundle' => ['status' => 200, 'body' => [
            'profile' => $profile, 'unread_count' => 1,
            'appointments' => [['id' => $apptId, 'appointment_code' => 'APT001', 'patient_id' => $patId, 'doctor_code' => 'DOC007', 'appointment_start' => '2026-12-10T09:00:00Z', 'appointment_end' => '2026-12-10T09:30:00Z', 'status' => 'confirmed']],
        ]],
    ]);
    $appts = (new PatientService($account, SupabaseClient::fromEnvironment()))->loadAppointmentsBundle(100);
    bundleAssert(
        ($appts['doctor_codes'][$apptId] ?? '') === 'DOC007' && $appts['unread_count'] === 1 && count($getCalls()) === 1,
        'BUNDLE-02: loadAppointmentsBundle() includes doctor_codes in 1 RPC call'
    );

    $setState([
        '/rest/v1/rpc/get_patient_appointment_detail_bundle' => ['status' => 200, 'body' => [
            'profile' => $profile, 'unread_count' => 0,
            'appointment' => ['id' => $apptId, 'appointment_code' => 'APT001', 'patient_id' => $patId, 'doctor_code' => 'DOC007', 'appointment_start' => '2026-12-10T09:00:00Z', 'appointment_end' => '2026-12-10T09:30:00Z', 'status' => 'confirmed', 'created_at' => '2026-12-01T09:00:00Z', 'version' => 1],
        ]],
    ]);
    $det = (new PatientService($account, SupabaseClient::fromEnvironment()))->loadAppointmentDetailBundle('APT001');
    bundleAssert(
        ($det['appointment']['patient_name'] ?? '') === 'Bundle Patient' && ($det['appointment']['doctor_code'] ?? '') === 'DOC007' && count($getCalls()) === 1,
        'BUNDLE-03: loadAppointmentDetailBundle() returns owned appointment in 1 RPC call'
    );

    $setState([
        '/rest/v1/rpc/get_patient_notifications_bundle' => ['status' => 200, 'body' => [
            'profile' => $profile, 'unread_count' => 3,
            'notifications' => [['id' => $apptId, 'type' => 'appointment_confirmed', 'title' => 'T', 'message' => 'M', 'reference_type' => 'appointment', 'reference_id' => $apptId, 'is_read' => false, 'created_at' => '2026-12-03T08:00:00Z']],
            'appointment_references' => [$apptId => 'APT001'],
        ]],
    ]);
    $notif = (new PatientService($account, SupabaseClient::fromEnvironment()))->loadNotificationsBundle(25);
    bundleAssert(
        $notif['unread_count'] === 3 && ($notif['appointment_references'][$apptId] ?? '') === 'APT001' && count($getCalls()) === 1,
        'BUNDLE-04: loadNotificationsBundle() returns notifications, unread_count, and appointment_references in 1 RPC call'
    );

    $setState([
        '/rest/v1/rpc/get_patient_consultation_detail_bundle' => ['status' => 200, 'body' => [
            'profile' => $profile, 'unread_count' => 0,
            'consultation' => ['consultation_id' => $consultId, 'consultation_code' => 'CON-001', 'completed_at' => '2026-12-02T10:00:00Z', 'published_at' => '2026-12-02T11:00:00Z'],
            'summary' => ['consultation_code' => 'CON-001', 'version' => 1, 'published_at' => '2026-12-02T11:00:00Z', 'patient_summary' => 'Healthy', 'medical_advice' => 'Rest', 'follow_up_date' => '2026-12-16', 'prescriptions' => [['medicine_name' => 'Vitamin C', 'dosage' => '500mg', 'frequency' => 'OD', 'duration' => '7 days', 'instructions' => 'After meal']]],
        ]],
    ]);
    $con = (new PatientService($account, SupabaseClient::fromEnvironment()))->loadConsultationDetailBundle($consultId);
    bundleAssert(
        ($con['published']['summary']['prescriptions'][0]['medicine_name'] ?? '') === 'Vitamin C' && count($getCalls()) === 1,
        'BUNDLE-05: loadConsultationDetailBundle() returns published consultation & summary in 1 RPC call'
    );

    // 2. Empty datasets handled cleanly
    $setState([
        '/rest/v1/rpc/get_patient_appointment_detail_bundle' => ['status' => 200, 'body' => ['profile' => $profile, 'unread_count' => 0, 'appointment' => null]],
        '/rest/v1/rpc/get_patient_consultation_detail_bundle' => ['status' => 200, 'body' => ['profile' => $profile, 'unread_count' => 0, 'consultation' => null, 'summary' => null]],
    ]);
    $emptyAppt = (new PatientService($account, SupabaseClient::fromEnvironment()))->loadAppointmentDetailBundle('APT404');
    $emptyCon = (new PatientService($account, SupabaseClient::fromEnvironment()))->loadConsultationDetailBundle($consultId);
    bundleAssert($emptyAppt['appointment'] === null && $emptyCon['published'] === null, 'BUNDLE-06: Empty/missing appointment & consultation return null cleanly');

    // 3. Missing RPC fallback (PGRST202 and 42883)
    $setState(['/rest/v1/rpc/get_patient_dashboard_bundle' => ['status' => 404, 'body' => ['code' => 'PGRST202', 'message' => 'Missing']]]);
    $fbDash = (new PatientService($account, SupabaseClient::fromEnvironment()))->loadDashboardBundle(5);
    bundleAssert(($fbDash['profile']['patient_code'] ?? '') === 'PAT001' && count($getCalls()) > 1, 'BUNDLE-07: PGRST202 falls back to legacy PatientService methods');

    $setState(['/rest/v1/rpc/get_patient_appointments_bundle' => ['status' => 400, 'body' => ['code' => '42883', 'message' => 'Undefined function']]]);
    $fbAppt = (new PatientService($account, SupabaseClient::fromEnvironment()))->loadAppointmentsBundle(100);
    bundleAssert(($fbAppt['profile']['patient_code'] ?? '') === 'PAT001' && count($getCalls()) > 1, 'BUNDLE-08: SQLSTATE 42883 falls back to legacy PatientService methods');

    // 4. Non-fallback authorization/permission/error failures
    $nonFallbackOk = true;
    foreach ([
        ['status' => 401, 'body' => ['message' => 'Unauthorized']],
        ['status' => 403, 'body' => ['code' => '42501', 'message' => 'Access denied']],
        ['status' => 400, 'body' => ['code' => '22023', 'message' => 'Invalid input']],
        ['status' => 503, 'body' => ['message' => 'Unavailable']],
        ['status' => 404, 'body' => ['code' => 'NOT_FOUND', 'message' => 'Other 404']],
    ] as $errOv) {
        $setState(['/rest/v1/rpc/get_patient_dashboard_bundle' => $errOv]);
        try {
            (new PatientService($account, SupabaseClient::fromEnvironment()))->loadDashboardBundle(5);
            $nonFallbackOk = false;
        } catch (SupabaseException) {
            if (count($getCalls()) !== 1) {
                $nonFallbackOk = false;
            }
        }
    }
    bundleAssert($nonFallbackOk, 'BUNDLE-09: Auth/42501/22023/503/unrelated-404 fail closed with 0 fallback calls');

    // 5. Malformed & cross-patient ownership rejection
    $malformedOk = true;
    foreach ([
        'string_body' => 'not-an-array',
        'bad_unread' => ['profile' => $profile, 'unread_count' => -1, 'appointments' => []],
        'cross_patient_profile' => ['profile' => ['id' => $patId, 'account_id' => '99999999-9999-4999-8999-999999999999'], 'unread_count' => 0, 'appointments' => []],
        'cross_patient_appt' => ['profile' => $profile, 'unread_count' => 0, 'appointments' => [['id' => $apptId, 'patient_id' => $otherPatId]]],
    ] as $badBody) {
        $setState(['/rest/v1/rpc/get_patient_appointments_bundle' => ['status' => 200, 'body' => $badBody]]);
        try {
            (new PatientService($account, SupabaseClient::fromEnvironment()))->loadAppointmentsBundle(100);
            $malformedOk = false;
        } catch (SupabaseException) {
        }
    }
    bundleAssert($malformedOk, 'BUNDLE-10: Malformed payloads and cross-patient IDs rejected');

    // 6. Invalid reference / UUID rejected locally before network call
    $setState([]);
    $invalidRejected = false;
    try {
        (new PatientService($account, SupabaseClient::fromEnvironment()))->loadAppointmentDetailBundle('bad ref!');
    } catch (InvalidArgumentException) {
        $invalidRejected = (count($getCalls()) === 0);
    }
    try {
        (new PatientService($account, SupabaseClient::fromEnvironment()))->loadConsultationDetailBundle('not-a-uuid');
        $invalidRejected = false;
    } catch (InvalidArgumentException) {
        $invalidRejected = $invalidRejected && (count($getCalls()) === 0);
    }
    bundleAssert($invalidRejected, 'BUNDLE-11: Invalid appointment reference & consultation UUID rejected locally with 0 HTTP calls');

    // 7. Non-patient role, inactive account, and must_change_password=true rejected by PatientService guard
    $guardOk = true;
    foreach ([
        ['id' => $accId, 'role' => 'doctor', 'status' => 'active', 'must_change_password' => false],
        ['id' => $accId, 'role' => 'patient', 'status' => 'inactive', 'must_change_password' => false],
        ['id' => $accId, 'role' => 'patient', 'status' => 'active', 'must_change_password' => true],
    ] as $badAccount) {
        try {
            new PatientService($badAccount, SupabaseClient::fromEnvironment());
            $guardOk = false;
        } catch (RuntimeException) {
        }
    }
    bundleAssert($guardOk, 'BUNDLE-12: Non-patient role, inactive status, and must_change_password=true rejected before network calls');

    $appointment = ['id' => $apptId, 'appointment_code' => 'APT001', 'patient_id' => $patId,
        'appointment_start' => '2026-12-10T09:00:00Z', 'appointment_end' => '2026-12-10T09:30:00Z',
        'status' => 'confirmed'];
    $first = ['profile' => $profile, 'unread_count' => 0, 'notifications' => [], 'services' => [],
        'appointments' => [$appointment], 'has_more_appointments' => true];
    $second = ['appointments' => [array_replace($appointment, ['id' => $consultId, 'appointment_code' => 'APT002'])],
        'has_more_appointments' => false];
    foreach (['dashboard' => 'loadDashboardBundle', 'appointments' => 'loadAppointmentsBundle'] as $resource => $method) {
        $path = "/rest/v1/rpc/get_patient_{$resource}_bundle";
        $setState([$path => ['body' => $first, 'continuation' => ['body' => $second]]]);
        $result = (new PatientService($account, SupabaseClient::fromEnvironment()))->$method();
        bundleAssert(count($result['appointments']) === 2 && $getCalls() === [$path, $path],
            "{$resource} returns both valid appointment pages");

        foreach ([
            ['first' => $first, 'next' => ['appointments' => 'invalid'], 'label' => 'malformed continuation'],
            ['first' => array_replace($first, ['appointments' => []]), 'next' => $second, 'label' => 'missing cursor'],
        ] as $case) {
            $setState([$path => ['body' => $case['first'], 'continuation' => ['body' => $case['next']]]]);
            $rejected = false;
            try {
                (new PatientService($account, SupabaseClient::fromEnvironment()))->$method();
            } catch (SupabaseException) {
                $rejected = true;
            }
            bundleAssert($rejected, "{$resource} rejects {$case['label']}");
        }
    }

    $setState([
        '/rest/v1/rpc/get_patient_notifications_bundle' => ['status' => 200, 'body' => [
            'profile' => $profile, 'unread_count' => 1,
            'notifications' => [
                ['id' => $apptId, 'type' => 'appointment_confirmed', 'title' => 'T1', 'message' => 'M1', 'reference_type' => 'appointment', 'reference_id' => $apptId, 'is_read' => false, 'created_at' => '2026-12-03T08:00:00Z'],
                ['id' => $consultId, 'type' => 'system', 'title' => 'T2', 'message' => 'M2', 'reference_type' => null, 'reference_id' => null, 'is_read' => true, 'created_at' => '2026-12-03T07:00:00Z'],
            ],
            'appointment_references' => [$apptId => 'APT001', 'not-a-uuid' => 'APT002', $otherPatId => 'bad-ref'],
        ]],
    ]);
    $notifEdge = (new PatientService($account, SupabaseClient::fromEnvironment()))->loadNotificationsBundle(25);
    bundleAssert(
        count($notifEdge['appointment_references']) === 1 && ($notifEdge['appointment_references'][$apptId] ?? '') === 'APT001',
        'BUNDLE-13: Malformed, null, and invalid appointment_references filtered out cleanly'
    );
} finally {
    if (is_resource($proc)) {
        proc_terminate($proc);
        proc_close($proc);
    }
    foreach (glob($tmpDir . '/*') ?: [] as $f) {
        @unlink($f);
    }
    @rmdir($tmpDir);
}

echo "\n=== Patient Read Bundles Summary: {$passed} passed, {$failed} failed ===\n";
exit($failed > 0 ? 1 : 0);
