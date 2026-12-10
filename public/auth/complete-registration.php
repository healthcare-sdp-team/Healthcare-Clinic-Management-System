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
$preferenceCatalog = $registration->getEligiblePreferenceOptions();
$error = '';
$preferenceNotice = '';
$pendingProfile = $_SESSION['pending_registration'] ?? null;
$sessionMatches = is_array($pendingProfile) && ($pendingProfile['user_id'] ?? '') === ($recovery['user_id'] ?? '');
$values = [
    'full_name' => $sessionMatches ? (string) ($pendingProfile['full_name'] ?? '') : '',
    'date_of_birth' => $sessionMatches ? (string) ($pendingProfile['date_of_birth'] ?? '') : '',
    'gender' => $sessionMatches ? (string) ($pendingProfile['gender'] ?? '') : '',
    'phone' => $sessionMatches ? (string) ($pendingProfile['contact_number'] ?? '') : '',
    'address' => $sessionMatches ? (string) ($pendingProfile['address'] ?? '') : '',
    'preferred_clinic_id' => '',
    'preferred_service_id' => '',
    'appointment_reminders_enabled' => '1',
    'reminder_lead_hours' => (string) RegistrationService::DEFAULT_REMINDER_LEAD_HOURS,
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

$recoveredPrefs = is_array($verified['pending_preferences'] ?? null)
    ? $verified['pending_preferences']
    : ($sessionMatches ? $pendingProfile : null);

if ($method === 'GET') {
    if (is_array($recoveredPrefs)) {
        $savedClinic = is_string($recoveredPrefs['preferred_clinic_id'] ?? null) ? strtolower(trim($recoveredPrefs['preferred_clinic_id'])) : '';
        $savedService = is_string($recoveredPrefs['preferred_service_id'] ?? null) ? strtolower(trim($recoveredPrefs['preferred_service_id'])) : '';
        $savedReminders = ($recoveredPrefs['appointment_reminders_enabled'] ?? true) ? '1' : '0';
        $savedLead = isset($recoveredPrefs['reminder_lead_hours']) && $recoveredPrefs['reminder_lead_hours'] !== null
            ? (string) $recoveredPrefs['reminder_lead_hours']
            : (string) RegistrationService::DEFAULT_REMINDER_LEAD_HOURS;

        if ($savedClinic !== '' && ($preferenceCatalog['available'] ?? false) === true && !isset($preferenceCatalog['clinics'][$savedClinic])) {
            $preferenceNotice = 'Your previously selected clinic is no longer available. Please choose another clinic or leave it as No preference.';
            $savedClinic = '';
        }
        if ($savedService !== '' && ($preferenceCatalog['available'] ?? false) === true && !isset($preferenceCatalog['services'][$savedService])) {
            $preferenceNotice = trim($preferenceNotice . ' Your previously selected consultation type is no longer available. Please choose another or leave it as No preference.');
            $savedService = '';
        }

        $values['preferred_clinic_id'] = $savedClinic;
        $values['preferred_service_id'] = $savedService;
        $values['appointment_reminders_enabled'] = $savedReminders;
        $values['reminder_lead_hours'] = $savedLead;
    } elseif ($verified['pending_preferences'] === null && !$sessionMatches) {
        $preferenceNotice = 'If you selected appointment preferences on another device, review and confirm them below before completing registration.';
    }
}

if ($method === 'POST') {
    AuthService::verifyCsrf();

    foreach (['full_name', 'date_of_birth', 'gender', 'phone', 'address', 'preferred_clinic_id', 'preferred_service_id', 'reminder_lead_hours'] as $key) {
        $values[$key] = is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : '';
    }
    $values['appointment_reminders_enabled'] = isset($_POST['appointment_reminders_enabled']) ? '1' : '0';

    try {
        $profile = $registration->validateProfileFields(array_merge($values, [
            'preferences_submitted' => is_string($_POST['preferences_submitted'] ?? null) ? $_POST['preferences_submitted'] : '1',
        ]), false, $preferenceCatalog);
        $profile['user_id'] = $verified['user_id'];
        $profile['email'] = $verified['email'];

        $registration->syncRecoveryPreferences($verified['intent_id'], $verified['user_id'], $profile);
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
