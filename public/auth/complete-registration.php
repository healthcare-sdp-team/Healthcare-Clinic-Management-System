<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth-guard.php';
require_once __DIR__ . '/../../app/views/auth/shell.php';
require_once __DIR__ . '/../../app/services/auth-service.php';
require_once __DIR__ . '/../../app/services/supabase-client.php';
require_once __DIR__ . '/../../app/services/registration-service.php';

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

if (isset($_GET['cancel']) && $_GET['cancel'] === '1') {
    unset($_SESSION['registration_recovery']);
    authRedirect('/auth/login.php');
}

$recovery = $_SESSION['registration_recovery'] ?? null;
$recoveryValid = is_array($recovery)
    && is_string($recovery['user_id'] ?? null)
    && is_string($recovery['access_token'] ?? null)
    && is_string($recovery['refresh_token'] ?? null)
    && is_int($recovery['expires_in'] ?? null)
    && is_int($recovery['started_at'] ?? null)
    && (time() - $recovery['started_at']) <= 900;

if (!$recoveryValid) {
    unset($_SESSION['registration_recovery']);
    authRedirect('/auth/login.php');
}

$registration = $registrationService ?? new RegistrationService();
$error = '';
$pendingProfile = $_SESSION['pending_registration'] ?? null;
$values = [
    'full_name' => (is_array($pendingProfile) && ($pendingProfile['user_id'] ?? '') === ($recovery['user_id'] ?? '')) ? (string) ($pendingProfile['full_name'] ?? '') : '',
    'date_of_birth' => (is_array($pendingProfile) && ($pendingProfile['user_id'] ?? '') === ($recovery['user_id'] ?? '')) ? (string) ($pendingProfile['date_of_birth'] ?? '') : '',
    'gender' => (is_array($pendingProfile) && ($pendingProfile['user_id'] ?? '') === ($recovery['user_id'] ?? '')) ? (string) ($pendingProfile['gender'] ?? '') : '',
    'phone' => (is_array($pendingProfile) && ($pendingProfile['user_id'] ?? '') === ($recovery['user_id'] ?? '')) ? (string) ($pendingProfile['contact_number'] ?? '') : '',
    'address' => (is_array($pendingProfile) && ($pendingProfile['user_id'] ?? '') === ($recovery['user_id'] ?? '')) ? (string) ($pendingProfile['address'] ?? '') : '',
];

try {
    $verified = $registration->checkRecoveryEligibility($recovery['access_token']);
} catch (RegistrationSupabaseException $exception) {
    unset($_SESSION['registration_recovery']);
    $status = $exception->getCode();
    http_response_code($status >= 400 && $status < 600 ? $status : 403);
    $error = 'Your account is not eligible for registration recovery. Please sign in or contact support.';
    require __DIR__ . '/../../app/views/auth/complete-registration.php';
    exit;
}

if ($method === 'POST') {
    AuthService::verifyCsrf();

    foreach ($values as $key => $val) {
        $values[$key] = is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : '';
    }

    try {
        $profile = $registration->validateProfileFields($values, false);
        $profile['user_id'] = $verified['user_id'];
        $profile['email'] = $verified['email'];

        $provisionResult = $registration->provisionAccount($profile);
        unset($_SESSION['registration_recovery']);

        $registration->createSession(
            ['account_id' => $provisionResult['account_id']],
            $recovery['access_token'],
            $recovery['refresh_token'],
            $recovery['expires_in']
        );

        authRedirect('/patient/index.php');
    } catch (RegistrationValidationException $exception) {
        $errors = $exception->getErrors();
        $error = $errors !== [] ? reset($errors) : 'Please check your details and try again.';
        http_response_code(422);
    } catch (RegistrationSupabaseException $exception) {
        $status = $exception->getCode();
        if ($status === 403) {
            unset($_SESSION['registration_recovery']);
            $error = 'Your account is not eligible for patient registration.';
            http_response_code(403);
        } elseif ($status === 503 || $status === 504) {
            $error = 'Registration service temporarily unavailable. Please try again.';
            http_response_code(503);
        } else {
            $error = 'Unable to complete registration. Please try again.';
            http_response_code(500);
        }
    } catch (RuntimeException) {
        $error = 'Session could not be created. Please try again.';
        http_response_code(500);
    }
}

require __DIR__ . '/../../app/views/auth/complete-registration.php';
