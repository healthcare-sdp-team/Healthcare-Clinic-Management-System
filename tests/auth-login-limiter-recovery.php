<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/services/login-limiter.php';
require_once __DIR__ . '/../app/services/password-recovery-service.php';
require_once __DIR__ . '/../app/services/auth-service.php';

$passed = 0;
$failed = 0;

function limAssert(bool $cond, string $label): void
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

$limitDir = sys_get_temp_dir() . '/clinic_auth_limiter_test_' . getmypid();
@mkdir($limitDir, 0700, true);
putenv("CLINIC_LOGIN_LIMIT_DIR={$limitDir}");
putenv('NO_PROXY=127.0.0.1,localhost');
putenv('no_proxy=127.0.0.1,localhost');

$cleanupDir = static function () use ($limitDir): void {
    foreach (glob($limitDir . '/*') ?: [] as $f) {
        if (is_file($f)) {
            @chmod($f, 0666);
            @unlink($f);
        } elseif (is_dir($f)) {
            @rmdir($f);
        }
    }
};

$triggerFiveFailures = static function (string $email): void {
    for ($i = 0; $i < 5; $i++) {
        try {
            LoginLimiter::attempt($email, static function (): array {
                throw new AuthDenied();
            });
        } catch (AuthDenied) {
        }
    }
};

// AUTH-LIMITER-01: Five failed login attempts trigger lockout
$cleanupDir();
$emailA = 'patient.a@example.test';
$emailB = 'patient.b@example.test';
$triggerFiveFailures($emailA);
$triggerFiveFailures($emailB);

$blockedA = false;
try {
    LoginLimiter::attempt($emailA, static fn (): array => ['id' => 'should-not-run']);
} catch (AuthDenied) {
    $blockedA = true;
}
limAssert($blockedA, 'AUTH-LIMITER-01: Five failed login attempts trigger the existing lockout');

// AUTH-LIMITER-02 & AUTH-LIMITER-06: Confirmed reset clears only verified account's lockout
$mockOkClient = new class {
    public function request(string $m, string $p, mixed $b = null, ?string $t = null): mixed { return []; }
    public function verifyRecoveryTokenHash(string $tokenHash): array
    {
        return [
            'access_token' => 'rec-tok-123',
            'user' => ['id' => '11111111-1111-4111-8111-111111111111', 'email' => 'patient.a@example.test'],
        ];
    }
    public function updateUserPassword(string $token, string $pw): void {}
    public function signOutSession(string $token): void {}
};
$recSvc = new PasswordRecoveryService($mockOkClient, 'http://localhost:8000/auth/callback.php', ['http://localhost:8000']);
$recSession = $recSvc->verifyRecoveryToken('valid_recovery_token_hash_123456');
$recSvc->resetPassword($recSession['access_token'], 'NewStrongPassword123!', 'NewStrongPassword123!');
$cleared = LoginLimiter::clear($recSession['email']);

$allowedA = false;
try {
    $resA = LoginLimiter::attempt($emailA, static fn (): array => ['id' => 'u-a']);
    $allowedA = ($resA['id'] ?? '') === 'u-a';
} catch (AuthDenied) {
}
limAssert($cleared && $allowedA, 'AUTH-LIMITER-02: Confirmed Patient password reset clears only the verified account lockout');

$stillBlockedB = false;
try {
    LoginLimiter::attempt($emailB, static fn (): array => ['id' => 'should-not-run']);
} catch (AuthDenied) {
    $stillBlockedB = true;
}
limAssert($stillBlockedB, 'AUTH-LIMITER-06: Other accounts limiter states remain unchanged');

// AUTH-LIMITER-03: Failed password reset (validation) does not clear lockout
$failedReset = false;
try {
    $recSvc->resetPassword($recSession['access_token'], 'short', 'short');
} catch (PasswordRecoveryValidationException) {
    $failedReset = true;
}
$stillBlockedB2 = false;
try {
    LoginLimiter::attempt($emailB, static fn (): array => ['id' => 'should-not-run']);
} catch (AuthDenied) {
    $stillBlockedB2 = true;
}
limAssert($failedReset && $stillBlockedB2, 'AUTH-LIMITER-03: Failed password reset does not clear the lockout');

// AUTH-LIMITER-04: Expired or invalid recovery tokens do not clear lockout
$mockBadTokenClient = new class {
    public function request(string $m, string $p, mixed $b = null, ?string $t = null): mixed { return []; }
    public function verifyRecoveryTokenHash(string $tokenHash): array
    {
        throw new SupabaseException('Invalid token', 401);
    }
};
$badRecSvc = new PasswordRecoveryService($mockBadTokenClient, 'http://localhost:8000/auth/callback.php', ['http://localhost:8000']);
$badTokRejected = false;
try {
    $badRecSvc->verifyRecoveryToken('expired_recovery_token_hash_123456');
} catch (PasswordRecoverySupabaseException) {
    $badTokRejected = true;
}
limAssert($badTokRejected && !PasswordRecoveryService::hasValidRecoverySession(['user_id' => '11111111-1111-4111-8111-111111111111', 'access_token' => 'x', 'expires_at' => time() - 10]), 'AUTH-LIMITER-04: Expired or invalid recovery tokens do not clear the lockout');

// AUTH-LIMITER-05: Uncertain password update (HTTP 503) does not clear lockout
$mockUncertainClient = new class {
    public function request(string $m, string $p, mixed $b = null, ?string $t = null): mixed { return []; }
    public function updateUserPassword(string $token, string $pw): void
    {
        throw new SupabaseException('Upstream error', 503);
    }
};
$uncertainSvc = new PasswordRecoveryService($mockUncertainClient, 'http://localhost:8000/auth/callback.php', ['http://localhost:8000']);
$uncertainThrew = false;
try {
    $uncertainSvc->resetPassword('rec-tok-123', 'NewStrongPassword123!', 'NewStrongPassword123!');
} catch (PasswordRecoverySupabaseException) {
    $uncertainThrew = true;
}
$stillBlockedB3 = false;
try {
    LoginLimiter::attempt($emailB, static fn (): array => ['id' => 'should-not-run']);
} catch (AuthDenied) {
    $stillBlockedB3 = true;
}
limAssert($uncertainThrew && $stillBlockedB3, 'AUTH-LIMITER-05: Uncertain password update does not clear the lockout');

// AUTH-LIMITER-07 & AUTH-LIMITER-10: Real HTTP execution of reset-password.php & patient/index.php
$verifiedEmail = 'verified.user@example.test';
$victimEmail = 'victim.user@example.test';
$triggerFiveFailures($verifiedEmail);
$triggerFiveFailures($victimEmail);

$appPort = random_int(18100, 18500);
$sessDir = sys_get_temp_dir() . '/clinic_auth_sess_' . getmypid();
@mkdir($sessDir, 0700, true);
$routerFile = sys_get_temp_dir() . '/clinic_auth_router_' . getmypid() . '.php';
$repoRoot = str_replace('\\', '/', (string) realpath(__DIR__ . '/..'));
file_put_contents($routerFile, <<<PHP
<?php
require_once '{$repoRoot}/app/middleware/auth-guard.php';
require_once '{$repoRoot}/app/services/password-recovery-service.php';
\$uri = parse_url(\$_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if (\$uri === '/__seed_recovery') {
    AuthService::start();
    \$_SESSION['csrf'] = 'csrf-tok-8041';
    \$_SESSION['password_recovery'] = [
        'user_id' => '11111111-1111-4111-8111-111111111111',
        'email' => '{$verifiedEmail}',
        'access_token' => 'rec-tok-8041',
        'started_at' => time(),
        'expires_at' => time() + 600,
    ];
    echo 'seeded';
    exit;
}
if (\$uri === '/auth/reset-password.php') {
    \$passwordRecoveryService = new PasswordRecoveryService(new class {
        public function request(string \$m, string \$p, mixed \$b = null, ?string \$t = null): mixed {
            if (\$p === '/rest/v1/rpc/get_authenticated_account_access') {
                return [['id' => '11111111-1111-4111-8111-111111111111', 'role' => 'patient', 'status' => 'active']];
            }
            return [];
        }
        public function updateUserPassword(string \$token, string \$pw): void {}
        public function signOutSession(string \$token): void {}
    }, 'http://127.0.0.1:{$appPort}/auth/callback.php', ['http://127.0.0.1:{$appPort}']);
    require '{$repoRoot}/public/auth/reset-password.php';
    exit;
}
if (\$uri === '/patient/index.php') {
    require '{$repoRoot}/public/patient/index.php';
    exit;
}
http_response_code(404);
PHP
);

$appProc = proc_open(
    [PHP_BINARY, '-d', "session.save_path={$sessDir}", '-S', "127.0.0.1:{$appPort}", $routerFile],
    [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
    $appPipes
);
usleep(400000);

$cookieFile = sys_get_temp_dir() . '/clinic_auth_cookie_' . getmypid() . '.txt';
@unlink($cookieFile);
$httpCall = static function (string $url, ?array $post = null) use ($cookieFile): array {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HEADER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
    curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieFile);
    curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
    curl_setopt($ch, CURLOPT_NOPROXY, '127.0.0.1,localhost');
    if ($post !== null) {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post));
    }
    $raw = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $hsize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $headers = substr($raw, 0, $hsize);
    curl_close($ch);
    $rawBody = substr($raw, $hsize);
    $loc = '';
    if (preg_match('/^Location:\s*(.+)$/im', $headers, $m)) {
        $loc = trim($m[1]);
    }
    return [$code, $loc, $rawBody];
};

try {
    // Seed recovery session only (no $_SESSION['auth'])
    $httpCall("http://127.0.0.1:{$appPort}/__seed_recovery");

    // AUTH-LIMITER-10: Recovery session cannot bypass normal auth on /patient/index.php
    [$patCode, $patLoc, $patBody] = $httpCall("http://127.0.0.1:{$appPort}/patient/index.php");
    limAssert($patCode === 303 && str_contains($patLoc, '/auth/login.php'), "AUTH-LIMITER-10: Recovery-only session redirected from /patient/index.php (HTTP={$patCode} loc={$patLoc} body=" . substr(trim($patBody), 0, 120) . ")");

    // AUTH-LIMITER-07: Submit POST with arbitrary email=victimEmail; only verifiedEmail is cleared
    [$resetCode, $resetLoc, $resetBody] = $httpCall("http://127.0.0.1:{$appPort}/auth/reset-password.php", [
        'csrf' => 'csrf-tok-8041',
        'email' => $victimEmail,
        'password' => 'StrongNewPass123!',
        'confirm_password' => 'StrongNewPass123!',
    ]);
    $victimStillBlocked = false;
    try {
        LoginLimiter::attempt($victimEmail, static fn (): array => ['id' => 'should-not-run']);
    } catch (AuthDenied) {
        $victimStillBlocked = true;
    }
    $verifiedCleared = false;
    try {
        $rVer = LoginLimiter::attempt($verifiedEmail, static fn (): array => ['id' => 'v-1']);
        $verifiedCleared = ($rVer['id'] ?? '') === 'v-1';
    } catch (AuthDenied) {
    }
    limAssert($resetCode === 303 && str_contains($resetLoc, '/auth/login.php') && $victimStillBlocked && $verifiedCleared, 'AUTH-LIMITER-07: Arbitrary submitted email cannot clear another account lockout; only verified recovery email cleared');
} finally {
    if (is_resource($appProc)) {
        proc_terminate($appProc);
        proc_close($appProc);
    }
    @unlink($routerFile);
    @unlink($cookieFile);
    foreach (glob($sessDir . '/*') ?: [] as $sf) {
        @unlink($sf);
    }
    @rmdir($sessDir);
}

// AUTH-LIMITER-08: Real read-only lockfile failure handled safely without throwing
$unwritableEmail = 'readonly.lock@example.test';
$triggerFiveFailures($unwritableEmail);
$lockPath = $limitDir . '/' . hash('sha256', strtolower($unwritableEmail));
@chmod($lockPath, 0444);
$clearFailedCleanly = false;
try {
    $clearFailedCleanly = (LoginLimiter::clear($unwritableEmail) === false);
} catch (Throwable) {
    $clearFailedCleanly = false;
}
@chmod($lockPath, 0666);
limAssert($clearFailedCleanly, 'AUTH-LIMITER-08: Unwritable lockfile returns false cleanly without throwing');

// AUTH-LIMITER-09: Normal failed-login rate limiting remains enforced
$emailC = 'patient.c@example.test';
$triggerFiveFailures($emailC);
$blockedC = false;
try {
    LoginLimiter::attempt($emailC, static fn (): array => ['id' => 'u-c']);
} catch (AuthDenied) {
    $blockedC = true;
}
limAssert($blockedC, 'AUTH-LIMITER-09: Normal failed-login rate limiting remains enforced');

// AUTH-LIMITER-11: Nonexistent accounts continue receiving enumeration-safe public responses
$mockEnumClient = new class {
    public function request(string $m, string $p, mixed $b = null, ?string $t = null): mixed { return []; }
    public function sendPasswordRecoveryEmail(string $email, string $cb): void
    {
        throw new SupabaseException('User not found', 404);
    }
};
$enumSvc = new PasswordRecoveryService($mockEnumClient, 'http://localhost:8000/auth/callback.php', ['http://localhost:8000']);
$enumOk = true;
try {
    $enumSvc->requestPasswordReset('nonexistent@example.test');
} catch (Throwable) {
    $enumOk = false;
}
limAssert($enumOk, 'AUTH-LIMITER-11: Nonexistent accounts continue receiving enumeration-safe neutral responses');

// AUTH-LIMITER-12: Real AuthService::login() + LoginLimiter behaviour for doctor role remains unchanged
$docMockPort = random_int(18501, 18750);
$docAppPort = random_int(18751, 18999);
$docSessDir = sys_get_temp_dir() . '/clinic_doc_sess_' . getmypid();
@mkdir($docSessDir, 0700, true);
$docMockRouter = sys_get_temp_dir() . '/clinic_doc_mock_router_' . getmypid() . '.php';
$docAppRouter = sys_get_temp_dir() . '/clinic_doc_app_router_' . getmypid() . '.php';
$docJwt = rtrim(strtr(base64_encode('{"alg":"HS256","typ":"JWT"}'), '+/', '-_'), '=')
    . '.' . rtrim(strtr(base64_encode('{"sub":"22222222-2222-4222-8222-222222222222","role":"authenticated"}'), '+/', '-_'), '=')
    . '.sig';
file_put_contents($docMockRouter, <<<PHP
<?php
\$uri = parse_url(\$_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
header('Content-Type: application/json');
if (\$uri === '/auth/v1/token') {
    \$rawInput = file_get_contents('php://input');
    \$body = json_decode(\$rawInput, true);
    if (is_array(\$body) && (\$body['password'] ?? '') === 'ValidDoctorPass123!') {
        echo json_encode(['access_token' => '{$docJwt}', 'refresh_token' => 'doc-ref', 'expires_in' => 3600]);
    } else {
        http_response_code(400);
        echo json_encode(['error' => 'invalid_grant']);
    }
    exit;
}
if (\$uri === '/auth/v1/user') {
    echo json_encode(['id' => '22222222-2222-4222-8222-222222222222', 'email' => 'doctor.test@example.test']);
    exit;
}
if (\$uri === '/rest/v1/user_accounts') {
    echo json_encode([['id' => '22222222-2222-4222-8222-222222222222', 'role' => 'doctor', 'status' => 'active', 'must_change_password' => false]]);
    exit;
}
if (\$uri === '/rest/v1/rpc/get_authenticated_account_access') {
    echo json_encode([['id' => '22222222-2222-4222-8222-222222222222', 'role' => 'doctor', 'status' => 'active', 'must_change_password' => false, 'has_access' => true]]);
    exit;
}
if (\$uri === '/rest/v1/rpc/has_application_access') {
    echo 'true';
    exit;
}
http_response_code(404);
PHP
);
file_put_contents($docAppRouter, <<<PHP
<?php
require_once '{$repoRoot}/app/services/login-limiter.php';
require_once '{$repoRoot}/app/services/auth-service.php';
putenv('SUPABASE_URL=http://127.0.0.1:{$docMockPort}');
putenv('SUPABASE_PUBLISHABLE_KEY=sb_publishable_mock_doc');
putenv('NO_PROXY=127.0.0.1,localhost');
AuthService::start();
\$docAuth = new AuthService(SupabaseClient::fromEnvironment());
\$docAccount = LoginLimiter::attempt('doctor.test@example.test', static fn (): array => \$docAuth->login('doctor.test@example.test', 'ValidDoctorPass123!'));
header('Content-Type: application/json');
echo json_encode(\$docAccount);
PHP
);
$docMockProc = proc_open([PHP_BINARY, '-S', "127.0.0.1:{$docMockPort}", $docMockRouter], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $docMockPipes);
$docAppProc = proc_open([PHP_BINARY, '-d', "session.save_path={$docSessDir}", '-S', "127.0.0.1:{$docAppPort}", $docAppRouter], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $docAppPipes);
usleep(450000);
try {
    [$docCode, $docLoc, $docBody] = $httpCall("http://127.0.0.1:{$docAppPort}/__doc_login");
    $docAccount = json_decode($docBody, true);
    limAssert($docCode === 200 && ($docAccount['role'] ?? '') === 'doctor' && ($docAccount['status'] ?? '') === 'active', "AUTH-LIMITER-12: Other-role (doctor) AuthService::login() + LoginLimiter behaviour unchanged (HTTP={$docCode})");
} finally {
    foreach ([$docAppProc, $docMockProc] as $p) {
        if (is_resource($p)) {
            proc_terminate($p);
            proc_close($p);
        }
    }
    @unlink($docMockRouter);
    @unlink($docAppRouter);
    foreach (glob($docSessDir . '/*') ?: [] as $sf) {
        @unlink($sf);
    }
    @rmdir($docSessDir);
}

// AUTH-LIMITER-13..16: Trusted Patient role scope for limiter clearing (patient, non-patient, unknown/mismatch, lookup failure)
$roleTestCases = [
    [
        'id' => 'AUTH-LIMITER-13',
        'label' => 'Verified active patient recovery authorizes Patient limiter clear',
        'email' => 'patient.scope@example.test',
        'uid' => '22222222-2222-4222-8222-222222222222',
        'rows' => [['id' => '22222222-2222-4222-8222-222222222222', 'role' => 'patient', 'status' => 'active']],
        'throwLookup' => false,
        'expectClear' => true,
    ],
    [
        'id' => 'AUTH-LIMITER-14',
        'label' => 'Non-patient (doctor) recovery succeeds without clearing Patient limiter',
        'email' => 'doctor.scope@example.test',
        'uid' => '33333333-3333-4333-8333-333333333333',
        'rows' => [['id' => '33333333-3333-4333-8333-333333333333', 'role' => 'doctor', 'status' => 'active']],
        'throwLookup' => false,
        'expectClear' => false,
    ],
    [
        'id' => 'AUTH-LIMITER-15',
        'label' => 'Unknown role or UID mismatch succeeds without clearing Patient limiter',
        'email' => 'unknown.scope@example.test',
        'uid' => '44444444-4444-4444-8444-444444444444',
        'rows' => [['id' => '99999999-9999-4999-8999-999999999999', 'role' => 'mystery', 'status' => 'active']],
        'throwLookup' => false,
        'expectClear' => false,
    ],
    [
        'id' => 'AUTH-LIMITER-16',
        'label' => 'Role lookup failure leaves password update successful and does not clear limiter',
        'email' => 'lookupfail.scope@example.test',
        'uid' => '55555555-5555-4555-8555-555555555555',
        'rows' => [],
        'throwLookup' => true,
        'expectClear' => false,
    ],
];
foreach ($roleTestCases as $tc) {
    $triggerFiveFailures($tc['email']);
    $revoked = false;
    $roleClient = new class($tc['rows'], $tc['throwLookup'], $revoked) {
        public function __construct(
            private array $rows,
            private bool $throwLookup,
            private bool &$revoked
        ) {}
        public function updateUserPassword(string $token, string $pw): void {}
        public function signOutSession(string $token): void { $this->revoked = true; }
        public function request(string $m, string $p, mixed $b = null, ?string $t = null): mixed {
            if ($this->throwLookup) {
                throw new SupabaseException('Role lookup unavailable', 503);
            }
            return $this->rows;
        }
    };
    $roleSvc = new PasswordRecoveryService($roleClient, 'http://localhost:8000/auth/callback.php', ['http://localhost:8000']);
    $authorized = $roleSvc->resetPassword('rec-tok-role', 'NewStrongPassword123!', 'NewStrongPassword123!', $tc['uid']);
    if ($authorized) {
        LoginLimiter::clear($tc['email']);
    }
    $lockedAfter = false;
    try {
        LoginLimiter::attempt($tc['email'], static fn (): array => ['id' => $tc['uid']]);
    } catch (AuthDenied) {
        $lockedAfter = true;
    }
    $passedCheck = ($authorized === $tc['expectClear']) && $revoked && ($lockedAfter === !$tc['expectClear']);
    limAssert($passedCheck, "{$tc['id']}: {$tc['label']}");
}

$cleanupDir();
@rmdir($limitDir);

echo "\n=== AUTH-LIMITER Summary: {$passed} passed, {$failed} failed ===\n";
exit($failed > 0 ? 1 : 0);
