<?php

declare(strict_types=1);

// Copied only into the disposable, loopback-only review runtime.
$password = getenv('CLINIC_NAVY_MANUAL_PASSWORD');
if (PHP_SAPI !== 'cli-server' || ($_SERVER['REMOTE_ADDR'] ?? '') !== '127.0.0.1'
    || ($_SERVER['HTTP_HOST'] ?? '') !== '127.0.0.1:18166'
    || !is_string($password) || $password === '') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../app/services/auth-service.php';

AuthService::start();
$roles = ['patient' => 'Patient', 'doctor' => 'Doctor', 'admin' => 'System Administrator', 'receptionist' => 'Receptionist'];
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $role = $_POST['role'] ?? '';
    if (!is_string($role) || !isset($roles[$role])) {
        http_response_code(400);
        exit('Invalid review request.');
    }
    AuthService::verifyCsrf();
    (new AuthService(SupabaseClient::fromEnvironment()))->login($role . '@example.test', $password, $role);
    header('Location: /' . $role . '/index.php', true, 303);
    exit;
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Navy design review</title>
</head>
<body>
<h1>Navy design review</h1>
<p>This runtime uses disposable mock records. Choose the role to review.</p>
<form method="post">
    <input type="hidden" name="csrf" value="<?= htmlspecialchars(AuthService::csrf(), ENT_QUOTES, 'UTF-8') ?>">
    <?php foreach ($roles as $role => $label): ?>
        <button type="submit" name="role" value="<?= $role ?>"><?= $label ?></button>
    <?php endforeach; ?>
</form>
</body>
</html>
