<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/services/patient-service.php';
require_once __DIR__ . '/../app/services/supabase-client.php';

$passed = 0;
$failed = 0;

function check(string $name, callable $fn): void
{
    global $passed, $failed;
    try {
        $fn();
        echo "PASS: {$name}\n";
        $passed++;
    } catch (Throwable $e) {
        echo "FAIL: {$name} — " . $e->getMessage() . "\n";
        $failed++;
    }
}

function assertTrue(bool $cond, string $msg): void
{
    if (!$cond) {
        throw new RuntimeException($msg);
    }
}

$ownedProfileId = '02000000-0000-0000-0000-000000000001';
$foreignProfileId = '02000000-0000-0000-0000-000000000999';
$ownedAptId = '11111111-1111-4111-8111-111111111111';
$foreignAptId = '22222222-2222-4222-8222-222222222222';
$deletedAptId = '33333333-3333-4333-8333-333333333333';

$mockDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'pat14-suite-' . bin2hex(random_bytes(4));
mkdir($mockDir, 0777, true);
$sessionDir = $mockDir . DIRECTORY_SEPARATOR . 'sessions';
mkdir($sessionDir, 0777, true);
$router = $mockDir . DIRECTORY_SEPARATOR . 'router.php';
$logFile = $mockDir . DIRECTORY_SEPARATOR . 'requests.jsonl';

$patJwt = base64_encode('{"alg":"HS256","typ":"JWT"}') . '.' . base64_encode('{"sub":"01000000-0000-0000-0000-000000000001","role":"authenticated"}') . '.mock_pat_sig';
$docJwt = base64_encode('{"alg":"HS256","typ":"JWT"}') . '.' . base64_encode('{"sub":"01000000-0000-0000-0000-000000000009","role":"authenticated"}') . '.mock_doc_sig';

$routerCode = <<<'PHP'
<?php
$uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/';
$query = $_SERVER['QUERY_STRING'] ?? '';
$logFile = __DIR__ . DIRECTORY_SEPARATOR . 'requests.jsonl';
file_put_contents($logFile, json_encode(['method' => $_SERVER['REQUEST_METHOD'] ?? 'GET', 'uri' => $uri, 'query' => $query, 'auth' => $_SERVER['HTTP_AUTHORIZATION'] ?? ''], JSON_UNESCAPED_SLASHES) . "\n", FILE_APPEND);

$authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
$isDoctor = str_contains($authHeader, 'mock_doc_sig');
$patJwt = base64_encode('{"alg":"HS256","typ":"JWT"}') . '.' . base64_encode('{"sub":"01000000-0000-0000-0000-000000000001","role":"authenticated"}') . '.mock_pat_sig';
$docJwt = base64_encode('{"alg":"HS256","typ":"JWT"}') . '.' . base64_encode('{"sub":"01000000-0000-0000-0000-000000000009","role":"authenticated"}') . '.mock_doc_sig';

if ($uri === '/auth/v1/token') {
    header('Content-Type: application/json');
    $raw = file_get_contents('php://input');
    $data = json_decode((string) $raw, true) ?: [];
    $isDocLogin = ($data['email'] ?? '') === 'doc@example.test';
    $tok = $isDocLogin ? $docJwt : $patJwt;
    $uid = $isDocLogin ? '01000000-0000-0000-0000-000000000009' : '01000000-0000-0000-0000-000000000001';
    echo json_encode(['access_token' => $tok, 'refresh_token' => 'mock-refresh', 'expires_in' => 3600, 'token_type' => 'bearer', 'user' => ['id' => $uid, 'email_confirmed_at' => '2026-12-01T00:00:00Z']]);
    exit;
}
if ($uri === '/auth/v1/user') {
    header('Content-Type: application/json');
    $uid = $isDoctor ? '01000000-0000-0000-0000-000000000009' : '01000000-0000-0000-0000-000000000001';
    echo json_encode(['id' => $uid, 'email' => $isDoctor ? 'doc@example.test' : 'pat14@example.test', 'role' => 'authenticated', 'email_confirmed_at' => '2026-12-01T00:00:00Z']);
    exit;
}
if (str_starts_with($uri, '/rest/v1/user_accounts')) {
    header('Content-Type: application/json');
    $role = $isDoctor ? 'doctor' : 'patient';
    $uid = $isDoctor ? '01000000-0000-0000-0000-000000000009' : '01000000-0000-0000-0000-000000000001';
    echo json_encode([['id' => $uid, 'role' => $role, 'status' => 'active', 'must_change_password' => false]]);
    exit;
}
if ($uri === '/rest/v1/rpc/get_authenticated_account_access') {
    header('Content-Type: application/json');
    $role = $isDoctor ? 'doctor' : 'patient';
    $uid = $isDoctor ? '01000000-0000-0000-0000-000000000009' : '01000000-0000-0000-0000-000000000001';
    echo json_encode([['id' => $uid, 'role' => $role, 'status' => 'active', 'must_change_password' => false, 'has_access' => true]]);
    exit;
}
if ($uri === '/rest/v1/rpc/has_application_access') {
    header('Content-Type: application/json');
    echo 'true';
    exit;
}
if (str_starts_with($uri, '/rest/v1/patient_profiles')) {
    header('Content-Type: application/json');
    echo json_encode([['id' => '02000000-0000-0000-0000-000000000001', 'account_id' => '01000000-0000-0000-0000-000000000001', 'patient_code' => 'PAT-001', 'full_name' => 'Pat Fourteen']]);
    exit;
}
if (is_file(__DIR__ . '/support-fixture')) {
    $clinic = '77777777-7777-4777-8777-777777777771';
    $otherClinic = '77777777-7777-4777-8777-777777777772';
    $request = '77777777-7777-4777-8777-777777777773';
    $store = __DIR__ . '/support-record.json';
    $saved = is_file($store) ? json_decode(file_get_contents($store), true) : null;
    if ($uri === '/rest/v1/rpc/list_patient_services_and_availability') {
        echo json_encode(['services' => [], 'offerings' => [], 'clinics' => [
            ['id' => $clinic, 'name' => 'Synthetic East Clinic'],
            ['id' => $otherClinic, 'name' => 'Synthetic West Clinic'],
        ]]);
        exit;
    }
    if ($uri === '/rest/v1/rpc/get_patient_appointments_bundle') {
        echo json_encode([
            'profile' => ['id' => '02000000-0000-0000-0000-000000000001', 'account_id' => '01000000-0000-0000-0000-000000000001', 'full_name' => 'Synthetic Patient'],
            'unread_count' => 1, 'has_more_appointments' => false,
            'appointments' => [
                ['id' => '11111111-1111-4111-8111-111111111111', 'patient_id' => '02000000-0000-0000-0000-000000000001', 'appointment_code' => 'APT20260001', 'clinic_id' => $clinic, 'clinic_name' => 'Synthetic East Clinic', 'appointment_start' => '2026-12-12T09:00:00+05:30'],
                ['id' => '33333333-3333-4333-8333-333333333333', 'patient_id' => '02000000-0000-0000-0000-000000000001', 'appointment_code' => 'APT20260002', 'clinic_id' => $otherClinic, 'clinic_name' => 'Synthetic West Clinic', 'appointment_start' => '2026-12-13T09:00:00+05:30'],
            ],
        ]);
        exit;
    }
    if ($uri === '/rest/v1/rpc/submit_support_request') {
        $body = json_decode(file_get_contents('php://input'), true);
        if (($body['p_type'] ?? '') === 'clinic' && !in_array($body['p_clinic'], [$clinic, $otherClinic], true)) {
            http_response_code(400);
            echo json_encode(['code' => '22023']);
            exit;
        }
        $duplicate = $saved !== null && $saved['p_request_key'] === $body['p_request_key'];
        if (!$duplicate) {
            file_put_contents($store, json_encode($body));
        }
        echo json_encode(['id' => $request, 'reference' => 'SUP-SYNTHETIC', 'duplicate' => $duplicate]);
        exit;
    }
    if ($uri === '/rest/v1/support_submissions') {
        parse_str($query, $params);
        if (($_SERVER['HTTP_PREFER'] ?? '') === 'count=exact') {
            header('Content-Range: 0-0/' . ($saved === null ? '0' : '1'));
        }
        if ($saved === null || (isset($params['id']) && !in_array($params['id'], ['eq.' . $request, 'in.(' . $request . ')'], true))) {
            echo '[]';
            exit;
        }
        echo json_encode([[
            'id' => $request, 'reference' => 'SUP-SYNTHETIC', 'type' => $saved['p_type'],
            'request_type' => $saved['p_category'], 'subject' => $saved['p_subject'], 'description' => $saved['p_message'],
            'clinic_id' => $saved['p_clinic'], 'appointment_id' => $saved['p_appointment'],
            'status' => is_file(__DIR__ . '/support-replied') ? 'in_progress' : 'open',
            'created_at' => '2026-12-11T08:00:00+05:30', 'updated_at' => '2026-12-11T08:00:00+05:30',
        ]]);
        exit;
    }
    if ($uri === '/rest/v1/support_messages') {
        parse_str($query, $params);
        if (($params['order'] ?? '') !== 'created_at.asc,id.asc') {
            http_response_code(400);
            echo '{}';
            exit;
        }
        echo is_file(__DIR__ . '/support-replied') ? json_encode([
            ['body' => 'First synthetic reply <test>', 'created_at' => '2026-12-11T08:05:00+05:30'],
            ['body' => 'Second synthetic reply', 'created_at' => '2026-12-11T08:06:00+05:30'],
        ]) : '[]';
        exit;
    }
    if ($uri === '/rest/v1/rpc/list_patient_support_status_history') {
        echo is_file(__DIR__ . '/support-replied') ? json_encode([
            ['from_status' => 'open', 'to_status' => 'in_progress', 'created_at' => '2026-12-11T08:05:00+05:30'],
        ]) : '[]';
        exit;
    }
    if ($uri === '/rest/v1/notifications' && is_file(__DIR__ . '/support-replied')) {
        if (($_SERVER['HTTP_PREFER'] ?? '') === 'count=exact') {
            header('Content-Range: 0-0/1');
            echo '[]';
        } else {
            echo json_encode([[
                'id' => '77777777-7777-4777-8777-777777777774', 'type' => 'support_reply',
                'title' => 'Synthetic support reply', 'message' => 'Response to SUP-SYNTHETIC',
                'reference_type' => 'support_submission', 'reference_id' => $request,
                'is_read' => false, 'created_at' => '2026-12-11T08:05:00+05:30',
            ]]);
        }
        exit;
    }
}
if (str_starts_with($uri, '/rest/v1/notifications')) {
    header('Content-Type: application/json');
    if (($_SERVER['HTTP_PREFER'] ?? '') === 'count=exact') {
        if (is_file(__DIR__ . '/unavailable-count')) {
            http_response_code(503);
            echo json_encode(['message' => 'Fixture count failure']);
            exit;
        }
        header('Content-Range: 0-0/1');
        echo json_encode([]);
        exit;
    }
    echo json_encode([
        ['id' => '55555555-5555-4555-8555-555555555551', 'type' => 'appointment_confirmed', 'title' => 'Owned Update', 'message' => 'Confirmed', 'reference_type' => 'appointment', 'reference_id' => '11111111-1111-4111-8111-111111111111', 'is_read' => false, 'created_at' => '2026-12-01T10:00:00+05:30'],
        ['id' => '55555555-5555-4555-8555-555555555552', 'type' => 'appointment_cancelled', 'title' => 'Deleted Update', 'message' => 'Cancelled', 'reference_type' => 'appointment', 'reference_id' => '33333333-3333-4333-8333-333333333333', 'is_read' => true, 'created_at' => '2026-12-01T09:00:00+05:30'],
    ]);
    exit;
}
if (str_starts_with($uri, '/rest/v1/appointments')) {
    header('Content-Type: application/json');
    if (str_contains($query, '22222222-2222-4222-8222-222222222222')) {
        // Simulate hostile/leaked foreign row + XSS malformed code to prove PHP defensive filtering
        echo json_encode([
            ['id' => '22222222-2222-4222-8222-222222222222', 'patient_id' => '02000000-0000-0000-0000-000000000999', 'appointment_code' => 'APT-2026-9999'],
            ['id' => '11111111-1111-4111-8111-111111111111', 'patient_id' => '02000000-0000-0000-0000-000000000001', 'appointment_code' => '"><script>alert(1)</script>'],
        ]);
        exit;
    }
    echo json_encode([
        ['id' => '11111111-1111-4111-8111-111111111111', 'patient_id' => '02000000-0000-0000-0000-000000000001', 'appointment_code' => 'APT20260001'],
    ]);
    exit;
}
if ($uri === '/rest/v1/rpc/get_patient_notifications_bundle') {
    http_response_code(404);
    header('Content-Type: application/json');
    echo json_encode(['code' => 'PGRST202', 'message' => 'Could not find the function public.get_patient_notifications_bundle']);
    exit;
}
http_response_code(404);
echo json_encode(['error' => 'Not found']);
PHP;

file_put_contents($router, $routerCode);

$supPort = 18910 + random_int(1, 50);
$appPort = 18970 + random_int(1, 50);
$docRoot = realpath(__DIR__ . '/../public');
$phpBin = PHP_BINARY;

putenv("SUPABASE_URL=http://127.0.0.1:{$supPort}");
putenv('SUPABASE_PUBLISHABLE_KEY=sb_publishable_mock_key');
putenv('SUPABASE_ANON_KEY=mock-anon-key');
putenv('SUPABASE_SERVICE_ROLE_KEY=sb_secret_mock_key');
putenv('CLINIC_SUPABASE_ALLOW_LOOPBACK=1');
$_ENV['SUPABASE_URL'] = "http://127.0.0.1:{$supPort}";
$_ENV['SUPABASE_PUBLISHABLE_KEY'] = 'sb_publishable_mock_key';
$_ENV['SUPABASE_ANON_KEY'] = 'mock-anon-key';
$_ENV['SUPABASE_SERVICE_ROLE_KEY'] = 'sb_secret_mock_key';
$_ENV['CLINIC_SUPABASE_ALLOW_LOOPBACK'] = '1';

$nullDev = DIRECTORY_SEPARATOR === '\\' ? 'NUL' : '/dev/null';
$desc = [0 => ['pipe', 'r'], 1 => ['file', $nullDev, 'w'], 2 => ['file', $nullDev, 'w']];
$env = array_merge(getenv(), [
    'SUPABASE_URL' => "http://127.0.0.1:{$supPort}",
    'SUPABASE_PUBLISHABLE_KEY' => 'sb_publishable_mock_key',
    'SUPABASE_ANON_KEY' => 'mock-anon-key',
    'SUPABASE_SERVICE_ROLE_KEY' => 'sb_secret_mock_key',
    'CLINIC_SUPABASE_ALLOW_LOOPBACK' => '1',
    'CLINIC_LOGIN_LIMIT_DIR' => $mockDir . '/login-limit',
]);

$pSup = proc_open([$phpBin, '-S', "127.0.0.1:{$supPort}", $router], $desc, $pipes1, $mockDir, $env);
$pApp = proc_open([$phpBin, '-d', "session.save_path={$sessionDir}", '-S', "127.0.0.1:{$appPort}", '-t', $docRoot], $desc, $pipes2, $docRoot, $env);

foreach ([$supPort, $appPort] as $port) {
    $deadline = microtime(true) + 5.0;
    while (microtime(true) < $deadline) {
        $sock = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.2);
        if (is_resource($sock)) {
            fclose($sock);
            break;
        }
        usleep(100000);
    }
}

try {
    $_SESSION['auth'] = [
        'id' => '01000000-0000-0000-0000-000000000001',
        'access' => $patJwt,
    ];
    $svc = new PatientService([
        'id' => '01000000-0000-0000-0000-000000000001',
        'role' => 'patient',
        'status' => 'active',
        'must_change_password' => false,
    ]);

    check('PAT14-01: getNotifications selects reference_type and reference_id', function () use ($svc, $logFile) {
        @unlink($logFile);
        $rows = $svc->getNotifications(10);
        assertTrue(count($rows) === 2 && ($rows[0]['reference_type'] ?? null) === 'appointment', 'Expected reference_type=appointment');
        $reqs = (string) file_get_contents($logFile);
        assertTrue(str_contains($reqs, 'reference_type') && str_contains($reqs, 'reference_id'), 'Expected reference_type & reference_id in REST query');
    });

    check('PAT14-02: resolveAppointmentReferencesByIds resolves owned UUID in single batched query', function () use ($svc, $ownedAptId, $deletedAptId, $logFile) {
        @unlink($logFile);
        $map = $svc->resolveAppointmentReferencesByIds([strtoupper($ownedAptId), $ownedAptId, $deletedAptId]);
        assertTrue(($map[$ownedAptId] ?? null) === 'APT20260001', 'Expected APT20260001');
        assertTrue(!isset($map[$deletedAptId]), 'Deleted appointment must not map');
        $lines = array_filter(explode("\n", trim((string) file_get_contents($logFile))));
        $aptCalls = array_filter($lines, static fn($l) => str_contains($l, '/rest/v1/appointments'));
        assertTrue(count($aptCalls) === 1, 'Expected 1 batched appointment query');
    });

    check('PAT14-03: Missing/invalid appointment references skipped without querying appointments', function () use ($svc, $logFile) {
        @unlink($logFile);
        $map = $svc->resolveAppointmentReferencesByIds(['', 'not-a-uuid', '<script>', 123, null]);
        assertTrue($map === [], 'Expected empty map');
        assertTrue(!file_exists($logFile), 'Expected zero upstream HTTP calls');
    });

    check('PAT14-04: Foreign-patient and XSS-malformed appointment_code rows rejected', function () use ($svc, $ownedAptId, $foreignAptId) {
        $map = $svc->resolveAppointmentReferencesByIds([$foreignAptId, $ownedAptId]);
        assertTrue($map === [], 'Foreign and malformed appointment codes must be rejected');
    });

    check('PAT14-05: Unauthenticated GET /patient/notifications.php redirects to /auth/login.php', function () use ($appPort) {
        $ch = curl_init("http://127.0.0.1:{$appPort}/patient/notifications.php");
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_FOLLOWLOCATION => false]);
        $resp = (string) curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        assertTrue(in_array($code, [302, 303], true) && str_contains($resp, '/auth/login.php'), "Expected redirect to login, got {$code}");
    });

    check('PAT14-06: Non-Patient (doctor) rejected from /patient/notifications.php', function () use ($appPort, $mockDir) {
        $docCookie = $mockDir . DIRECTORY_SEPARATOR . 'doc.txt';
        $ch = curl_init("http://127.0.0.1:{$appPort}/auth/login.php");
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $docCookie, CURLOPT_COOKIEFILE => $docCookie]);
        $loginPage = (string) curl_exec($ch);
        preg_match('/name="csrf"\s+value="([^"]+)"/', $loginPage, $m);
        curl_close($ch);

        $ch = curl_init("http://127.0.0.1:{$appPort}/auth/login.php");
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query(['csrf' => $m[1] ?? '', 'email' => 'doc@example.test', 'password' => 'ValidPass12345!']),
            CURLOPT_COOKIEJAR => $docCookie, CURLOPT_COOKIEFILE => $docCookie, CURLOPT_FOLLOWLOCATION => false,
        ]);
        curl_exec($ch);
        curl_close($ch);

        $ch = curl_init("http://127.0.0.1:{$appPort}/patient/notifications.php");
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $docCookie, CURLOPT_FOLLOWLOCATION => false]);
        curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $ch = curl_init("http://127.0.0.1:{$appPort}/patient/support.php");
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $docCookie, CURLOPT_FOLLOWLOCATION => false]);
        curl_exec($ch);
        $supportCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        @unlink($docCookie);
        assertTrue(in_array($code, [302, 303, 403], true), "Doctor must be rejected from patient notifications, got {$code}");
        assertTrue(in_array($supportCode, [302, 303, 403], true), "Doctor must be rejected from the Support Centre, got {$supportCode}");
    });

    check('PAT14-07: Authenticated Patient sees owned links, safe fallbacks, and an honest unavailable count', function () use ($appPort, $mockDir, $logFile) {
        $patCookie = $mockDir . DIRECTORY_SEPARATOR . 'pat.txt';
        $ch = curl_init("http://127.0.0.1:{$appPort}/auth/login.php");
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $patCookie, CURLOPT_COOKIEFILE => $patCookie]);
        $loginPage = (string) curl_exec($ch);
        preg_match('/name="csrf"\s+value="([^"]+)"/', $loginPage, $m);
        curl_close($ch);

        $ch = curl_init("http://127.0.0.1:{$appPort}/auth/login.php");
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query(['csrf' => $m[1] ?? '', 'email' => 'pat14@example.test', 'password' => 'ValidPass12345!']),
            CURLOPT_COOKIEJAR => $patCookie, CURLOPT_COOKIEFILE => $patCookie, CURLOPT_FOLLOWLOCATION => false,
        ]);
        curl_exec($ch);
        curl_close($ch);

        $ch = curl_init("http://127.0.0.1:{$appPort}/patient/notifications.php");
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_COOKIEFILE => $patCookie]);
        $rawResp = (string) curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $hdrSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        $hdrs = substr($rawResp, 0, $hdrSize);
        $html = substr($rawResp, $hdrSize);
        curl_close($ch);

        $ch = curl_init("http://127.0.0.1:{$appPort}/patient/notifications.php?filter=read&category=appointment_cancelled");
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $patCookie]);
        $filteredHtml = (string) curl_exec($ch);
        curl_close($ch);

        $countFailure = $mockDir . '/unavailable-count';
        touch($countFailure);
        $previousRequests = count(file($logFile));
        $ch = curl_init("http://127.0.0.1:{$appPort}/patient/notifications.php");
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $patCookie]);
        $unavailableHtml = (string) curl_exec($ch);
        curl_close($ch);
        unlink($countFailure);
        $countRequests = array_filter(array_slice(file($logFile), $previousRequests), static function (string $line): bool {
            $request = json_decode($line, true);
            return $request['uri'] === '/rest/v1/notifications'
                && in_array('limit=1', explode('&', $request['query']), true);
        });
        assertTrue($code === 200, "Expected 200, got {$code} ({$hdrs})");
        assertTrue(str_contains($html, '/patient/appointment-details.php?ref=APT20260001'), 'Missing owned appointment details URL');
        assertTrue(str_contains($html, 'View Appointment Details'), 'Missing View Appointment Details label');
        assertTrue(str_contains($html, '/patient/appointments.php'), 'Missing fallback My Appointments URL');
        assertTrue(str_contains($html, 'name="action" value="mark_read"'), 'Missing preserved Mark as Read form');
        assertTrue(str_contains($html, 'Reference APT20260001'), 'Missing owned display reference');
        assertTrue(str_contains($filteredHtml, 'Deleted Update') && !str_contains($filteredHtml, 'Owned Update'), 'Read and category filters must both apply');
        assertTrue(str_contains($unavailableHtml, 'Unavailable') && str_contains($unavailableHtml, 'Owned Update'), 'An unavailable count must not hide the inbox or become zero');
        assertTrue(count($countRequests) === 2, 'The page retried the exact count after the bundle had already exhausted its count attempts');
    });

    touch($mockDir . '/support-fixture');
    $supportRequest = static function (string $path, ?array $post = null) use ($appPort, $mockDir): array {
        $ch = curl_init("http://127.0.0.1:{$appPort}{$path}");
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $mockDir . '/pat.txt', CURLOPT_FOLLOWLOCATION => false]);
        if ($post !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post));
        }
        $body = (string) curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $redirect = (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL);
        curl_close($ch);
        return [$status, $body, $redirect];
    };
    $formPath = '/patient/submit-support-request.php';
    [$formStatus, $formHtml] = $supportRequest($formPath);
    preg_match('/name="csrf"\s+value="([^"]+)"/', $formHtml, $csrfMatch);
    preg_match('/name="submission_id"\s+value="([^"]+)"/', $formHtml, $keyMatch);
    $baseSupport = ['csrf' => $csrfMatch[1] ?? '', 'submission_id' => $keyMatch[1] ?? '',
        'request_type' => 'inquiry', 'subject' => 'Synthetic subject', 'description' => 'Synthetic description'];
    $validClinic = '77777777-7777-4777-8777-777777777771';
    $appt = '11111111-1111-4111-8111-111111111111';
    $requestId = '77777777-7777-4777-8777-777777777773';
    check('PSI support centre, form categories, clinic and list navigation', function () use ($supportRequest, $formStatus, $formHtml, $formPath) {
        [$status, $centre] = $supportRequest('/patient/support.php');
        assertTrue($status === 200 && str_contains($centre, 'Frequently Asked Questions')
            && str_contains($centre, $formPath) && str_contains($centre, '/patient/my-support-requests.php'), 'support centre routes');
        assertTrue($formStatus === 200 && str_contains($formHtml, 'Synthetic East Clinic'), 'form and clinic selector');
        foreach (PatientService::SUPPORT_TYPES as $key => $label) {
            assertTrue(str_contains($formHtml, 'value="' . $key . '"') && str_contains($formHtml, $label), 'support type missing');
        }
    });
    check('PSI dependent appointment controls identify their clinic', function () use ($formHtml, $appt, $validClinic) {
        assertTrue(str_contains($formHtml, 'value="' . $appt . '" data-clinic-id="' . $validClinic . '"'), 'appointment has no clinic binding in the form');
        assertTrue(str_contains($formHtml, 'appointmentSelect.disabled') && str_contains($formHtml, 'clinicSelect.required'), 'category does not constrain the appointment or clinic inputs');
    });
    check('PSI invalid submissions reject before a stored request and show no success', function () use ($supportRequest, $formPath, $baseSupport, $appt, $validClinic, $mockDir) {
        foreach ([
            [403, ['csrf' => 'bad']],
            [422, ['subject' => '']],
            [422, ['request_type' => 'unsupported']],
            [422, ['clinic_id' => '77777777-7777-4777-8777-777777777799']],
            [422, ['request_type' => 'appointment_related', 'clinic_id' => $validClinic, 'appointment_id' => '22222222-2222-4222-8222-222222222222']],
            [422, ['request_type' => 'appointment_related', 'clinic_id' => '77777777-7777-4777-8777-777777777772', 'appointment_id' => $appt]],
            [422, ['appointment_id' => $appt]],
        ] as [$expected, $change]) {
            [$status, $html] = $supportRequest($formPath, array_replace($baseSupport, $change));
            assertTrue($status === $expected && !str_contains($html, 'Support Request Submitted'), 'failed request status or false success');
        }
        assertTrue(!is_file($mockDir . '/support-record.json'), 'invalid request persisted');
    });
    check('PSI submit, replay, owned listing, replies, history, and notification navigation', function () use ($supportRequest, $formPath, $baseSupport, $requestId, $mockDir, $appt, $validClinic) {
        [$status, , $location] = $supportRequest($formPath, $baseSupport);
        assertTrue($status === 303 && str_contains($location, '?id=' . $requestId), 'support submission redirect');
        [$status, $detail] = $supportRequest('/patient/support-request-details.php?id=' . $requestId);
        assertTrue($status === 200 && str_contains($detail, 'Support Request Submitted') && str_contains($detail, 'Open'), 'success flash and open status');
        $savedPath = $mockDir . '/support-record.json';
        $saved = json_decode(file_get_contents($savedPath), true);
        assertTrue($saved['p_type'] === 'system' && $saved['p_category'] === 'inquiry' && $saved['p_subject'] === 'Synthetic subject'
            && $saved['p_message'] === 'Synthetic description' && $saved['p_clinic'] === null, 'system request contract');
        [$status, , $sameLocation] = $supportRequest($formPath, $baseSupport);
        assertTrue($status === 303 && $sameLocation === $location && json_decode(file_get_contents($savedPath), true) === $saved, 'same-key replay');
        [$status, $list] = $supportRequest('/patient/my-support-requests.php?status=open&request_type=inquiry&search=Synthetic');
        assertTrue($status === 200 && str_contains($list, 'SUP-SYNTHETIC'), 'owned request appears in list');
        assertTrue($supportRequest('/patient/support-request-details.php?id=wrong')[0] === 302
            && $supportRequest('/patient/support-request-details.php?id=77777777-7777-4777-8777-777777777779')[0] === 302, 'malformed or missing request should redirect');
        touch($mockDir . '/support-replied');
        [$status, $detail] = $supportRequest('/patient/support-request-details.php?id=' . $requestId);
        assertTrue($status === 200 && str_contains($detail, 'Administrator response') && str_contains($detail, 'In Progress')
            && str_contains($detail, '11 Dec 2026 08:05') && str_contains($detail, 'First synthetic reply &lt;test&gt;')
            && strpos($detail, 'First synthetic reply') < strpos($detail, 'Second synthetic reply')
            && substr_count($detail, 'First synthetic reply') === 1, 'reply rendering and chronology');
        [, $again] = $supportRequest('/patient/support-request-details.php?id=' . $requestId);
        assertTrue(str_contains($again, 'Second synthetic reply') && str_contains($again, 'Status History'), 'refresh preserves thread and history');
        [$status, $inbox] = $supportRequest('/patient/notifications.php');
        assertTrue($status === 200 && str_contains($inbox, '/patient/support-request-details.php?id=' . $requestId)
            && str_contains($inbox, 'Synthetic support reply'), 'owned support notification link');
        [$status] = $supportRequest($formPath, array_replace($baseSupport, [
            'submission_id' => '77777777-7777-4777-8777-777777777775',
            'request_type' => 'appointment_related', 'appointment_id' => $appt, 'clinic_id' => $validClinic,
        ]));
        $saved = json_decode(file_get_contents($savedPath), true);
        assertTrue($status === 303 && $saved['p_type'] === 'clinic' && $saved['p_category'] === 'appointment_request'
            && $saved['p_clinic'] === $validClinic && $saved['p_appointment'] === $appt, 'clinic appointment request contract');
    });
    check('PSI inquiry, complaint and feedback support both destinations', function () use ($supportRequest, $formPath, $baseSupport, $validClinic, $mockDir) {
        $counter = 0;
        foreach (['inquiry', 'complaint', 'feedback'] as $category) {
            foreach (['system' => '', 'clinic' => $validClinic] as $type => $clinic) {
                [$status] = $supportRequest($formPath, array_replace($baseSupport, [
                    'submission_id' => sprintf('77777777-7777-4777-8777-%012d', 800 + ++$counter),
                    'request_type' => $category,
                    'clinic_id' => $clinic,
                ]));
                $saved = json_decode(file_get_contents($mockDir . '/support-record.json'), true);
                assertTrue($status === 303 && $saved['p_type'] === $type && $saved['p_category'] === $category
                    && $saved['p_clinic'] === ($clinic === '' ? null : $clinic) && $saved['p_appointment'] === null,
                    'wrong category or destination for ' . $category);
            }
        }
    });
} finally {
    proc_terminate($pApp);
    proc_terminate($pSup);
    @unlink($router);
    @unlink($logFile);
    foreach (['pat.txt', 'support-fixture', 'support-record.json', 'support-replied'] as $name) {
        @unlink($mockDir . '/' . $name);
    }
    foreach (glob($mockDir . '/login-limit/*') ?: [] as $file) {
        @unlink($file);
    }
    @rmdir($mockDir . '/login-limit');
    @rmdir($mockDir);
}

echo "\n=== PAT-REQ-14 Summary: {$passed} passed, {$failed} failed ===\n";
exit($failed > 0 ? 1 : 0);
