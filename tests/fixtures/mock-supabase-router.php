<?php

declare(strict_types=1);

header('Content-Type: application/json');

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$uri = $_SERVER['REQUEST_URI'] ?? '/';
$path = strtok($uri, '?');
$rawBody = file_get_contents('php://input');
$body = is_string($rawBody) && $rawBody !== '' ? json_decode($rawBody, true) : null;

$testUuid = '123e4567-e89b-12d3-a456-426614174000';
$b64Url = static fn(string $s): string => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
$fakeJwt = $b64Url('{"alg":"HS256","typ":"JWT"}')
    . '.' . $b64Url((string) json_encode(['sub' => $testUuid, 'role' => 'authenticated', 'exp' => time() + 3600]))
    . '.signature';

if ($method === 'POST' && $path === '/auth/v1/signup') {
    $email = is_array($body) ? ($body['email'] ?? '') : '';
    if ($email === 'duplicate@example.com') {
        http_response_code(409);
        echo json_encode(['error' => 'conflict', 'message' => 'User already registered']);
        exit;
    }
    if ($email === 'fail503@example.com') {
        http_response_code(503);
        echo json_encode(['error' => 'service_unavailable', 'message' => 'Upstream down']);
        exit;
    }
    if ($email === 'autoconfirm@example.com') {
        http_response_code(200);
        echo json_encode([
            'user' => [
                'id' => $testUuid,
                'email' => $email,
                'email_confirmed_at' => '2026-12-02T01:00:00Z',
            ],
            'session' => [
                'access_token' => $fakeJwt,
                'refresh_token' => 'mock-refresh-token',
                'expires_in' => 3600,
            ],
        ]);
        exit;
    }

    http_response_code(200);
    echo json_encode([
        'user' => [
            'id' => $testUuid,
            'email' => $email,
            'email_confirmed_at' => null,
        ],
        'session' => null,
    ]);
    exit;
}

if ($method === 'GET' && str_starts_with($path, '/auth/v1/admin/users/')) {
    $apiKey = $_SERVER['HTTP_APIKEY'] ?? '';
    if (!str_starts_with($apiKey, 'sb_secret_')) {
        http_response_code(403);
        echo json_encode(['error' => 'forbidden']);
        exit;
    }
    http_response_code(200);
    echo json_encode(['id' => basename($path), 'email_confirmed_at' => null, 'app_metadata' => []]);
    exit;
}

if ($method === 'PUT' && str_starts_with($path, '/auth/v1/admin/users/')) {
    $apiKey = $_SERVER['HTTP_APIKEY'] ?? '';
    if (!str_starts_with($apiKey, 'sb_secret_')) {
        http_response_code(403);
        echo json_encode(['error' => 'forbidden']);
        exit;
    }
    http_response_code(200);
    echo json_encode(['id' => basename($path), 'app_metadata' => ['registration_channel' => 'patient_self_signup']]);
    exit;
}

if ($method === 'POST' && $path === '/auth/v1/token') {
    $authCode = is_array($body) ? ($body['auth_code'] ?? '') : '';
    $codeVerifier = is_array($body) ? ($body['code_verifier'] ?? '') : '';
    if ($authCode === 'bad-code' || $codeVerifier === '') {
        http_response_code(401);
        echo json_encode(['error' => 'invalid_grant', 'message' => 'Invalid or expired code']);
        exit;
    }

    http_response_code(200);
    echo json_encode([
        'access_token' => $fakeJwt,
        'refresh_token' => 'mock-refresh-token',
        'expires_in' => 3600,
    ]);
    exit;
}

if ($method === 'GET' && $path === '/auth/v1/user') {
    http_response_code(200);
    echo json_encode([
        'id' => $testUuid,
        'email' => 'verify@example.com',
        'email_confirmed_at' => '2026-12-02T01:00:00Z',
    ]);
    exit;
}

if ($method === 'POST' && $path === '/rest/v1/rpc/provision_patient_account') {
    $apiKey = $_SERVER['HTTP_APIKEY'] ?? '';
    if (!str_starts_with($apiKey, 'sb_secret_')) {
        http_response_code(403);
        echo json_encode(['code' => '42501', 'message' => 'Provisioning requires privileged secret']);
        exit;
    }
    http_response_code(200);
    echo json_encode([
        'status' => 'provisioned',
        'account_id' => $body['p_account_id'] ?? $testUuid,
        'patient_id' => '223e4567-e89b-12d3-a456-426614174000',
        'patient_code' => 'PAT-0001',
    ]);
    exit;
}

if ($method === 'POST' && $path === '/rest/v1/rpc/get_authenticated_account_access') {
    http_response_code(200);
    echo json_encode([['id' => $testUuid, 'role' => 'patient', 'status' => 'active', 'must_change_password' => false, 'has_access' => true]]);
    exit;
}

if ($method === 'POST' && $path === '/rest/v1/rpc/has_application_access') {
    http_response_code(200);
    echo json_encode(true);
    exit;
}

if ($method === 'GET' && $path === '/rest/v1/user_accounts') {
    if (str_contains($uri, 'id=eq.') && !str_contains($uri, 'must_change_password')) {
        http_response_code(200);
        echo json_encode([]);
        exit;
    }
    http_response_code(200);
    echo json_encode([
        [
            'id' => $testUuid,
            'role' => 'patient',
            'status' => 'active',
            'must_change_password' => false,
        ],
    ]);
    exit;
}

if (str_starts_with($path, '/rest/v1/rpc/get_patient_') && str_ends_with($path, '_bundle')) {
    http_response_code(404);
    echo json_encode(['code' => 'PGRST202', 'message' => 'Function not yet deployed in mock router', 'path' => $path]);
    exit;
}

http_response_code(404);
echo json_encode(['error' => 'not_found', 'path' => $path]);
