<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth-guard.php';
require_once __DIR__ . '/../../app/services/login-limiter.php';
require_once __DIR__ . '/../../app/services/registration-limiter.php';
require_once __DIR__ . '/../../app/services/registration-service.php';
require_once __DIR__ . '/../../app/views/auth/shell.php';

function loginDisplayName(
    SupabaseClient $client,
    array $account,
    #[SensitiveParameter] string $access
): string {
    $table = match ($account['role']) {
        'doctor' => 'doctor_profiles',
        'patient' => 'patient_profiles',
        default => null,
    };

    if ($table !== null && !$account['must_change_password']) {
        try {
            $rows = $client->request(
                'GET',
                '/rest/v1/' . $table . '?' . http_build_query([
                    'select' => 'full_name',
                    'account_id' => 'eq.' . $account['id'],
                    'limit' => 1,
                ]),
                null,
                $access
            );

            $name = $rows[0]['full_name'] ?? null;

            if (is_string($name) && trim($name) !== '') {
                return trim($name);
            }
        } catch (SupabaseException | JsonException) {
            // The authenticated identity can still supply the greeting.
        }
    }

    try {
        $identity = $client->request(
            'GET',
            '/auth/v1/user',
            null,
            $access
        );

        if (($identity['id'] ?? null) === $account['id']) {
            foreach (['full_name', 'name'] as $field) {
                $name = $identity['app_metadata'][$field]
                    ?? $identity['user_metadata'][$field]
                    ?? null;

                if (is_string($name) && trim($name) !== '') {
                    return trim($name);
                }
            }
        }
    } catch (SupabaseException | JsonException) {
        // A missing display name must not interrupt an established session.
    }

    return '';
}

function sendLoginResult(
    array $result,
    int $status = 200
): never {
    http_response_code($status);

    header('Content-Type: application/json; charset=utf-8');

    echo json_encode(
        $result,
        JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR
    );

    exit;
}

AuthService::start();

// Preserve patient-specific login routing.
$patientEntry = ($_GET['patient'] ?? null) === '1';

$loginAction = $patientEntry
    ? AuthService::PATIENT_LOGIN
    : AuthService::LOGIN;

$method = $_SERVER['REQUEST_METHOD'];

if (!in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST', true, 405);
    exit;
}

$action = is_string($_POST['action'] ?? null)
    ? $_POST['action']
    : 'login';

// AJAX login support for shared SweetAlert2 notifications.
$jsonLogin = $method === 'POST'
    && $action !== 'resend_verification'
    && ($_SERVER['HTTP_ACCEPT'] ?? '') === 'application/json';

// Handle existing authenticated sessions.
if (isset($_SESSION['auth'])) {
    if ($jsonLogin) {
        AuthService::verifyCsrf();

        $account = requireAccount(
            api: true,
            allowRestricted: true
        );

        sendLoginResult([
            'result' => 'success',
            'fullName' => loginDisplayName(
                authGuardClient(),
                $account,
                $_SESSION['auth']['access']
            ),
            'destination' => AuthService::destination($account),
        ]);
    }

    authRedirect(
        AuthService::destination(
            requireAccount(allowRestricted: true)
        )
    );
}

// Default login feedback values.
$error = '';
$notice = '';
$passwordResetSuccess = false;
$showResendVerification = false;
$resendCooldownSeconds = 0;

// Password reset success feedback.
if (
    !$patientEntry
    && $method === 'GET'
    && !empty($_SESSION['password_reset_success'])
) {
    $passwordResetSuccess = true;

    $notice = 'Your password has been updated successfully. You can now sign in using your new password.';

    unset($_SESSION['password_reset_success']);
}

// Registration feedback.
if (
    $method === 'GET'
    && is_string($_SESSION['registration_flash'] ?? null)
) {
    $notice = trim($_SESSION['registration_flash']);

    unset($_SESSION['registration_flash']);
}

$email = '';

if ($method === 'POST') {
    AuthService::verifyCsrf();

    // Resend verification email.
    if ($action === 'resend_verification') {
        if ($patientEntry) {
            http_response_code(400);
            exit('Invalid sign-in request.');
        }

        $rawEmail = is_string($_POST['email'] ?? null)
            ? trim($_POST['email'])
            : (
                is_string($_SESSION['resend_verification_email'] ?? null)
                    ? trim($_SESSION['resend_verification_email'])
                    : ''
            );

        $email = substr($rawEmail, 0, 254);

        $showResendVerification = true;

        if (
            $email === ''
            || !filter_var($email, FILTER_VALIDATE_EMAIL)
        ) {
            $error = 'Enter a valid email address to request verification.';

            http_response_code(422);
        } else {
            $_SESSION['resend_verification_email'] = $email;

            $clientIp = is_string($_SERVER['REMOTE_ADDR'] ?? null)
                ? $_SERVER['REMOTE_ADDR']
                : '0.0.0.0';

            $remaining = RegistrationLimiter::checkAndRecordResend(
                $clientIp,
                $email,
                60
            );

            if ($remaining === 0) {
                (new RegistrationService())
                    ->resendVerificationEmail($email);

                $resendCooldownSeconds = 60;
            } else {
                $resendCooldownSeconds = $remaining;
            }

            $notice = 'If your account is eligible for verification, a confirmation email will be sent. Please check your inbox and spam folder.';
        }
    } else {
        // Standard login for all supported roles.
        $email = is_string($_POST['email'] ?? null)
            ? substr(trim($_POST['email']), 0, 254)
            : '';

        $service = null;

        try {
            [$email, $password] = AuthService::credentials($_POST);

            $client = SupabaseClient::fromEnvironment();

            $service = new AuthService($client);

            // Preserve the patient-specific role restriction.
            $account = LoginLimiter::attempt(
                $email,
                static fn (): array => $service->login(
                    $email,
                    $password,
                    $patientEntry ? 'patient' : null
                )
            );

            // Return authenticated user details for SweetAlert2.
            if ($jsonLogin) {
                sendLoginResult([
                    'result' => 'success',
                    'fullName' => loginDisplayName(
                        $client,
                        $account,
                        $_SESSION['auth']['access']
                    ),
                    'destination' => AuthService::destination($account),
                ]);
            }

            // Preserve standard non-AJAX login behaviour.
            authRedirect(
                AuthService::destination($account)
            );
        } catch (InvalidArgumentException $exception) {
            http_response_code(422);

            $error = $exception->getMessage();
        } catch (AuthDenied $exception) {
            $error = 'Unable to sign in. Check your details or try again later.';

            // Preserve registration recovery restrictions.
            if (!$patientEntry) {
                try {
                    $recovery = (new RegistrationService())
                        ->authenticateForRecovery($email, $password);

                    session_regenerate_id(true);

                    $_SESSION['registration_recovery'] = [
                        'user_id' => $recovery['user_id'],
                        'email' => $recovery['email'],
                        'access_token' => $recovery['access_token'],
                        'refresh_token' => $recovery['refresh_token'],
                        'expires_in' => $recovery['expires_in'],
                        'started_at' => time(),
                    ];

                    // Preserve AJAX registration recovery.
                    if ($jsonLogin) {
                        sendLoginResult([
                            'result' => 'recovery',
                            'destination' => '/auth/complete-registration.php',
                        ]);
                    }

                    authRedirect(
                        '/auth/complete-registration.php'
                    );
                } catch (RegistrationSupabaseException) {
                    // Keep the original generic sign-in error.
                }
            }
        } catch (SupabaseException $exception) {
            // Preserve email verification restrictions.
            if (
                !$patientEntry
                && $exception->apiCode === 'email_not_confirmed'
            ) {
                $error = 'Your email address has not been verified. Please check your inbox or request a new verification email.';

                $showResendVerification = true;

                $_SESSION['resend_verification_email'] = $email;
            } elseif (
                in_array(
                    $exception->getCode(),
                    [400, 401, 403, 422, 429],
                    true
                )
            ) {
                $error = 'Unable to sign in. Check your details or try again later.';
            } else {
                http_response_code(503);

                $error = 'Sign-in is temporarily unavailable. Try again later.';
            }
        } catch (RuntimeException | JsonException) {
            // Clear incomplete authenticated sessions.
            if (
                isset($_SESSION['auth'])
                && $service !== null
            ) {
                $service->logout();

                AuthService::start();
            }

            http_response_code(503);

            $error = 'Sign-in is temporarily unavailable. Try again later.';
        }

        // Return login errors for SweetAlert2 notifications.
        if ($jsonLogin) {
            sendLoginResult([
                'result' => 'error',
                'message' => $error,
                'showResendVerification' => $showResendVerification,
                'email' => $email,
                'csrf' => AuthService::csrf(),
            ], http_response_code() >= 400
                ? http_response_code()
                : 401
            );
        }
    }
}

// Render the shared login page.
require __DIR__ . '/../../app/views/auth/login.php';