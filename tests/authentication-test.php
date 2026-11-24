<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/services/auth-service.php';
require_once __DIR__ . '/../app/services/login-limiter.php';

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function rejects(callable $operation, string $exception): void
{
    try {
        $operation();
    } catch (Throwable $error) {
        check($error instanceof $exception, 'Unexpected exception.');
        return;
    }
    throw new RuntimeException('Expected rejection.');
}

check(AuthService::credentials(['email' => ' example@example.com ', 'password' => ' x '])
    === ['example@example.com', ' x '], 'Credential normalization failed.');
foreach ([['email' => []], ['email' => 'invalid', 'password' => 'x'],
    ['email' => 'a@example.com', 'password' => ''], ['email' => 'a@example.com', 'password' => str_repeat('x', 1025)]] as $input) {
    rejects(static fn () => AuthService::credentials($input), InvalidArgumentException::class);
}

foreach (AuthService::ROUTES as $role => $route) {
    check(is_file(__DIR__ . '/../public' . $route), 'Missing role route.');
    check(AuthService::destination(['role' => $role, 'must_change_password' => false]) === $route, 'Invalid destination.');
}
check(AuthService::PASSWORD_CHANGE_ROLES === ['admin', 'doctor', 'receptionist'], 'Staff role allowlist mismatch.');
foreach (AuthService::PASSWORD_CHANGE_ROLES as $role) {
    check(AuthService::destination(['role' => $role, 'must_change_password' => true]) === AuthService::RESTRICTED,
        'Restricted destination mismatch.');
}
$valid = ['current_password' => 'temporary', 'new_password' => ' exact password ',
    'confirm_password' => ' exact password '];
check(AuthService::firstLoginPasswords($valid) === ['temporary', ' exact password '], 'Password whitespace was changed.');
foreach ([
    ['current_password' => []],
    ['new_password' => 'too-short', 'confirm_password' => 'too-short'],
    ['new_password' => str_repeat('é', 37), 'confirm_password' => str_repeat('é', 37)],
    ['current_password' => $valid['new_password']],
    ['confirm_password' => 'different password'],
] as $invalid) {
    rejects(static fn () => AuthService::firstLoginPasswords($invalid + $valid), InvalidArgumentException::class);
}

$configVariables = [
    'SUPABASE_URL' => 'http://127.0.0.1:1',
    'SUPABASE_PUBLISHABLE_KEY' => 'sb_publishable_mock',
    'CLINIC_PASSWORD_CHANGE_SECRET' => '',
];
$previousEnvironment = [];
foreach ($configVariables as $name => $value) {
    $previousEnvironment[$name] = getenv($name);
    putenv("$name=$value");
}
$configFixture = sys_get_temp_dir() . '/clinic-config-test-' . bin2hex(random_bytes(8));
$fixtureLoader = $configFixture . '/app/config/supabase.php';
$fixtureEnv = $configFixture . '/.env';
try {
    check(mkdir(dirname($fixtureLoader), 0700, true), 'Unable to create isolated config fixture.');
    check(copy(__DIR__ . '/../app/config/supabase.php', $fixtureLoader), 'Unable to copy config loader.');
    putenv('CLINIC_PASSWORD_CHANGE_SECRET=sb_secret_test_server');
    $serverOnly = require $fixtureLoader;
    check($serverOnly['CLINIC_PASSWORD_CHANGE_SECRET'] === 'sb_secret_test_server', 'Server-only configuration failed.');

    check(file_put_contents($fixtureEnv, "CLINIC_PASSWORD_CHANGE_SECRET= sb_secret_test_local \n") !== false,
        'Unable to write isolated config fixture.');
    $overridden = require $fixtureLoader;
    check($overridden['CLINIC_PASSWORD_CHANGE_SECRET'] === 'sb_secret_test_server', 'Server override failed.');
    putenv('CLINIC_PASSWORD_CHANGE_SECRET');
    $fromFile = require $fixtureLoader;
    check($fromFile['CLINIC_PASSWORD_CHANGE_SECRET'] === 'sb_secret_test_local', 'Local runtime key loading failed.');
    putenv('CLINIC_PASSWORD_CHANGE_SECRET=');
    $blankOverride = require $fixtureLoader;
    check($blankOverride['CLINIC_PASSWORD_CHANGE_SECRET'] === '', 'Explicitly blank override used the local key.');

    foreach (['', 'not-a-secret-key'] as $value) {
        putenv("CLINIC_PASSWORD_CHANGE_SECRET=$value");
        $client = SupabaseClient::fromEnvironment();
        try {
            $client->assertPasswordCompletionConfigured();
            throw new RuntimeException('Expected password setup preflight rejection.');
        } catch (PasswordCompletionPreflightException $failure) {
            check($failure->category === ($value === '' ? 'runtime_secret_missing' : 'runtime_secret_malformed'),
                'Local runtime configuration failure was not distinguished from a network failure.');
            check($failure->getCode() === 0, 'Local runtime configuration should fail without an HTTP request.');
        }
    }
} finally {
    if (is_file($fixtureEnv)) {
        unlink($fixtureEnv);
    }
    if (is_file($fixtureLoader)) {
        unlink($fixtureLoader);
    }
    if (is_dir(dirname($fixtureLoader))) {
        rmdir(dirname($fixtureLoader));
        rmdir($configFixture . '/app');
        rmdir($configFixture);
    }
    foreach ($previousEnvironment as $name => $value) {
        putenv($value === false ? $name : "$name=$value");
    }
}

$directory = sys_get_temp_dir() . '/clinic-login-test-' . bin2hex(random_bytes(8));
putenv('CLINIC_LOGIN_LIMIT_DIR=' . $directory);
$email = 'rate-limit@example.com';
try {
    for ($i = 0; $i < 6; $i++) {
        rejects(static fn () => LoginLimiter::attempt('setup-preflight', static fn () =>
            throw new PasswordCompletionPreflightException('rpc_http_error', 403)),
            PasswordCompletionPreflightException::class);
    }
    check(LoginLimiter::attempt('setup-preflight', static fn () => ['allowed']) === ['allowed'],
        'RPC configuration errors must not consume password attempts.');
    for ($i = 0; $i < 5; $i++) {
        rejects(static fn () => LoginLimiter::attempt($email, static fn () => throw new SupabaseException('Rejected', 400)),
            SupabaseException::class);
    }
    rejects(static fn () => LoginLimiter::attempt(strtoupper($email), static fn () => []), AuthDenied::class);
    check(LoginLimiter::attempt('other@example.com', static fn () => ['allowed']) === ['allowed'], 'Unrelated bucket blocked.');
} finally {
    foreach (glob($directory . '/*') ?: [] as $file) {
        unlink($file);
    }
    if (is_dir($directory)) {
        rmdir($directory);
    }
}

echo "PASS: validation, destinations, runtime configuration, password setup preflight and login rate limiting.\n";

