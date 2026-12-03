<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth-guard.php';
require_once __DIR__ . '/../../app/services/login-limiter.php';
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

$recoverySession = $_SESSION['password_recovery'] ?? null;
if (!PasswordRecoveryService::hasValidRecoverySession($recoverySession)) {
    unset($_SESSION['password_recovery']);
    authRedirect('/auth/callback.php?type=recovery&expired=1');
}

$error = '';
if ($method === 'POST') {
    AuthService::verifyCsrf();
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $confirmPassword = is_string($_POST['confirm_password'] ?? null) ? $_POST['confirm_password'] : '';
    $service = $passwordRecoveryService ?? new PasswordRecoveryService();

    try {
        $verifiedUid = is_string($recoverySession['user_id'] ?? null) ? $recoverySession['user_id'] : '';
        $isVerifiedPatient = $service->resetPassword($recoverySession['access_token'], $password, $confirmPassword, $verifiedUid);
        $verifiedEmail = is_string($recoverySession['email'] ?? null) ? trim($recoverySession['email']) : '';
        if ($isVerifiedPatient && $verifiedEmail !== '' && filter_var($verifiedEmail, FILTER_VALIDATE_EMAIL)) {
            if (!LoginLimiter::clear($verifiedEmail)) {
                error_log('Password reset succeeded for recovery UID prefix ' . substr($verifiedUid, 0, 8) . ', but LoginLimiter::clear() returned false.');
            }
        }
        unset($_SESSION['password_recovery']);
        session_regenerate_id(true);
        $_SESSION['password_reset_success'] = true;
        authRedirect('/auth/login.php');
    } catch (PasswordRecoveryValidationException $exception) {
        $error = $exception->getMessage();
        http_response_code(422);
    } catch (PasswordRecoverySupabaseException $exception) {
        $status = $exception->getCode();
        if ($status === 401 || $status === 403) {
            unset($_SESSION['password_recovery']);
        }
        $error = $exception->getMessage();
        http_response_code($status >= 400 && $status < 600 ? $status : 503);
    }
}

require __DIR__ . '/../../app/views/auth/reset-password.php';
