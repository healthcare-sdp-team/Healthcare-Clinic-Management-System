<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth-guard.php';
require_once __DIR__ . '/../../app/services/login-limiter.php';
require_once __DIR__ . '/../../app/services/registration-limiter.php';
require_once __DIR__ . '/../../app/services/registration-service.php';
require_once __DIR__ . '/../../app/views/auth/shell.php';

AuthService::start();
$patientEntry = ($_GET['patient'] ?? null) === '1';
$loginAction = $patientEntry ? AuthService::PATIENT_LOGIN : AuthService::LOGIN;
$method = $_SERVER['REQUEST_METHOD'];
if (!in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST', true, 405);
    exit;
}
if (isset($_SESSION['auth'])) {
    authRedirect(AuthService::destination(requireAccount(allowRestricted: true)));
}

$error = '';
$notice = '';
$passwordResetSuccess = false;
$showResendVerification = false;
$resendCooldownSeconds = 0;
if (!$patientEntry && $method === 'GET' && !empty($_SESSION['password_reset_success'])) {
    $passwordResetSuccess = true;
    $notice = 'Your password has been updated successfully. You can now sign in using your new password.';
    unset($_SESSION['password_reset_success']);
}
if ($method === 'GET' && is_string($_SESSION['registration_flash'] ?? null)) {
    $notice = trim($_SESSION['registration_flash']);
    unset($_SESSION['registration_flash']);
}
$email = '';
if ($method === 'POST') {
    AuthService::verifyCsrf();
    $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : 'login';
    if ($action === 'resend_verification') {
        if ($patientEntry) {
            http_response_code(400);
            exit('Invalid sign-in request.');
        }
        $rawEmail = is_string($_POST['email'] ?? null)
            ? trim($_POST['email'])
            : (is_string($_SESSION['resend_verification_email'] ?? null) ? trim($_SESSION['resend_verification_email']) : '');
        $email = substr($rawEmail, 0, 254);
        $showResendVerification = true;
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Enter a valid email address to request verification.';
            http_response_code(422);
        } else {
            $_SESSION['resend_verification_email'] = $email;
            $clientIp = is_string($_SERVER['REMOTE_ADDR'] ?? null) ? $_SERVER['REMOTE_ADDR'] : '0.0.0.0';
            $remaining = RegistrationLimiter::checkAndRecordResend($clientIp, $email, 60);
            if ($remaining === 0) {
                (new RegistrationService())->resendVerificationEmail($email);
                $resendCooldownSeconds = 60;
            } else {
                $resendCooldownSeconds = $remaining;
            }
            $notice = 'If your account is eligible for verification, a confirmation email will be sent. Please check your inbox and spam folder.';
        }
    } else {
    $email = is_string($_POST['email'] ?? null) ? substr(trim($_POST['email']), 0, 254) : '';
    try {
        [$email, $password] = AuthService::credentials($_POST);
        $service = new AuthService(SupabaseClient::fromEnvironment());
        $account = LoginLimiter::attempt($email, static fn (): array => $service->login(
            $email, $password, $patientEntry ? 'patient' : null
        ));
        authRedirect(AuthService::destination($account));
    } catch (InvalidArgumentException $exception) {
        http_response_code(422);
        $error = $exception->getMessage();
    } catch (AuthDenied $exception) {
        $error = 'Unable to sign in. Check your details or try again later.';
        if (!$patientEntry) {
            try {
                $recovery = (new RegistrationService())->authenticateForRecovery($email, $password);
                session_regenerate_id(true);
                $_SESSION['registration_recovery'] = [
                    'user_id' => $recovery['user_id'],
                    'email' => $recovery['email'],
                    'access_token' => $recovery['access_token'],
                    'refresh_token' => $recovery['refresh_token'],
                    'expires_in' => $recovery['expires_in'],
                    'started_at' => time(),
                ];
                authRedirect('/auth/complete-registration.php');
            } catch (RegistrationSupabaseException) {
                // The original sign-in error remains deliberately generic.
            }
        }
    } catch (SupabaseException $exception) {
        if (!$patientEntry && $exception->apiCode === 'email_not_confirmed') {
            $error = 'Your email address has not been verified. Please check your inbox or request a new verification email.';
            $showResendVerification = true;
            $_SESSION['resend_verification_email'] = $email;
        } elseif (in_array($exception->getCode(), [400, 401, 403, 422, 429], true)) {
            $error = 'Unable to sign in. Check your details or try again later.';
        } else {
            http_response_code(503);
            $error = 'Sign-in is temporarily unavailable. Try again later.';
        }
    } catch (RuntimeException | JsonException) {
        if (isset($_SESSION['auth'])) {
            $service->logout();
            AuthService::start();
        }
        http_response_code(503);
        $error = 'Sign-in is temporarily unavailable. Try again later.';
    }
    }
}

require __DIR__ . '/../../app/views/auth/login.php';

