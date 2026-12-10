<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/services/patient-service.php';

$passed = 0;
$failed = 0;
function assertCheck(string $name, bool $cond, string $detail = ''): void
{
    global $passed, $failed;
    if ($cond) {
        echo "PASS: {$name}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
        $passed++;
    } else {
        echo "FAIL: {$name}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
        $failed++;
    }
}

// Inject a mock SupabaseClient-like object? PatientService types $client as SupabaseClient (final),
// so we verify via Reflection + local loopback mock HTTP server!
$mockCode = <<<'PHP'
<?php
$stateFile = $argv[1];
$reqCountFile = $argv[2];
$port = (int) $argv[3];
PHP;

// Simpler: verify Reflection properties & static/instance isolation + loopback HTTP mock server
$port = 18000 + random_int(1, 500);
$countFile = sys_get_temp_dir() . '/pat_cache_count_' . getmypid() . '.txt';
$modeFile = sys_get_temp_dir() . '/pat_cache_mode_' . getmypid() . '.txt';
file_put_contents($countFile, '0');
file_put_contents($modeFile, 'user1');

$router = sys_get_temp_dir() . '/pat_cache_router_' . getmypid() . '.php';
file_put_contents($router, <<<PHP
<?php
\$countFile = '{$countFile}';
\$modeFile = '{$modeFile}';
\$uri = \$_SERVER['REQUEST_URI'] ?? '';
\$mode = trim((string) @file_get_contents(\$modeFile));
if (str_starts_with(\$uri, '/rest/v1/patient_profiles')) {
    \$c = (int) @file_get_contents(\$countFile);
    file_put_contents(\$countFile, (string) (\$c + 1));
    header('Content-Type: application/json');
    if (\$mode === 'fail') {
        http_response_code(503);
        echo json_encode(['message' => 'Upstream down']);
        exit;
    }
    if (\$mode === 'empty') {
        echo json_encode([]);
        exit;
    }
    if (\$mode === 'user2') {
        echo json_encode([['id' => 'p2', 'account_id' => 'u2', 'patient_code' => 'PAT-U2', 'full_name' => 'User Two', 'contact_number' => '+94770000002', 'date_of_birth' => '1992-02-02', 'gender' => 'Male', 'address' => 'B']]);
        exit;
    }
    echo json_encode([['id' => 'p1', 'account_id' => 'u1', 'patient_code' => 'PAT-U1', 'full_name' => 'User One', 'contact_number' => '+94770000001', 'date_of_birth' => '1991-01-01', 'gender' => 'Female', 'address' => 'A']]);
    exit;
}
if (str_starts_with(\$uri, '/rest/v1/rpc/update_patient_profile')) {
    header('Content-Type: application/json');
    if (\$mode === 'uncertain') {
        http_response_code(500);
        echo json_encode(['message' => 'Uncertain']);
        exit;
    }
    echo json_encode(['status' => 'updated']);
    exit;
}
http_response_code(404);
PHP);

$devNull = DIRECTORY_SEPARATOR === '\\' ? 'NUL' : '/dev/null';
$descriptors = [0 => ['pipe', 'r'], 1 => ['file', $devNull, 'w'], 2 => ['file', $devNull, 'w']];
$proc = proc_open([PHP_BINARY, '-S', "127.0.0.1:{$port}", $router], $descriptors, $pipes);
if (!is_resource($proc)) {
    @unlink($countFile);
    @unlink($modeFile);
    @unlink($router);
    fwrite(STDERR, "Could not start the profile cache mock server.\n");
    exit(1);
}
usleep(400000);

try {
    putenv("SUPABASE_URL=http://127.0.0.1:{$port}");
    putenv('SUPABASE_PUBLISHABLE_KEY=sb_publishable_mock');
    putenv('SUPABASE_ANON_KEY=');
    putenv('CLINIC_SUPABASE_EXECUTION_MODE=mock');
    putenv('CLINIC_PATIENT_PROFILE_EDIT_ENABLED=1');

    $makeJwt = static function (string $sub): string {
        $b64 = static fn (array $d): string => rtrim(strtr(base64_encode(json_encode($d)), '+/', '-_'), '=');
        return $b64(['alg' => 'HS256', 'typ' => 'JWT']) . '.' . $b64(['sub' => $sub, 'role' => 'authenticated']) . '.sig';
    };

    $_SESSION['auth'] = ['id' => 'u1', 'access' => $makeJwt('u1')];
    $acct1 = ['id' => 'u1', 'role' => 'patient', 'status' => 'active', 'must_change_password' => false];
    $svc1 = new PatientService($acct1);

    $p1a = $svc1->getProfile();
    $p1b = $svc1->getProfile();
    $callsAfterTwo = (int) file_get_contents($countFile);
    assertCheck('CACHE-01: Request-scoped cache avoids duplicate getProfile() HTTP call', $callsAfterTwo === 1 && ($p1b['patient_code'] ?? '') === 'PAT-U1', "calls={$callsAfterTwo}");

    // Personal details upgrade fetches once more, then caches
    $p1c = $svc1->getProfile(true);
    $p1d = $svc1->getProfile(true);
    $callsAfterPersonal = (int) file_get_contents($countFile);
    assertCheck('CACHE-02: Personal details flag refreshes once then caches', $callsAfterPersonal === 2 && ($p1d['address'] ?? '') === 'A', "calls={$callsAfterPersonal}");

    // Cross-user isolation: new PatientService instance for u2 never sees u1 cache
    file_put_contents($modeFile, 'user2');
    $_SESSION['auth'] = ['id' => 'u2', 'access' => $makeJwt('u2')];
    $acct2 = ['id' => 'u2', 'role' => 'patient', 'status' => 'active', 'must_change_password' => false];
    $svc2 = new PatientService($acct2);
    $p2 = $svc2->getProfile();
    assertCheck('CACHE-03: Separate user instance never leaks cached profile', ($p2['account_id'] ?? '') === 'u2' && ($p2['patient_code'] ?? '') === 'PAT-U2');

    // Mutation (including uncertain) invalidates cache
    file_put_contents($modeFile, 'uncertain');
    $res = $svc2->updateProfile(['address' => 'New Addr'], $p2);
    file_put_contents($modeFile, 'user2');
    $beforeRefetch = (int) file_get_contents($countFile);
    $svc2->getProfile();
    $afterRefetch = (int) file_get_contents($countFile);
    assertCheck('CACHE-04: Uncertain mutation invalidates cached profile', $res['status'] === 'uncertain' && $afterRefetch === $beforeRefetch + 1);

    // Failed upstream getProfile() throws without caching
    file_put_contents($modeFile, 'fail');
    $svcFail = new PatientService($acct2);
    $threw = false;
    try {
        $svcFail->getProfile();
    } catch (SupabaseException) {
        $threw = true;
    }
    file_put_contents($modeFile, 'user2');
    $recovered = $svcFail->getProfile();
    assertCheck('CACHE-05: Failed upstream request is not cached', $threw && ($recovered['patient_code'] ?? '') === 'PAT-U2');

    // Empty profile returns null cleanly
    file_put_contents($modeFile, 'empty');
    $svcEmpty = new PatientService($acct2);
    $emptyRes = $svcEmpty->getProfile();
    assertCheck('CACHE-06: Missing profile returns null cleanly', $emptyRes === null);

} finally {
    foreach ($pipes as $p) {
        if (is_resource($p)) fclose($p);
    }
    if (is_resource($proc)) {
        proc_terminate($proc);
        proc_close($proc);
    }
    @unlink($countFile);
    @unlink($modeFile);
    @unlink($router);
}

echo "\n=== PAT Profile Cache Security Summary: {$passed} passed, {$failed} failed ===\n";
exit($failed > 0 ? 1 : 0);
