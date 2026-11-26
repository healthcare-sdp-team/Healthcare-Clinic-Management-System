<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli-server' || ($_SERVER['REMOTE_ADDR'] ?? '') !== '127.0.0.1'
    || getenv('DOCTOR_MEDIA_TEST_GATEWAY') !== '1') {
    http_response_code(404);
    exit;
}
if (($_SERVER['REQUEST_URI'] ?? '') !== '/fixture-login') {
    return false;
}
require_once __DIR__ . '/../../app/services/auth-service.php';
AuthService::start();
$id = '00000000-0000-4000-8000-000000000001';
$claims = json_encode(['sub' => $id, 'session_id' => '00000000-0000-4000-8000-000000000011',
    'role' => 'authenticated', 'exp' => time() + 600], JSON_THROW_ON_ERROR);
$_SESSION['auth'] = [
    'id' => $id, 'last' => time(), 'expires' => time() + 600, 'restricted' => false,
    'refresh' => '', 'access' => 'e30.' . rtrim(strtr(base64_encode($claims), '+/', '-_'), '=') . '.fixture',
];
echo AuthService::csrf();
