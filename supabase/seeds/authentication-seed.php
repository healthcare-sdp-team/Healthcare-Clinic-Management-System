<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

function seedRequest(string $origin, #[SensitiveParameter] string $key, string $method, string $path,
    #[SensitiveParameter] ?array $body = null): mixed
{
    $handle = curl_init($origin . $path);
    $headers = ['apikey: ' . $key, 'Accept: application/json', 'Content-Type: application/json'];
    if ($method === 'POST' && $path === '/rest/v1/user_accounts') {
        $headers[] = 'Prefer: resolution=ignore-duplicates,return=minimal';
    }
    try {
        curl_setopt_array($handle, [
            CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $headers,
            CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 15, CURLOPT_FOLLOWLOCATION => false,
        ]);
        if ($body !== null) {
            curl_setopt($handle, CURLOPT_POSTFIELDS, json_encode($body, JSON_THROW_ON_ERROR));
        }
        $response = curl_exec($handle);
        $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    } finally {
        curl_close($handle);
    }
    if ($response === false || $status < 200 || $status >= 300) {
        throw new RuntimeException('Seed API operation failed (HTTP ' . $status . ').');
    }
    return $response === '' ? [] : json_decode($response, true, 512, JSON_THROW_ON_ERROR);
}

try {
    $config = require __DIR__ . '/../../app/config/supabase.php';
    $origin = rtrim($config['SUPABASE_URL'], '/');
    $localJson = @file_get_contents(__DIR__ . '/.env.authentication-seed.json');
    if ($localJson === false) {
        throw new RuntimeException('Create supabase/seeds/.env.authentication-seed.json from the seed config example.');
    }
    $local = json_decode($localJson, true, 512, JSON_THROW_ON_ERROR);
    $target = $local['supabase_url'] ?? null;
    $key = $local['provisioning_secret'] ?? null;
    if (($argv[1] ?? '') !== '--confirm-development' || ($local['environment'] ?? null) !== 'development'
        || $origin !== $target || !preg_match('~\A(?:https://xkpikqcytpfjezzgaxgf\.supabase\.co|http://(?:127\.0\.0\.1|localhost):[0-9]+)\z~', $origin)
        || !is_string($key) || !preg_match('/\Asb_secret_[A-Za-z0-9_-]+\z/', $key)
        || !in_array($argv[2] ?? '', ['', '--preflight-only'], true) || count($argv) > 3) {
        throw new RuntimeException('Development confirmation or local seed configuration is invalid.');
    }

    $fixtures = json_decode(file_get_contents(__DIR__ . '/authentication-fixtures.json'), true, 512, JSON_THROW_ON_ERROR);
    $roles = array_column($fixtures, 'role');
    sort($roles);
    if ($roles !== ['admin', 'doctor', 'patient', 'receptionist'] || count($fixtures) !== 4
        || count(array_unique(array_column($fixtures, 'email'))) !== 4) {
        throw new RuntimeException('The fixture file must define one unique account for each role.');
    }
    $passwords = $local['passwords'] ?? [];
    foreach ($fixtures as $fixture) {
        if (($fixture['email'] ?? null) !== $fixture['role'] . '@clinic-auth.example.com'
            || !is_string($fixture['username'] ?? null) || trim($fixture['username']) === ''
            || ($fixture['status'] ?? null) !== 'active'
            || ($fixture['must_change_password'] ?? null) !== ($fixture['role'] !== 'patient')) {
            throw new RuntimeException('A default fixture has invalid identity or account settings.');
        }
    }
    foreach ($roles as $role) {
        $password = $passwords[$role] ?? null;
        if (!is_string($password) || strlen($password) > 72
            || !mb_check_encoding($password, 'UTF-8') || mb_strlen($password, 'UTF-8') < 12) {
            throw new RuntimeException('Missing or invalid development seed password for ' . $role . '.');
        }
    }

    // Null IDs cannot match rows. Require the first-login migration before creating Auth identities.
    if (seedRequest($origin, $key, 'POST', '/rest/v1/rpc/complete_first_login_password_change', [
        'account_id' => null, 'expected_role' => null, 'replacement_session_id' => null,
    ]) !== false) {
        throw new RuntimeException('Unable to confirm the first-login migration.');
    }
    $users = [];
    for ($page = 1; ; $page++) {
        $result = seedRequest($origin, $key, 'GET', '/auth/v1/admin/users?page=' . $page . '&per_page=100');
        $batch = $result['users'] ?? null;
        if (!is_array($batch)) {
            throw new RuntimeException('Unexpected Auth user list.');
        }
        foreach ($batch as $user) {
            $email = strtolower($user['email'] ?? '');
            if (str_ends_with($email, '@clinic-auth.example.com')) {
                $users[$email] = $user;
            }
        }
        if (count($batch) < 100) {
            break;
        }
    }

    foreach ($fixtures as ['role' => $role, 'email' => $email]) {
        if (isset($users[$email]) && ($users[$email]['app_metadata']['clinic_auth_fixture'] ?? null) !== $role) {
            throw new RuntimeException('A fixture email is already owned by an unrelated account.');
        }
    }
    if (($argv[2] ?? '') === '--preflight-only') {
        echo "Development seed preflight passed. No accounts were changed.\n";
        exit;
    }

    foreach ($fixtures as $fixture) {
        ['role' => $role, 'email' => $email, 'username' => $name, 'must_change_password' => $restricted] = $fixture;
        $user = $users[$email] ?? seedRequest($origin, $key, 'POST', '/auth/v1/admin/users', [
            'email' => $email, 'password' => $passwords[$role], 'email_confirm' => true,
            'user_metadata' => ['name' => $name], 'app_metadata' => [
                'clinic_auth_fixture' => $role, 'clinic_seed_generation' => 'four_role_v1',
            ],
        ]);
        $id = $user['id'] ?? '';
        if (($user['app_metadata']['clinic_auth_fixture'] ?? null) !== $role
            || !preg_match('/\A[0-9a-f-]{36}\z/i', $id) || empty($user['email_confirmed_at'])) {
            throw new RuntimeException('Unable to verify the confirmed fixture identity.');
        }
        $path = '/rest/v1/user_accounts?select=id,role,status,must_change_password&id=eq.' . $id;
        $expected = ['id' => $id, 'role' => $role, 'status' => $fixture['status'], 'must_change_password' => $restricted];
        $actual = seedRequest($origin, $key, 'GET', $path)[0] ?? null;
        if ($actual === null) {
            seedRequest($origin, $key, 'POST', '/rest/v1/user_accounts', $expected);
            $actual = seedRequest($origin, $key, 'GET', $path)[0] ?? null;
        }
        $completed = $restricted && ($actual['must_change_password'] ?? null) === false;
        if ($completed) {
            $expected['must_change_password'] = false;
        }
        if ($actual === null || array_intersect_key($actual, $expected) != $expected
            || ($actual['must_change_password'] ?? null) !== $expected['must_change_password']) {
            throw new RuntimeException('An existing fixture differs from its expected account state.');
        }
        echo $email . ($completed ? " already completed setup\n" : " ready\n");
    }
} catch (RuntimeException $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(1);
} catch (Throwable) {
    fwrite(STDERR, "Seed failed. Verify PHP extensions and the development project configuration.\n");
    exit(1);
}

