<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth-guard.php';
require_once __DIR__ . '/../../app/views/auth/shell.php';
require_once __DIR__ . '/../../app/services/auth-service.php';
require_once __DIR__ . '/../../app/services/supabase-client.php';
require_once __DIR__ . '/../../app/services/registration-service.php';
require_once __DIR__ . '/../../app/services/registration-limiter.php';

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
$success = '';
$step = 'form';

$registration = $registrationService ?? new RegistrationService();
$preferenceCatalog = $registration->getEligiblePreferenceOptions();

$values = [
    'full_name' => '',
    'date_of_birth' => '',
    'gender' => '',
    'phone' => '',
    'email' => '',
    'address' => '',
    'preferred_clinic_id' => '',
    'preferred_service_id' => '',
    'appointment_reminders_enabled' => '1',
    'reminder_lead_hours' => (string) RegistrationService::DEFAULT_REMINDER_LEAD_HOURS,
];

if ($method === 'POST') {
    $contentLength = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
    if ($contentLength > 16384) {
        http_response_code(413);
        exit('Request payload too large.');
    }

    AuthService::verifyCsrf();

    foreach (['full_name', 'date_of_birth', 'gender', 'phone', 'email', 'address', 'preferred_clinic_id', 'preferred_service_id', 'reminder_lead_hours'] as $key) {
        $values[$key] = is_string($_POST[$key] ?? null)
            ? trim($_POST[$key])
            : '';
    }
    $values['appointment_reminders_enabled'] = isset($_POST['appointment_reminders_enabled']) ? '1' : '0';

    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $confirmPassword = is_string($_POST['confirm_password'] ?? null) ? $_POST['confirm_password'] : '';

    $input = array_merge($values, [
        'preferences_submitted' => is_string($_POST['preferences_submitted'] ?? null) ? $_POST['preferences_submitted'] : '1',
        'password' => $password,
        'confirm_password' => $confirmPassword,
    ]);

    $validated = null;

    try {
        $validated = $registration->validate($input, $preferenceCatalog);
    } catch (RegistrationValidationException $exception) {
        $errors = $exception->getErrors();
        $error = $errors !== [] ? reset($errors) : 'Validation failed. Please check your input.';
        http_response_code(422);
    }

    if ($error === '' && $validated !== null) {
        try {
            $clientIp = is_string($_SERVER['REMOTE_ADDR'] ?? null) ? $_SERVER['REMOTE_ADDR'] : '0.0.0.0';
            RegistrationLimiter::checkAndRecord($clientIp, strtolower($validated['email']));

            $email = strtolower($validated['email']);
            $attempt = $_SESSION['direct_registration_attempt'] ?? [];
            if (($attempt['email'] ?? null) !== $email) {
                $attempt = ['email' => $email, 'id' => $registration->generateIntentId()];
                $_SESSION['direct_registration_attempt'] = $attempt;
            }
            $registration->registerDirect($validated, $attempt['id']);
            unset($_SESSION['direct_registration_attempt']);
            $_SESSION['registration_flash'] = 'Your Patient account is ready. Sign in to continue.';
            authRedirect(AuthService::PATIENT_LOGIN);
        } catch (RegistrationRateLimitException $exception) {
            $error = $exception->getMessage();
            http_response_code(429);
        } catch (RegistrationSupabaseException $exception) {
            $statusCode = $exception->getCode();
            if ($statusCode === 409 || $statusCode === 422) {
                unset($_SESSION['direct_registration_attempt']);
                $error = 'Registration could not be completed. If you are resuming an earlier signup, use the same email, password and appointment preferences. If you already have an account, sign in.';
                http_response_code(422);
            } elseif ($statusCode === 503 || $statusCode === 504) {
                $error = 'Registration could not be completed right now. Submit the form again with the same email and password to resume.';
                http_response_code(503);
            } else {
                $error = 'Registration failed. Please try again.';
                http_response_code($statusCode >= 400 && $statusCode < 600 ? $statusCode : 500);
            }
        } catch (RuntimeException $exception) {
            $error = 'Registration failed. Please try again.';
            http_response_code(500);
        }
    }
}

require __DIR__ . '/../../app/views/auth/register.php';
