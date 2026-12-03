<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth-guard.php';
require_once __DIR__ . '/../../app/services/registration-limiter.php';
require_once __DIR__ . '/../../app/services/password-recovery-service.php';
require_once __DIR__ . '/../../app/views/auth/shell.php';

header('Cache-Control: no-store, private');
header('Referrer-Policy: no-referrer');

AuthService::start();

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST', true, 405);
    exit;
}

if (isset($_SESSION['auth'])) {
    authRedirect(
        AuthService::destination(
            requireAccount(allowRestricted: true)
        )
    );
}

$error = '';
$notice = '';
$email = '';
$cooldownSeconds = 0;

if ($method === 'GET' && is_string($_SESSION['forgot_password_flash'] ?? null)) {
    $notice = trim($_SESSION['forgot_password_flash']);
    unset($_SESSION['forgot_password_flash']);
}

if ($method === 'POST') {
    AuthService::verifyCsrf();
    $email = is_string($_POST['email'] ?? null) ? substr(trim($_POST['email']), 0, 254) : '';
    $recovery = $passwordRecoveryService ?? new PasswordRecoveryService();

    try {
        $normalizedEmail = $recovery->validateEmail($email);
        $clientIp = is_string($_SERVER['REMOTE_ADDR'] ?? null) ? $_SERVER['REMOTE_ADDR'] : '0.0.0.0';
        $remaining = RegistrationLimiter::checkAndRecordResend($clientIp, 'reset:' . $normalizedEmail, 60);

        if ($remaining > 0) {
            $cooldownSeconds = $remaining;
            $error = "Please wait {$remaining} seconds before requesting another reset link.";
            http_response_code(429);
        } else {
            $recovery->requestPasswordReset($normalizedEmail);
            $_SESSION['forgot_password_flash'] = 'If an account exists for this email address, a password reset link will be sent.';
            authRedirect('/auth/forgot-password.php');
        }
    } catch (PasswordRecoveryValidationException $exception) {
        $error = $exception->getMessage();
        http_response_code(422);
    } catch (PasswordRecoverySupabaseException $exception) {
        $status = $exception->getCode();
        $errorTitle = 'Connection Error';
        $error = 'We could not complete your request. Please check your connection and try again.';
        http_response_code($status >= 500 && $status < 600 ? $status : 503);
    }
}

require __DIR__ . '/../../app/views/auth/forgot-password.php';
