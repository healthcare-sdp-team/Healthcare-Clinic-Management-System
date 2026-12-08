<?php

declare(strict_types=1);
ob_start();

require_once __DIR__ . '/../app/services/auth-service.php';

$passed = 0;
$failed = 0;
$warnings = [];

set_error_handler(static function (int $severity, string $message, string $file, int $line) use (&$warnings): bool {
    $warnings[] = "[$severity] $message in $file:$line";
    return true;
});

function f02Assert(string $name, bool $condition): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "PASS: $name\n";
    } else {
        $failed++;
        echo "FAIL: $name\n";
    }
}

// 1-3: Direct PHP session clear lifecycle (no session, active once, repeated clear)
AuthService::clear();
f02Assert('AUTH-F02-01 Clear without active PHP session produces zero warnings', $warnings === [] && $_SESSION === []);

session_id('f02test' . bin2hex(random_bytes(4)));
@session_start();
$_SESSION['auth'] = ['id' => '00000000-0000-4000-8000-000000000001', 'last' => time(), 'expires' => time() + 600, 'access' => 'tok', 'refresh' => 'ref'];
$_SESSION['csrf'] = 'csrf-token-123';
AuthService::clear();
f02Assert('AUTH-F02-02 Active session cleared once without warnings', $warnings === [] && $_SESSION === [] && session_status() === PHP_SESSION_NONE);

AuthService::clear();
f02Assert('AUTH-F02-03 Repeated clear on already-cleared session produces zero warnings', $warnings === [] && $_SESSION === [] && session_status() === PHP_SESSION_NONE);

// 4: Repeated current() when idle/missing session calls clear() twice without warning
@session_start();
$_SESSION['auth'] = ['id' => '00000000-0000-4000-8000-000000000001', 'last' => time() - 3600, 'expires' => time() + 600, 'access' => 'tok', 'refresh' => 'ref'];
putenv('SUPABASE_URL=http://127.0.0.1:18171');
putenv('SUPABASE_PUBLISHABLE_KEY=sb_publishable_test_key_0000000000000000');
$client = SupabaseClient::fromEnvironment();
$auth = new AuthService($client);
$threw1 = false;
$threw2 = false;
try { $auth->current(); } catch (AuthDenied) { $threw1 = true; }
try { $auth->current(); } catch (AuthDenied) { $threw2 = true; }
f02Assert('AUTH-F02-04 Repeated expired/idle guard execution throws AuthDenied without warnings', $threw1 && $threw2 && $warnings === []);

// 5-18: Loopback HTTP tests against mock-supabase-router + public routes (4-role login/logout, CSRF, protected routes, wrong-role, inactive, revoked, expired, first-login)
$tmpDir = sys_get_temp_dir() . '/m11_4f_f02_' . getmypid();
@mkdir($tmpDir, 0777, true);
$mockPort = 18171;
$appPort = 18172;
$repoRoot = realpath(__DIR__ . '/..');

$mockRouter = $tmpDir . '/mock_supabase.php';
$mockStateFile = $tmpDir . '/mock_state.json';
file_put_contents($mockStateFile, json_encode([
    'role' => 'patient',
    'status' => 'active',
    'must_change_password' => false,
    'has_access' => true,
    'revoked' => false,
    'expired' => false,
]));

$mockCode = <<<'PHP'
<?php
$state = json_decode((string) file_get_contents(getenv('F02_STATE_FILE')), true) ?: [];
$uri = $_SERVER['REQUEST_URI'] ?? '';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
header('Content-Type: application/json');

if ($uri === '/auth/v1/token?grant_type=password') {
    $body = json_decode((string) file_get_contents('php://input'), true) ?: [];
    $email = $body['email'] ?? '';
    $role = match (true) {
        str_starts_with($email, 'doctor') => 'doctor',
        str_starts_with($email, 'admin') => 'admin',
        str_starts_with($email, 'recep') => 'receptionist',
        default => 'patient',
    };
    $id = '11111111-1111-4111-8111-111111111111';
    $jwt = 'eyJhbGciOiJIUzI1NiJ9.' . rtrim(strtr(base64_encode(json_encode(['sub' => $id, 'role' => 'authenticated', 'app_role' => $role])), '+/', '-_'), '=') . '.sig';
    echo json_encode([
        'access_token' => $jwt,
        'refresh_token' => 'ref-' . $role,
        'expires_in' => 3600,
        'user' => ['id' => $id, 'email' => $email],
    ]);
    exit;
}
if ($uri === '/auth/v1/user') {
    if (!empty($state['revoked']) || !empty($state['expired'])) {
        http_response_code(401);
        echo json_encode(['error' => 'invalid_jwt']);
        exit;
    }
    $auth = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    $parts = explode('.', str_replace('Bearer ', '', $auth));
    $claims = isset($parts[1]) ? (json_decode((string) base64_decode(strtr($parts[1], '-_', '+/')), true) ?: []) : [];
    $role = $claims['app_role'] ?? 'patient';
    echo json_encode(['id' => '11111111-1111-4111-8111-111111111111', 'email' => $role . '@example.test']);
    exit;
}
if ($uri === '/rest/v1/rpc/get_authenticated_account_access') {
    $auth = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    $parts = explode('.', str_replace('Bearer ', '', $auth));
    $claims = isset($parts[1]) ? (json_decode((string) base64_decode(strtr($parts[1], '-_', '+/')), true) ?: []) : [];
    $role = $claims['app_role'] ?? 'patient';
    echo json_encode([[
        'id' => '11111111-1111-4111-8111-111111111111',
        'role' => $state['force_role'] ?? $role,
        'status' => $state['status'] ?? 'active',
        'must_change_password' => (bool) ($state['must_change_password'] ?? false),
        'has_access' => (bool) ($state['has_access'] ?? true),
    ]]);
    exit;
}
if ($uri === '/auth/v1/logout') {
    http_response_code(204);
    exit;
}
echo json_encode([]);
PHP;
file_put_contents($mockRouter, $mockCode);

$appRouter = $tmpDir . '/app_probe.php';
$appCode = <<<'PHP'
<?php
require_once getenv('F02_REPO_ROOT') . '/app/services/auth-service.php';

AuthService::start();
$client = SupabaseClient::fromEnvironment();
$auth = new AuthService($client);
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

if ($path === '/login') {
    $email = $_POST['email'] ?? 'patient@example.test';
    $account = $auth->login($email, 'Password123!');
    echo json_encode(['ok' => true, 'role' => $account['role'], 'csrf' => AuthService::csrf(), 'dest' => AuthService::destination($account)]);
    exit;
}
if ($path === '/logout') {
    AuthService::verifyCsrf();
    $auth->logout();
    $auth->logout(); // explicit double clear path
    echo json_encode(['logged_out' => true]);
    exit;
}
if ($path === '/protected-patient') {
    try {
        $acc = $auth->current();
        if ($acc['role'] !== 'patient') { http_response_code(403); echo 'FORBIDDEN'; exit; }
        echo json_encode(['ok' => true, 'role' => $acc['role']]);
    } catch (AuthDenied) {
        http_response_code(401);
        echo 'UNAUTHENTICATED';
    }
    exit;
}
echo 'READY';
PHP;
file_put_contents($appRouter, $appCode);

$php = PHP_BINARY;
$env = [
    'PATH' => getenv('PATH') ?: '',
    'SystemRoot' => getenv('SystemRoot') ?: 'C:\\Windows',
    'TEMP' => $tmpDir,
    'TMP' => $tmpDir,
    'F02_STATE_FILE' => $mockStateFile,
    'F02_REPO_ROOT' => $repoRoot,
    'F02_MOCK_URL' => "http://127.0.0.1:$mockPort",
    'SUPABASE_URL' => "http://127.0.0.1:$mockPort",
    'SUPABASE_PUBLISHABLE_KEY' => 'sb_publishable_test_key_0000000000000000',
];

$desc = [0 => ['pipe', 'r'], 1 => ['file', "$tmpDir/server.log", 'a'], 2 => ['file', "$tmpDir/server.err", 'a']];
$pMock = proc_open([$php, '-S', "127.0.0.1:$mockPort", $mockRouter], $desc, $pipes1, $tmpDir, $env);
$pApp = proc_open([$php, '-S', "127.0.0.1:$appPort", $appRouter], $desc, $pipes2, $tmpDir, $env);

$ready = false;
for ($i = 0; $i < 30; $i++) {
    $c = @file_get_contents("http://127.0.0.1:$appPort/");
    if ($c === 'READY') { $ready = true; break; }
    usleep(100000);
}
f02Assert('AUTH-F02-05 Loopback mock and auth probe servers started', $ready);

function httpReq(string $url, string $method = 'GET', array $post = [], string $cookie = ''): array
{
    $opts = [
        'http' => [
            'method' => $method,
            'ignore_errors' => true,
            'header' => ($cookie !== '' ? "Cookie: $cookie\r\n" : '')
                . ($method === 'POST' ? "Content-Type: application/x-www-form-urlencoded\r\n" : ''),
            'content' => $method === 'POST' ? http_build_query($post) : '',
        ],
    ];
    $ctx = stream_context_create($opts);
    $body = (string) @file_get_contents($url, false, $ctx);
    $headers = $http_response_header ?? [];
    $status = 0;
    $cookies = [];
    foreach ($headers as $h) {
        if (preg_match('#^HTTP/\S+\s+(\d+)#', $h, $m)) { $status = (int) $m[1]; }
        if (stripos($h, 'Set-Cookie:') === 0) { $cookies[] = trim(substr($h, 11)); }
    }
    return ['status' => $status, 'body' => $body, 'cookies' => $cookies];
}

// Signed-out protected route
$r0 = httpReq("http://127.0.0.1:$appPort/protected-patient");
f02Assert('AUTH-F02-06 Signed-out protected route denied (401)', $r0['status'] === 401);

// 4-role login + logout + cookie invalidation + post-logout protected route
foreach (['patient', 'doctor', 'admin', 'receptionist'] as $role) {
    $email = ($role === 'receptionist' ? 'recep' : $role) . '@example.test';
    $login = httpReq("http://127.0.0.1:$appPort/login", 'POST', ['email' => $email]);
    $data = json_decode($login['body'], true) ?: [];
    $cookieHdr = '';
    foreach ($login['cookies'] as $sc) {
        if (preg_match('/clinic_session=([^;]+)/', $sc, $m)) {
            $cookieHdr = 'clinic_session=' . $m[1];
        }
    }
    f02Assert("AUTH-F02-07-$role Login succeeds with session cookie", $login['status'] === 200 && ($data['role'] ?? '') === $role && $cookieHdr !== '');

    // Wrong-role check for non-patient roles
    if ($role !== 'patient') {
        $wrong = httpReq("http://127.0.0.1:$appPort/protected-patient", 'GET', [], $cookieHdr);
        f02Assert("AUTH-F02-08-$role Wrong-role access to patient route denied (403)", $wrong['status'] === 403);
    }

    // Bad CSRF rejected
    $badCsrf = httpReq("http://127.0.0.1:$appPort/logout", 'POST', ['csrf' => 'invalid'], $cookieHdr);
    f02Assert("AUTH-F02-09-$role Invalid CSRF on logout rejected (403)", $badCsrf['status'] === 403);

    // Valid CSRF logout (invokes double logout/clear)
    $logout = httpReq("http://127.0.0.1:$appPort/logout", 'POST', ['csrf' => $data['csrf'] ?? ''], $cookieHdr);
    $expiredSet = false;
    foreach ($logout['cookies'] as $sc) {
        if (str_contains($sc, 'clinic_session=deleted') || str_contains($sc, 'Max-Age=0')) { $expiredSet = true; }
    }
    f02Assert("AUTH-F02-10-$role Logout clears session & invalidates cookie without error", $logout['status'] === 200 && $expiredSet);

    // Post-logout protected route denied
    $after = httpReq("http://127.0.0.1:$appPort/protected-patient", 'GET', [], $cookieHdr);
    f02Assert("AUTH-F02-11-$role Post-logout protected route denied (401)", $after['status'] === 401);
}

// Inactive, revoked, expired, first-login checks
$loginP = httpReq("http://127.0.0.1:$appPort/login", 'POST', ['email' => 'patient@example.test']);
$cookieP = '';
foreach ($loginP['cookies'] as $sc) {
    if (preg_match('/clinic_session=([^;]+)/', $sc, $m)) { $cookieP = 'clinic_session=' . $m[1]; }
}

file_put_contents($mockStateFile, json_encode(['status' => 'inactive', 'has_access' => true]));
$rInactive = httpReq("http://127.0.0.1:$appPort/protected-patient", 'GET', [], $cookieP);
f02Assert('AUTH-F02-12 Inactive account denied and cleared (401)', $rInactive['status'] === 401);

$loginP2 = httpReq("http://127.0.0.1:$appPort/login", 'POST', ['email' => 'patient@example.test']);
$cookieP2 = '';
foreach ($loginP2['cookies'] as $sc) {
    if (preg_match('/clinic_session=([^;]+)/', $sc, $m)) { $cookieP2 = 'clinic_session=' . $m[1]; }
}
file_put_contents($mockStateFile, json_encode(['status' => 'active', 'revoked' => true]));
$rRevoked = httpReq("http://127.0.0.1:$appPort/protected-patient", 'GET', [], $cookieP2);
f02Assert('AUTH-F02-13 Revoked/expired JWT session denied and cleared (401)', $rRevoked['status'] === 401);

// Staff first-login destination check
file_put_contents($mockStateFile, json_encode(['status' => 'active', 'must_change_password' => true, 'has_access' => false]));
$loginDoc = httpReq("http://127.0.0.1:$appPort/login", 'POST', ['email' => 'doctor@example.test']);
$docData = json_decode($loginDoc['body'], true) ?: [];
f02Assert('AUTH-F02-14 Staff first-login routes to /auth/password-required.php', ($docData['dest'] ?? '') === AuthService::RESTRICTED);

// Verify server error log has zero PHP warnings from AuthService::clear()
$errLog = (string) @file_get_contents("$tmpDir/server.err");
f02Assert('AUTH-F02-15 Server stderr contains zero session_destroy warnings', !str_contains($errLog, 'session_destroy()') && !str_contains($errLog, 'PHP Warning'));

if (is_resource($pApp)) { proc_terminate($pApp); proc_close($pApp); }
if (is_resource($pMock)) { proc_terminate($pMock); proc_close($pMock); }

echo "\nF-02 Auth Clear Regression Summary: $passed passed, $failed failed\n";
exit($failed > 0 ? 1 : 0);
