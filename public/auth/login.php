<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth-guard.php';
require_once __DIR__ . '/../../app/services/login-limiter.php';
require_once __DIR__ . '/../../app/views/auth/shell.php';

AuthService::start();
$method = $_SERVER['REQUEST_METHOD'];
if (!in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST', true, 405);
    exit;
}
if (isset($_SESSION['auth'])) {
    authRedirect(AuthService::destination(requireAccount(allowRestricted: true)));
}

$error = '';
$email = '';
if ($method === 'POST') {
    AuthService::verifyCsrf();
    $email = is_string($_POST['email'] ?? null) ? substr(trim($_POST['email']), 0, 254) : '';
    try {
        [$email, $password] = AuthService::credentials($_POST);
        $service = new AuthService(SupabaseClient::fromEnvironment());
        $account = LoginLimiter::attempt($email, static fn (): array => $service->login($email, $password));
        authRedirect(AuthService::destination($account));
    } catch (InvalidArgumentException $exception) {
        http_response_code(422);
        $error = $exception->getMessage();
    } catch (AuthDenied | SupabaseException $exception) {
        if ($exception instanceof AuthDenied || in_array($exception->getCode(), [400, 401, 403, 422, 429], true)) {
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

require __DIR__ . '/../../app/views/auth/login.php';

