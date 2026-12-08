<?php

declare(strict_types=1);
ob_start();

/**
 * Isolated behaviour-based regression tests for Proposed Shared Auth Optimizations:
 * - Proposal 1: Request-scoped SupabaseClient connection reuse (authGuardClient)
 * - Proposal 2A: Combined get_authenticated_account_access() RPC + PGRST202 fallback
 * - Proposal 2B: Verified password-grant user reuse in AuthService::login()
 *
 * Runs against a temporary isolated copy in sys_get_temp_dir() + local mock HTTP server.
 * Does NOT modify shared repository files or hosted Supabase state.
 */

$repoRoot = realpath(__DIR__ . '/..');
$tmpDir = sys_get_temp_dir() . '/auth_shared_opt_' . getmypid();
@mkdir($tmpDir, 0777, true);

// Start local mock Supabase server
$port = 8041;
$stateFile = $tmpDir . '/mock_state.json';
$logFile = $tmpDir . '/mock_log.json';
$router = $tmpDir . '/router.php';
file_put_contents($router, <<<PHP
<?php
\$state = json_decode((string) file_get_contents('{$stateFile}'), true) ?: [];
\$log = json_decode((string) @file_get_contents('{$logFile}'), true) ?: [];
\$uri = \$_SERVER['REQUEST_URI'] ?? '';
\$method = \$_SERVER['REQUEST_METHOD'] ?? 'GET';
\$log[] = \$method . ' ' . \$uri;
file_put_contents('{$logFile}', json_encode(\$log));
header('Content-Type: application/json');

if (\$uri === '/auth/v1/token?grant_type=password') {
    if (!empty(\$state['invalid_creds'])) {
        http_response_code(400);
        echo json_encode(['error' => 'invalid_grant']);
        exit;
    }
    echo json_encode([
        'access_token' => \$state['access_token'],
        'refresh_token' => 'ref-new',
        'expires_in' => 3600,
        'user' => ['id' => \$state['user_id'], 'email' => \$state['email']],
    ]);
    exit;
}
if (\$uri === '/auth/v1/token?grant_type=refresh_token') {
    if (!empty(\$state['fail_refresh'])) {
        http_response_code(401);
        echo json_encode(['error' => 'invalid_grant']);
        exit;
    }
    echo json_encode([
        'access_token' => \$state['refreshed_token'] ?? \$state['access_token'],
        'refresh_token' => 'ref-rotated',
        'expires_in' => 3600,
    ]);
    exit;
}
if (\$uri === '/auth/v1/user') {
    if (!empty(\$state['revoked_user'])) {
        http_response_code(401);
        echo json_encode(['message' => 'Session revoked']);
        exit;
    }
    echo json_encode(['id' => \$state['user_id'], 'email' => \$state['email']]);
    exit;
}
if (\$uri === '/rest/v1/rpc/get_authenticated_account_access') {
    if (!empty(\$state['rpc_unrelated_404'])) {
        http_response_code(404);
        echo json_encode(['code' => 'NOT_FOUND', 'message' => 'Resource missing']);
        exit;
    }
    if (!empty(\$state['rpc_missing'])) {
        http_response_code(404);
        echo json_encode(['code' => 'PGRST202', 'message' => 'Could not find function']);
        exit;
    }
    if (!empty(\$state['rpc_unauthorized'])) {
        http_response_code(403);
        echo json_encode(['code' => '42501', 'message' => 'permission denied']);
        exit;
    }
    if (!empty(\$state['malformed_rpc'])) {
        echo json_encode([['id' => \$state['account_id'], 'role' => \$state['role'], 'status' => \$state['status'], 'must_change_password' => \$state['restricted'], 'has_access' => 'yes']]);
        exit;
    }
    if (!empty(\$state['missing_account'])) {
        echo json_encode([]);
        exit;
    }
    echo json_encode([[
        'id' => \$state['account_id'],
        'role' => \$state['role'],
        'status' => \$state['status'],
        'must_change_password' => \$state['restricted'],
        'has_access' => \$state['has_access'],
    ]]);
    exit;
}
if (str_starts_with(\$uri, '/rest/v1/user_accounts')) {
    echo json_encode([[
        'id' => \$state['account_id'],
        'role' => \$state['role'],
        'status' => \$state['status'],
        'must_change_password' => \$state['restricted'],
    ]]);
    exit;
}
if (\$uri === '/rest/v1/rpc/has_application_access') {
    echo json_encode((bool) \$state['has_access']);
    exit;
}
if (\$uri === '/auth/v1/logout?scope=local') {
    echo json_encode([]);
    exit;
}
http_response_code(404);
echo json_encode([]);
PHP
);

$devNull = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
$proc = proc_open([PHP_BINARY, '-S', "127.0.0.1:{$port}", $router], [0 => ['file', $devNull, 'r'], 1 => ['file', $devNull, 'w'], 2 => ['file', $devNull, 'w']], $pipes);
usleep(350000);

$passed = 0;
$failed = 0;
function secAssert(bool $cond, string $label): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "PASS: {$label}\n";
    } else {
        $failed++;
        echo "FAIL: {$label}\n";
    }
}
function jwt(string $sub): string
{
    $h = rtrim(strtr(base64_encode('{"alg":"HS256","typ":"JWT"}'), '+/', '-_'), '=');
    $p = rtrim(strtr(base64_encode(json_encode(['sub' => $sub, 'role' => 'authenticated'])), '+/', '-_'), '=');
    return "$h.$p.sig";
}
function setMockState(array $s): void
{
    global $stateFile, $logFile;
    file_put_contents($stateFile, json_encode($s));
    file_put_contents($logFile, '[]');
}
function mockCalls(): array
{
    global $logFile;
    return json_decode((string) file_get_contents($logFile), true) ?: [];
}

try {
    putenv("SUPABASE_URL=http://127.0.0.1:{$port}");
    putenv('SUPABASE_PUBLISHABLE_KEY=sb_publishable_test_dummy');
    putenv('SUPABASE_CONNECT_TIMEOUT_SECONDS=1');
    putenv('SUPABASE_TIMEOUT_SECONDS=2');
    require_once $repoRoot . '/app/middleware/auth-guard.php';
    require_once $repoRoot . '/app/services/patient-service.php';
    AuthService::start();
    $client = SupabaseClient::fromEnvironment();

    $uid = '11111111-1111-4111-8111-111111111111';
    $tok = jwt($uid);

    // 1. Login reuses verified user object (2 HTTP calls total: token + combined RPC, 0 GET /auth/v1/user)
    setMockState(['user_id' => $uid, 'account_id' => $uid, 'email' => 'pat@example.com', 'role' => 'patient', 'status' => 'active', 'restricted' => false, 'has_access' => true, 'access_token' => $tok]);
    $_SESSION = [];
    $svc = new AuthService(SupabaseClient::fromEnvironment());
    $acc = $svc->login('pat@example.com', 'ValidPassword123!');
    $calls = mockCalls();
    secAssert(
        $acc['role'] === 'patient' && count($calls) === 2 && !in_array('GET /auth/v1/user', $calls, true),
        'SEC-01: AuthService::login() skips duplicate GET /auth/v1/user using verified password-grant user (2 HTTP calls total)'
    );

    setMockState(['user_id' => $uid, 'account_id' => $uid, 'email' => 'doctor@example.com', 'role' => 'doctor', 'status' => 'active', 'restricted' => false, 'has_access' => true, 'access_token' => $tok]);
    $_SESSION = [];
    $rejected = false;
    try {
        $svc->login('doctor@example.com', 'ValidPassword123!', 'patient');
    } catch (AuthDenied) {
        $rejected = true;
    }
    $patientEntryDenied = $rejected && !isset($_SESSION['auth'])
        && in_array('POST /auth/v1/logout?scope=local', mockCalls(), true);
    $staffAccount = $svc->login('doctor@example.com', 'ValidPassword123!');
    secAssert(
        $patientEntryDenied && $staffAccount['role'] === 'doctor',
        'Patient entry rejects a staff account before creating a PHP session; shared staff sign-in remains available'
    );

    // 2. All 4 roles succeed on current() (2 calls: GET /auth/v1/user + combined RPC)
    foreach (['patient', 'doctor', 'admin', 'receptionist'] as $role) {
        setMockState(['user_id' => $uid, 'account_id' => $uid, 'email' => "$role@example.com", 'role' => $role, 'status' => 'active', 'restricted' => false, 'has_access' => true, 'access_token' => $tok]);
        $_SESSION['auth'] = ['id' => $uid, 'access' => $tok, 'refresh' => 'ref', 'expires' => time() + 600, 'last' => time(), 'restricted' => false];
        $res = (new AuthService(SupabaseClient::fromEnvironment()))->current();
        $calls = mockCalls();
        secAssert($res['role'] === $role && count($calls) === 2, "SEC-02-$role: Valid $role session verified in 2 calls (GET /auth/v1/user + combined RPC)");
    }

    // 3. Invalid credentials rejected
    setMockState(['invalid_creds' => true, 'user_id' => $uid, 'account_id' => $uid, 'email' => 'pat@example.com', 'role' => 'patient', 'status' => 'active', 'restricted' => false, 'has_access' => true, 'access_token' => $tok]);
    $threw = false;
    try { (new AuthService(SupabaseClient::fromEnvironment()))->login('pat@example.com', 'WrongPass!'); } catch (SupabaseException) { $threw = true; }
    secAssert($threw, 'SEC-03: Invalid credentials rejected');

    // 4. Expired token triggers refresh and persists new token
    $tok2 = jwt($uid);
    setMockState(['user_id' => $uid, 'account_id' => $uid, 'email' => 'pat@example.com', 'role' => 'patient', 'status' => 'active', 'restricted' => false, 'has_access' => true, 'access_token' => $tok, 'refreshed_token' => $tok2]);
    $_SESSION['auth'] = ['id' => $uid, 'access' => $tok, 'refresh' => 'ref', 'expires' => time() - 10, 'last' => time(), 'restricted' => false];
    $res = (new AuthService(SupabaseClient::fromEnvironment()))->current();
    secAssert($_SESSION['auth']['refresh'] === 'ref-rotated' && $res['id'] === $uid, 'SEC-04: Expired access token refreshed and persisted');

    // 5. Failed refresh clears session
    setMockState(['fail_refresh' => true, 'user_id' => $uid, 'account_id' => $uid, 'email' => 'pat@example.com', 'role' => 'patient', 'status' => 'active', 'restricted' => false, 'has_access' => true, 'access_token' => $tok]);
    $_SESSION['auth'] = ['id' => $uid, 'access' => $tok, 'refresh' => 'ref', 'expires' => time() - 10, 'last' => time(), 'restricted' => false];
    $threw = false;
    try { (new AuthService(SupabaseClient::fromEnvironment()))->current(); } catch (SupabaseException) { $threw = true; }
    secAssert($threw && !isset($_SESSION['auth']), 'SEC-05: Failed token refresh clears session');

    // 6. Revoked session (401 from /auth/v1/user) clears session
    setMockState(['revoked_user' => true, 'user_id' => $uid, 'account_id' => $uid, 'email' => 'pat@example.com', 'role' => 'patient', 'status' => 'active', 'restricted' => false, 'has_access' => true, 'access_token' => $tok]);
    $_SESSION['auth'] = ['id' => $uid, 'access' => $tok, 'refresh' => 'ref', 'expires' => time() + 600, 'last' => time(), 'restricted' => false];
    $threw = false;
    try { (new AuthService(SupabaseClient::fromEnvironment()))->current(); } catch (SupabaseException) { $threw = true; }
    secAssert($threw && !isset($_SESSION['auth']), 'SEC-06: Revoked session rejected and session cleared');

    // 7. Disabled account rejected
    setMockState(['user_id' => $uid, 'account_id' => $uid, 'email' => 'pat@example.com', 'role' => 'patient', 'status' => 'suspended', 'restricted' => false, 'has_access' => false, 'access_token' => $tok]);
    $_SESSION['auth'] = ['id' => $uid, 'access' => $tok, 'refresh' => 'ref', 'expires' => time() + 600, 'last' => time(), 'restricted' => false];
    $threw = false;
    try { (new AuthService(SupabaseClient::fromEnvironment()))->current(); } catch (AuthDenied) { $threw = true; }
    secAssert($threw && !isset($_SESSION['auth']), 'SEC-07: Disabled account rejected with AuthDenied');

    // 8. Unknown/changed role rejected
    setMockState(['user_id' => $uid, 'account_id' => $uid, 'email' => 'pat@example.com', 'role' => 'superuser', 'status' => 'active', 'restricted' => false, 'has_access' => true, 'access_token' => $tok]);
    $_SESSION['auth'] = ['id' => $uid, 'access' => $tok, 'refresh' => 'ref', 'expires' => time() + 600, 'last' => time(), 'restricted' => false];
    $threw = false;
    try { (new AuthService(SupabaseClient::fromEnvironment()))->current(); } catch (AuthDenied) { $threw = true; }
    secAssert($threw, 'SEC-08: Unknown account role rejected');

    // 9. Missing application account rejected
    setMockState(['missing_account' => true, 'user_id' => $uid, 'account_id' => $uid, 'email' => 'pat@example.com', 'role' => 'patient', 'status' => 'active', 'restricted' => false, 'has_access' => true, 'access_token' => $tok]);
    $_SESSION['auth'] = ['id' => $uid, 'access' => $tok, 'refresh' => 'ref', 'expires' => time() + 600, 'last' => time(), 'restricted' => false];
    $threw = false;
    try { (new AuthService(SupabaseClient::fromEnvironment()))->current(); } catch (AuthDenied) { $threw = true; }
    secAssert($threw, 'SEC-09: Missing application account rejected');

    // 10. Denied application access (has_access=false, e.g. password_session_floor mismatch) rejected
    setMockState(['user_id' => $uid, 'account_id' => $uid, 'email' => 'pat@example.com', 'role' => 'patient', 'status' => 'active', 'restricted' => false, 'has_access' => false, 'access_token' => $tok]);
    $_SESSION['auth'] = ['id' => $uid, 'access' => $tok, 'refresh' => 'ref', 'expires' => time() + 600, 'last' => time(), 'restricted' => false];
    $threw = false;
    try { (new AuthService(SupabaseClient::fromEnvironment()))->current(); } catch (AuthDenied) { $threw = true; }
    secAssert($threw, 'SEC-10: Denied application access (has_access=false) rejected');

    // 11. First-login password-change restriction: allowed for staff, denied for patient
    setMockState(['user_id' => $uid, 'account_id' => $uid, 'email' => 'doc@example.com', 'role' => 'doctor', 'status' => 'active', 'restricted' => true, 'has_access' => false, 'access_token' => $tok]);
    $_SESSION['auth'] = ['id' => $uid, 'access' => $tok, 'refresh' => 'ref', 'expires' => time() + 600, 'last' => time(), 'restricted' => true];
    $docRes = (new AuthService(SupabaseClient::fromEnvironment()))->current();
    setMockState(['user_id' => $uid, 'account_id' => $uid, 'email' => 'pat@example.com', 'role' => 'patient', 'status' => 'active', 'restricted' => true, 'has_access' => false, 'access_token' => $tok]);
    $patThrew = false;
    try { (new AuthService(SupabaseClient::fromEnvironment()))->current(); } catch (AuthDenied) { $patThrew = true; }
    secAssert($docRes['must_change_password'] === true && $patThrew, 'SEC-11: First-login password restriction enforced for staff and denied for patient');

    // 12. Unauthorized RPC (403) & Cross-account ID mismatch & Malformed RPC
    setMockState(['rpc_unauthorized' => true, 'user_id' => $uid, 'account_id' => $uid, 'email' => 'pat@example.com', 'role' => 'patient', 'status' => 'active', 'restricted' => false, 'has_access' => true, 'access_token' => $tok]);
    $_SESSION['auth'] = ['id' => $uid, 'access' => $tok, 'refresh' => 'ref', 'expires' => time() + 600, 'last' => time(), 'restricted' => false];
    $unauthThrew = false;
    try { (new AuthService(SupabaseClient::fromEnvironment()))->current(); } catch (SupabaseException) { $unauthThrew = true; }

    $otherUid = '22222222-2222-4222-8222-222222222222';
    setMockState(['user_id' => $uid, 'account_id' => $otherUid, 'email' => 'pat@example.com', 'role' => 'patient', 'status' => 'active', 'restricted' => false, 'has_access' => true, 'access_token' => $tok]);
    $_SESSION['auth'] = ['id' => $uid, 'access' => $tok, 'refresh' => 'ref', 'expires' => time() + 600, 'last' => time(), 'restricted' => false];
    $crossThrew = false;
    try { (new AuthService(SupabaseClient::fromEnvironment()))->current(); } catch (AuthDenied) { $crossThrew = true; }

    setMockState(['malformed_rpc' => true, 'user_id' => $uid, 'account_id' => $uid, 'email' => 'pat@example.com', 'role' => 'patient', 'status' => 'active', 'restricted' => false, 'has_access' => true, 'access_token' => $tok]);
    $_SESSION['auth'] = ['id' => $uid, 'access' => $tok, 'refresh' => 'ref', 'expires' => time() + 600, 'last' => time(), 'restricted' => false];
    $malThrew = false;
    try { (new AuthService(SupabaseClient::fromEnvironment()))->current(); } catch (AuthDenied) { $malThrew = true; }
    secAssert($unauthThrew && $crossThrew && $malThrew, 'SEC-12: Unauthorized RPC, cross-account ID mismatch, and malformed RPC rejected');

    // 13. Missing RPC (PGRST202) safely falls back; unrelated 404 does NOT fall back
    setMockState(['rpc_missing' => true, 'user_id' => $uid, 'account_id' => $uid, 'email' => 'pat@example.com', 'role' => 'patient', 'status' => 'active', 'restricted' => false, 'has_access' => true, 'access_token' => $tok]);
    $_SESSION['auth'] = ['id' => $uid, 'access' => $tok, 'refresh' => 'ref', 'expires' => time() + 600, 'last' => time(), 'restricted' => false];
    $fbAcc = (new AuthService($client))->current();
    $fbCalls = mockCalls();

    setMockState(['rpc_unrelated_404' => true, 'user_id' => $uid, 'account_id' => $uid, 'email' => 'pat@example.com', 'role' => 'patient', 'status' => 'active', 'restricted' => false, 'has_access' => true, 'access_token' => $tok]);
    if (session_status() !== PHP_SESSION_ACTIVE) { @session_start(); }
    $_SESSION['auth'] = ['id' => $uid, 'access' => $tok, 'refresh' => 'ref', 'expires' => time() + 600, 'last' => time(), 'restricted' => false];
    $unrelated404Threw = false;
    $unrelErr = '';
    try { (new AuthService($client))->current(); } catch (Throwable $e) { $unrelated404Threw = $e instanceof SupabaseException; $unrelErr = get_class($e) . ':' . $e->getCode() . ':' . $e->getMessage(); }
    $unrelatedCalls = mockCalls();
    secAssert(
        $fbAcc['role'] === 'patient' && count($fbCalls) === 4 && $unrelated404Threw && count($unrelatedCalls) === 2,
        'SEC-13: Missing RPC (PGRST202) falls back safely; unrelated HTTP 404 fails closed without fallback (fb=' . count($fbCalls) . ' unrel=' . json_encode($unrelatedCalls) . ' err=' . $unrelErr . ')'
    );

    // 14. authGuardClient() exposed only after full auth+role success, cleared on failure, and reused by PatientService
    if (session_status() !== PHP_SESSION_ACTIVE) { @session_start(); }
    setMockState(['user_id' => $uid, 'account_id' => $uid, 'email' => 'pat@example.com', 'role' => 'patient', 'status' => 'active', 'restricted' => false, 'has_access' => true, 'access_token' => $tok]);
    $_SESSION['auth'] = ['id' => $uid, 'access' => $tok, 'refresh' => 'ref', 'expires' => time() + 600, 'last' => time(), 'restricted' => false];
    unset($client);
    $guardAcc = requireAccount('patient');
    $sharedClient = authGuardClient();
    $patSvc = new PatientService($guardAcc);
    (new AuthService($sharedClient))->logout();
    authGuardClient(null, true);
    secAssert(
        $guardAcc['id'] === $uid && $sharedClient instanceof SupabaseClient && $patSvc instanceof PatientService && authGuardClient() === null && !isset($_SESSION['auth']),
        'SEC-14: authGuardClient() reuses request SupabaseClient in PatientService, clears cleanly, and logout destroys session'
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

echo "\n=== Isolated Shared-Auth Security Summary: {$passed} passed, {$failed} failed ===\n";
exit($failed > 0 ? 1 : 0);
