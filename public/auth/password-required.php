<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth-guard.php';
require_once __DIR__ . '/../../app/views/auth/shell.php';

$method = $_SERVER['REQUEST_METHOD'];
if (!in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST', true, 405);
    exit;
}
$async = $method === 'POST' && ($_SERVER['HTTP_ACCEPT'] ?? '') === 'application/json';
$respond = static function (array $body, int $status = 200): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($body, JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    exit;
};
$account = requireAccount(api: $async, allowRestricted: true);
if (!$account['must_change_password']) {
    if ($async) {
        $respond(['message' => 'Password setup is no longer required for this account.'], 409);
    }
    authRedirect(AuthService::destination($account));
}

$error = '';
if ($method === 'POST') {
    AuthService::verifyCsrf();
    unset($_SESSION['csrf']);
    $reference = bin2hex(random_bytes(8));
    header('X-Clinic-Password-Setup-Reference: ' . $reference);
    try {
        [$current, $new] = AuthService::firstLoginPasswords($_POST);
        $service = new AuthService(authGuardClient());
        $service->changeFirstLoginPassword($current, $new, $reference);
        if ($async) {
            $respond(['destination' => AuthService::LOGIN]);
        }
        authRedirect(AuthService::LOGIN);
    } catch (InvalidArgumentException $failure) {
        http_response_code(422);
        $error = $failure->getMessage();
    } catch (AuthDenied) {
        if (!$async && !isset($_SESSION['auth'])) {
            authRedirect(AuthService::LOGIN);
        }
        http_response_code(429);
        $error = 'Password setup is temporarily unavailable for this account. Wait before trying again or sign out.';
    } catch (PasswordCompletionPreflightException) {
        http_response_code(503);
        $error = 'Password setup is temporarily unavailable. No password change was attempted. Contact support with reference ' . $reference . '.';
    } catch (SupabaseException $failure) {
        $status = $failure->getCode();
        if ($failure->getMessage() === 'The current password is incorrect.') {
            http_response_code(422);
            $error = 'The current password is incorrect.';
        } elseif ($status === 422) {
            http_response_code(422);
            $error = 'The password update was declined. Check your current password and choose a new password that meets the password policy.';
        } elseif ($status === 409) {
            http_response_code(409);
            $error = 'Setup could not be confirmed. If your password was updated, use it as the current password and choose a different new password when retrying.';
        } else {
            http_response_code($status === 429 ? 429 : 503);
            $error = 'Password setup could not be confirmed. If your password was already updated, use the updated password to sign in or retry. Otherwise, use your temporary password.';
        }
    } catch (RuntimeException | JsonException) {
        http_response_code(503);
        $error = 'Password setup is temporarily unavailable. Try again later.';
    }
    if (session_status() !== PHP_SESSION_ACTIVE) {
        AuthService::start();
    }
    if ($async) {
        $respond(['message' => $error, 'csrf' => AuthService::csrf()], http_response_code());
    }
}
require __DIR__ . '/../../app/views/auth/password-change.php';

