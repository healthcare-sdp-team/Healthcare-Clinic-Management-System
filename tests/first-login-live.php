<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/services/supabase-client.php';

const DEVELOPMENT_URL = 'https://xkpikqcytpfjezzgaxgf.supabase.co';
const LOCAL_APP = 'http://127.0.0.1:8000';

function verifyLive(bool $condition, string $stage): void
{
    if (!$condition) {
        throw new RuntimeException($stage);
    }
}

function liveRequest(string $url, #[SensitiveParameter] array $options): array
{
    $curl = curl_init($url);
    curl_setopt_array($curl, $options + [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 75,
    ]);
    $body = curl_exec($curl);
    $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $location = curl_getinfo($curl, CURLINFO_REDIRECT_URL);
    $cookies = curl_getinfo($curl, CURLINFO_COOKIELIST);
    curl_close($curl);
    if (!is_string($body)) {
        throw new RuntimeException('HTTP transport');
    }
    return [$status, $location, $body, $cookies];
}

function provision(string $path, #[SensitiveParameter] string $key, #[SensitiveParameter] array $data): array
{
    [$status, , $body] = liveRequest(DEVELOPMENT_URL . $path, [
        CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($data, JSON_THROW_ON_ERROR),
        CURLOPT_HTTPHEADER => ['apikey: ' . $key, 'Content-Type: application/json', 'Prefer: return=minimal'],
    ]);
    verifyLive(in_array($status, [200, 201, 204], true), 'provisioning HTTP ' . $status);
    return $body === '' ? [] : json_decode($body, true, 512, JSON_THROW_ON_ERROR);
}

function localPage(#[SensitiveParameter] CurlShareHandle $cookies, string $route,
    #[SensitiveParameter] ?array $form = null, bool $async = false): array
{
    $options = [CURLOPT_SHARE => $cookies, CURLOPT_COOKIEFILE => ''];
    if ($form !== null) {
        $options[CURLOPT_POST] = true;
        $options[CURLOPT_POSTFIELDS] = http_build_query($form);
    }
    if ($async) {
        $options[CURLOPT_HTTPHEADER] = ['Accept: application/json'];
    }
    return liveRequest(LOCAL_APP . $route, $options);
}

function freshBrowser(): CurlShareHandle
{
    $cookies = curl_share_init();
    verifyLive(curl_share_setopt($cookies, CURLSHOPT_SHARE, CURL_LOCK_DATA_COOKIE), 'cookie storage');
    return $cookies;
}

function csrfFromPage(#[SensitiveParameter] string $page): string
{
    verifyLive(preg_match('/name="csrf" value="([a-f0-9]{64})"/', $page, $matches) === 1, 'CSRF form');
    return $matches[1];
}

function liveLogin(#[SensitiveParameter] CurlShareHandle $cookies, string $email,
    #[SensitiveParameter] string $password): array
{
    [$status, , $page] = localPage($cookies, '/auth/login.php');
    verifyLive($status === 200, 'login page');
    return localPage($cookies, '/auth/login.php', [
        'email' => $email, 'password' => $password, 'csrf' => csrfFromPage($page),
    ]);
}

function authSessionFor(SupabaseClient $client, string $email, #[SensitiveParameter] string $password): array
{
    $response = $client->request('POST', '/auth/v1/token?grant_type=password', [
        'email' => $email, 'password' => $password,
    ]);
    verifyLive(is_string($response['access_token'] ?? null) && is_string($response['refresh_token'] ?? null),
        'Auth token response');
    return $response;
}

function refreshLiveSession(SupabaseClient $client, #[SensitiveParameter] string $refreshToken): string
{
    $response = $client->request('POST', '/auth/v1/token?grant_type=refresh_token', ['refresh_token' => $refreshToken]);
    verifyLive(is_string($response['access_token'] ?? null), 'refresh token response');
    return $response['access_token'];
}

function clinicCookie(#[SensitiveParameter] array $cookies): string
{
    foreach ($cookies as $cookie) {
        $parts = explode("\t", $cookie);
        if (($parts[5] ?? '') === 'clinic_session') {
            return $parts[6] ?? '';
        }
    }
    return '';
}

function statusDenied(callable $operation, array $statuses, string $stage): void
{
    try {
        $operation();
    } catch (SupabaseException $failure) {
        verifyLive(in_array($failure->getCode(), $statuses, true), $stage . ' HTTP ' . $failure->getCode());
        return;
    }
    throw new RuntimeException($stage);
}

function runDisposableRole(SupabaseClient $client, #[SensitiveParameter] string $key, string $role): void
{
    $email = 'first-login-' . $role . '-' . bin2hex(random_bytes(8)) . '@clinic-auth.example.com';
    $temporary = 'Tmp-A7!' . bin2hex(random_bytes(12));
    $replacement = 'New-B8!' . bin2hex(random_bytes(12));
    $user = provision('/auth/v1/admin/users', $key, [
        'email' => $email, 'password' => $temporary, 'email_confirm' => true,
        'app_metadata' => ['clinic_disposable_first_login' => true],
    ]);
    $id = $user['id'] ?? '';
    verifyLive(preg_match('/\A[0-9a-f-]{36}\z/i', $id) === 1
        && ($user['email'] ?? '') === $email, 'new disposable identity');
    echo "Provisioned disposable identity: $email\n";
    provision('/rest/v1/user_accounts', $key, [
        'id' => $id, 'role' => $role, 'status' => 'active', 'must_change_password' => true,
    ]);

    $browser = freshBrowser();
    $destination = LOCAL_APP . '/' . $role . '/index.php';
    $restriction = LOCAL_APP . '/auth/password-required.php';
    $login = LOCAL_APP . '/auth/login.php';
    verifyLive(liveLogin($browser, $email, $temporary)[1] === $restriction, 'temporary login redirect');
    verifyLive(localPage($browser, '/' . $role . '/index.php')[1] === $restriction, 'restricted dashboard denial');

    $oldSession = authSessionFor($client, $email, $temporary);
    $oldToken = $oldSession['access_token'];
    $accessPath = '/rest/v1/rpc/has_application_access';
    verifyLive($client->request('POST', $accessPath, (object) [], $oldToken) === false, 'restricted business denial');
    statusDenied(fn () => $client->request('POST', '/rest/v1/rpc/complete_first_login_password_change', [
        'account_id' => $id, 'expected_role' => $role, 'replacement_session_id' => null,
    ], $oldToken), [401, 403], 'authenticated RPC denial');

    [, , $page, $beforeCookies] = localPage($browser, '/auth/password-required.php');
    $form = ['csrf' => csrfFromPage($page), 'current_password' => $temporary,
        'new_password' => $replacement, 'confirm_password' => $replacement];
    verifyLive(localPage($browser, '/auth/password-required.php', ['csrf' => 'invalid'] + $form)[0] === 403,
        'invalid CSRF denial');
    [$status, $location, $feedback, $afterCookies] = localPage($browser, '/auth/password-required.php', $form, async: true);
    if ($status !== 200 || $location !== '' || (json_decode($feedback, true)['destination'] ?? '') !== '/auth/login.php') {
        preg_match('/reference ([a-f0-9]{16})/', $feedback, $reference);
        throw new RuntimeException('password submission HTTP ' . $status
            . (isset($reference[1]) ? ' reference ' . $reference[1] : ''));
    }
    $oldCookie = clinicCookie($beforeCookies);
    verifyLive($oldCookie !== '' && clinicCookie($afterCookies) === '', 'PHP session cookie cleared');
    verifyLive(localPage($browser, '/' . $role . '/index.php')[1] === $login, 'dashboard requires re-login');
    verifyLive(liveRequest($destination, [CURLOPT_COOKIE => 'clinic_session=' . $oldCookie])[1] === $login,
        'old PHP session replay denied');
    verifyLive($client->request('POST', $accessPath, (object) [], $oldToken) === false, 'old token business denial');
    statusDenied(fn () => authSessionFor($client, $email, $temporary), [400, 401, 403, 422], 'old password rejection');
    try {
        $oldRefresh = refreshLiveSession($client, $oldSession['refresh_token']);
        verifyLive($client->request('POST', $accessPath, (object) [], $oldRefresh) === false,
            'old refreshed token business denial');
    } catch (SupabaseException $failure) {
        verifyLive(in_array($failure->getCode(), [400, 401, 403], true), 'old refresh HTTP ' . $failure->getCode());
    }

    $newSession = authSessionFor($client, $email, $replacement);
    $newToken = $newSession['access_token'];
    $records = $client->request('GET',
        '/rest/v1/user_accounts?select=id,role,must_change_password&id=eq.' . $id, null, $newToken);
    verifyLive(($records[0]['must_change_password'] ?? null) === false, 'hosted account flag clearance');
    verifyLive($client->request('POST', $accessPath, (object) [], $newToken) === true, 'new token business access');
    $refreshedToken = refreshLiveSession($client, $newSession['refresh_token']);
    verifyLive($client->request('POST', $accessPath, (object) [], $refreshedToken) === true, 'new token refresh access');
    verifyLive(liveLogin($browser, $email, $replacement)[1] === $destination, 'subsequent normal login');
    [, , $page] = localPage($browser, '/' . $role . '/index.php');
    verifyLive(localPage($browser, '/auth/logout.php', ['csrf' => csrfFromPage($page)])[1] === $login, 'logout redirect');
    verifyLive(localPage($browser, '/' . $role . '/index.php')[1] === $login, 'dashboard denial after logout');
    $client->request('POST', '/auth/v1/logout?scope=local', null, $refreshedToken);
    verifyLive($client->request('POST', $accessPath, (object) [], $refreshedToken) === false, 'revoked token denial');
    echo 'PASS ' . $role . " first-login flow and hosted session security\n";
}

if (PHP_SAPI !== 'cli' || ($argv[1] ?? '') !== '--confirm-development') {
    exit(2);
}

try {
    $config = require __DIR__ . '/../app/config/supabase.php';
    $key = getenv('CLINIC_DEV_SUPABASE_SECRET');
    verifyLive(rtrim($config['SUPABASE_URL'], '/') === DEVELOPMENT_URL, 'development project mismatch');
    verifyLive(is_string($key) && preg_match('/\Asb_secret_[A-Za-z0-9_-]+\z/', $key) === 1,
        'development provisioning secret missing or invalid');
    $client = SupabaseClient::fromEnvironment();
    $client->assertPasswordCompletionConfigured();
    echo "PASS no-write runtime RPC preflight\n";
    verifyLive(localPage(freshBrowser(), '/auth/login.php')[0] === 200, 'loopback PHP server');
    foreach (['admin', 'doctor', 'receptionist'] as $role) {
        runDisposableRole($client, $key, $role);
    }
} catch (Throwable $failure) {
    // Never print provider bodies, request parameters, stack traces or credentials.
    $detail = get_class($failure) === RuntimeException::class ? $failure->getMessage()
        : ($failure instanceof SupabaseException ? 'Supabase HTTP/status ' . $failure->getCode() : 'invalid response');
    fwrite(STDERR, "Live integration stopped: $detail\n");
    exit(1);
}

