<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/services/patient-flash.php';
require_once __DIR__ . '/../app/services/password-recovery-service.php';
require_once __DIR__ . '/../app/services/registration-limiter.php';

$passed = 0;
$failed = 0;

function assertTrue(bool $cond, string $name): void
{
    global $passed, $failed;
    if ($cond) {
        echo "PASS: {$name}\n";
        $passed++;
    } else {
        echo "FAIL: {$name}\n";
        $failed++;
    }
}

final class MockRecoveryClient
{
    public array $calls = [];
    public string $mode = 'ok';

    public function request(string $method, string $path, mixed $body = null, ?string $accessToken = null): mixed
    {
        $this->calls[] = compact('method', 'path', 'body', 'accessToken');
        if (str_starts_with($path, '/auth/v1/recover')) {
            if ($this->mode === 'unknown_404') {
                throw new SupabaseException('Not found', 404);
            }
            if ($this->mode === 'server_503') {
                throw new SupabaseException('Service down', 503);
            }
            return [];
        }
        if ($path === '/auth/v1/verify') {
            if ($this->mode === 'expired_token') {
                throw new SupabaseException('Token expired', 401);
            }
            return [
                'access_token' => 'rec-access-token-123',
                'user' => ['id' => '3f1fd56f-7209-4e7f-ad1a-e9c731c1417c'],
            ];
        }
        if ($path === '/auth/v1/user') {
            if ($this->mode === 'expired_session') {
                throw new SupabaseException('Unauthorized', 401);
            }
            return ['id' => '3f1fd56f-7209-4e7f-ad1a-e9c731c1417c'];
        }
        if ($path === '/auth/v1/logout?scope=global') {
            return [];
        }
        return [];
    }
}

// 1. PatientFlash single-consume, account isolation, deduplication, and XSS encoding
$_SESSION = [];
PatientFlash::push('acct-1', 'success', 'Booked <script>alert(1)</script>', 'Ref APT001');
PatientFlash::push('acct-1', 'success', 'Booked <script>alert(1)</script>', 'Ref APT001'); // duplicate
PatientFlash::push('acct-2', 'error', 'Other User', 'Should not leak');

$html = PatientFlash::renderContainer('acct-1');
assertTrue(str_contains($html, 'Booked \u003Cscript\u003Ealert(1)\u003C\/script\u003E') || !str_contains($html, '<script>alert(1)'), 'M13-FLASH-01: XSS payload escaped in JSON');
assertTrue(!str_contains($html, 'Other User'), 'M13-FLASH-02: Account isolation prevents cross-account flash');
assertTrue(substr_count($html, 'Ref APT001') === 1, 'M13-FLASH-03: Duplicate flash messages deduplicated');
assertTrue(PatientFlash::consume('acct-1') === [], 'M13-FLASH-04: Flash consumed once and cleared for refresh');

// 2. PasswordRecoveryService email validation & neutral responses
$client = new MockRecoveryClient();
$svc = new PasswordRecoveryService($client, 'http://localhost:8000/auth/callback.php', ['http://localhost:8000']);

$invalidEmailCaught = false;
try {
    $svc->validateEmail('not-an-email');
} catch (PasswordRecoveryValidationException) {
    $invalidEmailCaught = true;
}
assertTrue($invalidEmailCaught, 'M13-REC-01: Invalid email rejected with 422');

$client->mode = 'unknown_404';
$client->calls = [];
$svc->requestPasswordReset('nobody@example.test');
assertTrue(count($client->calls) === 1, 'M13-REC-02: Unknown email handled neutrally without enumeration');
assertTrue(
    ($client->calls[0]['path'] ?? '') === '/auth/v1/recover?redirect_to=http%3A%2F%2Flocalhost%3A8000%2Fauth%2Fcallback.php',
    'M13-REC-02b: Recovery request passes redirect_to as URL query parameter (prevents localhost:3000 fallback)'
);

$wrongPortCaught = false;
try {
    $badPortSvc = new PasswordRecoveryService($client, 'http://localhost:3000/auth/callback.php', ['http://localhost:8000']);
    $badPortSvc->getCallbackUrl();
} catch (PasswordRecoverySupabaseException) {
    $wrongPortCaught = true;
}
assertTrue($wrongPortCaught, 'M13-REC-02c: Wrong port localhost:3000 rejected by trusted origin allowlist');

$client->mode = 'server_503';
$serverErrCaught = false;
try {
    $svc->requestPasswordReset('user@example.test');
} catch (PasswordRecoverySupabaseException $e) {
    $serverErrCaught = $e->getCode() === 503;
}
assertTrue($serverErrCaught, 'M13-REC-03: Upstream 503 surfaced safely');

// 3. Untrusted callback origin rejected
$untrustedCaught = false;
try {
    $badSvc = new PasswordRecoveryService($client, 'https://evil.example/auth/callback.php', ['http://localhost:8000']);
    $badSvc->getCallbackUrl();
} catch (PasswordRecoverySupabaseException) {
    $untrustedCaught = true;
}
assertTrue($untrustedCaught, 'M13-REC-04: Untrusted callback origin rejected');

// 4. Token verification & recovery-session isolation
$client->mode = 'ok';
$recSession = $svc->verifyRecoveryToken('valid_recovery_token_hash_123456');
assertTrue($recSession['user_id'] === '3f1fd56f-7209-4e7f-ad1a-e9c731c1417c' && !isset($_SESSION['auth']), 'M13-REC-05: Recovery session isolated from $_SESSION[auth]');
assertTrue(PasswordRecoveryService::hasValidRecoverySession($recSession), 'M13-REC-06: Valid recovery session recognized');
assertTrue(!PasswordRecoveryService::hasValidRecoverySession(['user_id' => $recSession['user_id'], 'access_token' => 'x', 'expires_at' => time() - 10]), 'M13-REC-07: Expired recovery session rejected');

$client->mode = 'expired_token';
$expTokenCaught = false;
try {
    $svc->verifyRecoveryToken('expired_recovery_token_hash_1234');
} catch (PasswordRecoverySupabaseException) {
    $expTokenCaught = true;
}
assertTrue($expTokenCaught, 'M13-REC-08: Expired/consumed recovery token rejected');

// 5. Password policy & reset + session revocation
$weakCaught = false;
try {
    $svc->validateNewPassword('short', 'short');
} catch (PasswordRecoveryValidationException) {
    $weakCaught = true;
}
assertTrue($weakCaught, 'M13-REC-09: Weak password (<12 chars) rejected');

$mismatchCaught = false;
try {
    $svc->validateNewPassword('ValidPassword123!', 'DifferentPassword123!');
} catch (PasswordRecoveryValidationException) {
    $mismatchCaught = true;
}
assertTrue($mismatchCaught, 'M13-REC-10: Password mismatch rejected');

$client->mode = 'ok';
$client->calls = [];
$svc->resetPassword($recSession['access_token'], 'ValidNewPassword123!', 'ValidNewPassword123!');
$paths = array_column($client->calls, 'path');
assertTrue($paths === ['/auth/v1/user', '/auth/v1/logout?scope=global'], 'M13-REC-11: Password updated and recovery session globally revoked');

// 6. Rate limiting / cooldown check
$testEmail = 'ratelimit-' . bin2hex(random_bytes(4)) . '@example.test';
$first = RegistrationLimiter::checkAndRecordResend('127.0.0.1', 'reset:' . $testEmail, 60);
$second = RegistrationLimiter::checkAndRecordResend('127.0.0.1', 'reset:' . $testEmail, 60);
assertTrue($first === 0 && $second > 0, 'M13-REC-12: Forgot password cooldown enforced');

echo "\n=== M13 Summary: {$passed} passed, {$failed} failed ===\n";
exit($failed > 0 ? 1 : 0);
