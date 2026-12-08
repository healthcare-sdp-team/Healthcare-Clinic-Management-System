<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth-guard.php';

AuthService::start();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST', true, 405);
    exit;
}
AuthService::verifyCsrf();
$login = !empty($_SESSION['auth']['patient_entry']) ? AuthService::PATIENT_LOGIN : AuthService::LOGIN;
try {
    if (isset($_SESSION['auth'])) {
        (new AuthService(SupabaseClient::fromEnvironment()))->logout();
    } else {
        AuthService::clear();
    }
} catch (SupabaseException) {
    AuthService::clear();
}
authRedirect($login);

