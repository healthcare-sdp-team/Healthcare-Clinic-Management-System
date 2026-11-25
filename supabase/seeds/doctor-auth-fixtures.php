<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

function fixtureRequest(
    string $origin,
    #[SensitiveParameter] string $key,
    string $method,
    string $path,
    #[SensitiveParameter] ?array $body = null
): array {
    $handle = curl_init($origin . $path);
    $headers = ['apikey: ' . $key, 'Accept: application/json', 'Content-Type: application/json'];
    if ($method === 'POST' && $path === '/rest/v1/user_accounts') {
        $headers[] = 'Prefer: return=minimal';
    }
    try {
        curl_setopt_array($handle, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_USERAGENT => 'ClinicDoctorFixtures/1.0',
            CURLOPT_TIMEOUT => 15,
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
        throw new RuntimeException('Doctor fixture API ' . $method . ' failed (HTTP ' . $status . ').');
    }
    return $response === '' || $response === true ? [] : json_decode($response, true, 512, JSON_THROW_ON_ERROR);
}

try {
    $configFile = __DIR__ . '/.env.authentication-seed.json';
    if (!is_file($configFile) || !is_readable($configFile)) {
        throw new RuntimeException('The ignored authentication seed configuration is unavailable.');
    }
    $config = json_decode(file_get_contents($configFile), true, 512, JSON_THROW_ON_ERROR);
    $origin = $config['supabase_url'] ?? null;
    $key = $config['provisioning_secret'] ?? null;
    $mode = $argv[1] ?? '';
    $hosted = $mode === '--confirm-healthcare-development';
    if ($argc !== 2 || ($config['environment'] ?? null) !== 'development'
        || !is_string($origin) || !is_string($key) || !preg_match('/\Asb_secret_[A-Za-z0-9_-]+\z/', $key)) {
        throw new RuntimeException('Check the development seed configuration and provide an explicit target confirmation.');
    }
    $origin = rtrim($origin, '/');
    if ($hosted ? $origin !== 'https://xkpikqcytpfjezzgaxgf.supabase.co'
        : ($mode !== '--confirm-local-development' || !preg_match('~\Ahttp://(?:127\.0\.0\.1|localhost):[0-9]+\z~', $origin))) {
        throw new RuntimeException('The configured project does not match the confirmed development target.');
    }
    $roles = ['admin' => 1, 'doctor' => 5, 'patient' => 10, 'receptionist' => 2];
    if (!$hosted) {
        foreach (array_keys($roles) as $role) {
            $password = $config['passwords'][$role] ?? null;
            if (!is_string($password) || strlen($password) > 72 || mb_strlen($password, 'UTF-8') < 12) {
                throw new RuntimeException('Missing or invalid local fixture password for ' . $role . '.');
            }
        }
    }
    $existing = [];
    for ($page = 1; ; ++$page) {
        $batch = fixtureRequest($origin, $key, 'GET', '/auth/v1/admin/users?per_page=100&page=' . $page);
        $users = $batch['users'] ?? null;
        if (!is_array($users)) {
            throw new RuntimeException('Unable to list development Auth identities.');
        }
        foreach ($users as $identity) {
            $existing[strtolower($identity['email'] ?? '')] = $identity;
        }
        if (count($users) < 100) {
            break;
        }
    }

    $pending = [];
    foreach ($roles as $role => $count) {
        for ($i = 1; $i <= $count; ++$i) {
            $email = sprintf('%s-%02d@doctor-fixture.example.com', $role, $i);
            $identity = $existing[$email] ?? null;
            if ($identity !== null) {
                if (($identity['app_metadata']['doctor_module_fixture'] ?? null) !== true
                    || !preg_match('/\A[0-9a-f-]{36}\z/i', $identity['id'] ?? '')) {
                    throw new RuntimeException('A fixture email is already used by an unrelated identity.');
                }
                $accounts = fixtureRequest($origin, $key, 'GET', '/rest/v1/user_accounts?select=id,role&id=eq.' . $identity['id']);
                if ($accounts !== []) {
                    if (($accounts[0]['role'] ?? null) !== $role) {
                        throw new RuntimeException('An existing fixture account has a different role.');
                    }
                    continue;
                }
            }
            $pending[] = [
                'email' => $email,
                'identity' => $identity,
                'role' => $role,
                'status' => $role === 'doctor' && $i === 4 ? 'inactive' : 'active',
                'must_change_password' => $role === 'doctor' && $i === 5,
            ];
        }
    }

    $created = array_fill_keys(array_keys($roles), 0);
    foreach ($pending as $fixture) {
        $role = $fixture['role'];
        $identity = $fixture['identity'];
        if ($identity === null) {
            $password = $hosted ? bin2hex(random_bytes(24)) . 'Aa1!' : $config['passwords'][$role];
            $identity = fixtureRequest($origin, $key, 'POST', '/auth/v1/admin/users', [
                'email' => $fixture['email'],
                'password' => $password,
                'email_confirm' => true,
                'app_metadata' => ['doctor_module_fixture' => true],
            ]);
            unset($password);
            if (($identity['app_metadata']['doctor_module_fixture'] ?? null) !== true
                || !preg_match('/\A[0-9a-f-]{36}\z/i', $identity['id'] ?? '')) {
                throw new RuntimeException('Auth returned an unexpected fixture identity.');
            }
            ++$created[$role];
        }
        fixtureRequest($origin, $key, 'POST', '/rest/v1/user_accounts', [
            'id' => $identity['id'],
            'role' => $role,
            'status' => $fixture['status'],
            'must_change_password' => $fixture['must_change_password'],
        ]);
    }
    echo 'Prepared 18 development fixture accounts. Newly provisioned Auth identities: '
        . json_encode($created, JSON_THROW_ON_ERROR) . "\n";
} catch (Throwable $failure) {
    fwrite(STDERR, ($failure instanceof RuntimeException ? $failure->getMessage() : 'Local fixture provisioning failed.') . "\n");
    exit(1);
}
