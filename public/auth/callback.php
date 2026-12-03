<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth-guard.php';
require_once __DIR__ . '/../../app/views/auth/shell.php';
require_once __DIR__ . '/../../app/services/auth-service.php';
require_once __DIR__ . '/../../app/services/supabase-client.php';
require_once __DIR__ . '/../../app/services/registration-service.php';
require_once __DIR__ . '/../../app/services/password-recovery-service.php';

header('Cache-Control: no-store, private');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; script-src 'self'; img-src 'self' data:; form-action 'self'; frame-ancestors 'none'");

AuthService::start();

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST', true, 405);
    exit;
}

// Never silently replace an existing authenticated session.
if (isset($_SESSION['auth'])) {
    authRedirect(
        AuthService::destination(
            requireAccount(allowRestricted: true)
        )
    );
}

$error = '';
$errorTitle = '';
$success = '';
$step = 'error';
$flowType = '';

if ($method === 'GET') {
    $rawTokenHash = is_string($_GET['token_hash'] ?? null) ? trim($_GET['token_hash']) : '';
    $rawType = is_string($_GET['type'] ?? null) ? trim($_GET['type']) : '';
    if (in_array($rawType, ['signup', 'email', 'recovery'], true)) {
        $flowType = $rawType;
    }

    if ($rawTokenHash !== '') {
        if (!in_array($rawType, ['signup', 'email', 'recovery'], true)
            || !preg_match('/\A[A-Za-z0-9._-]{16,512}\z/', $rawTokenHash)) {
            unset($_SESSION['pending_email_verification']);
            if ($rawType === 'recovery') {
                $errorTitle = 'Reset Link Invalid or Expired';
                $error = 'This password reset link is no longer valid. Please request a new link to reset your password.';
            } else {
                $error = 'Invalid verification link. Please register or sign in again.';
            }
            http_response_code(400);
        } else {
            // Do NOT verify or consume token on GET; store short-lived state and strip token_hash from URL.
            $_SESSION['pending_email_verification'] = [
                'token_hash' => $rawTokenHash,
                'type' => $rawType,
                'received_at' => time(),
            ];
            authRedirect('/auth/callback.php?confirm=1');
        }
    } elseif (($_GET['confirm'] ?? '') === '1') {
        $pending = $_SESSION['pending_email_verification'] ?? null;
        $validPending = is_array($pending)
            && is_string($pending['token_hash'] ?? null)
            && in_array($pending['type'] ?? null, ['signup', 'email', 'recovery'], true)
            && is_int($pending['received_at'] ?? null)
            && (time() - $pending['received_at']) <= 600;

        if ($validPending) {
            $step = 'confirm';
            $flowType = $pending['type'];
        } else {
            unset($_SESSION['pending_email_verification']);
            if ($flowType === 'recovery') {
                $errorTitle = 'Reset Link Invalid or Expired';
                $error = 'This password reset link is no longer valid. Please request a new link to reset your password.';
            } else {
                $error = 'Your verification session has expired. Please use the link from your email or sign in.';
            }
            http_response_code(400);
        }
    } elseif ($flowType === 'recovery' && ($_GET['expired'] ?? '') === '1') {
        $errorTitle = 'Reset Link Invalid or Expired';
        $error = 'This password reset link is no longer valid. Please request a new link to reset your password.';
        http_response_code(400);
    } else {
        $error = 'Invalid or missing verification token.';
        http_response_code(400);
    }
}

if ($method === 'POST') {
    AuthService::verifyCsrf();

    $pending = $_SESSION['pending_email_verification'] ?? null;
    unset($_SESSION['pending_email_verification']);

    $validPending = is_array($pending)
        && is_string($pending['token_hash'] ?? null)
        && in_array($pending['type'] ?? null, ['signup', 'email', 'recovery'], true)
        && is_int($pending['received_at'] ?? null)
        && (time() - $pending['received_at']) <= 600;

    if (!$validPending) {
        $error = 'Your verification session has expired or was already used. Please sign in to continue.';
        http_response_code(400);
    } elseif ($pending['type'] === 'recovery') {
        $flowType = 'recovery';
        $recoveryService = $passwordRecoveryService ?? new PasswordRecoveryService();
        try {
            $recoverySession = $recoveryService->verifyRecoveryToken($pending['token_hash']);
            session_regenerate_id(true);
            $_SESSION['password_recovery'] = $recoverySession;
            authRedirect('/auth/reset-password.php');
        } catch (PasswordRecoverySupabaseException $exception) {
            $statusCode = $exception->getCode();
            if ($statusCode >= 500) {
                $errorTitle = 'Connection Error';
                $error = 'We could not complete your request. Please check your connection and try again.';
            } else {
                $errorTitle = 'Reset Link Invalid or Expired';
                $error = 'This password reset link is no longer valid. Please request a new link to reset your password.';
            }
            http_response_code($statusCode >= 400 && $statusCode < 600 ? $statusCode : 400);
        }
    } else {
        $registration = $registrationService ?? new RegistrationService();
        try {
            $registration->verifyTokenHash($pending['token_hash'], $pending['type']);
            $step = 'success';
            $success = 'Your email address has been verified. Please sign in to complete your patient profile and access your dashboard.';
        } catch (RegistrationSupabaseException $exception) {
            $statusCode = $exception->getCode();
            if (in_array($statusCode, [400, 401, 403], true)) {
                $error = 'Invalid or expired verification link. If you already verified, please sign in.';
            } elseif ($statusCode === 503 || $statusCode === 504) {
                $error = 'Verification service temporarily unavailable. Please try again later.';
            } else {
                $error = 'Verification failed. Please try again.';
            }
            http_response_code($statusCode >= 400 && $statusCode < 600 ? $statusCode : 500);
        }
    }
}

require __DIR__ . '/../../app/views/auth/callback.php';
