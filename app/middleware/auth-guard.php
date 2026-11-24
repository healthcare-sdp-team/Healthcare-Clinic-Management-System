<?php

declare(strict_types=1);

require_once __DIR__ . '/../services/auth-service.php';

function authRedirect(string $path): never
{
    header('Location: ' . $path, true, 303);
    exit;
}

/** API callers must pass api: true to receive an HTTP denial instead of a redirect. */
function requireAccount(?string $role = null, bool $api = false, bool $allowRestricted = false): array
{
    AuthService::start();
    try {
        $account = isset($_SESSION['auth'])
            ? (new AuthService(SupabaseClient::fromEnvironment()))->current()
            : throw new AuthDenied();
    } catch (AuthDenied | SupabaseException) {
        if (isset($_SESSION['auth'])) {
            AuthService::clear();
        }
        if (!$api) {
            authRedirect(AuthService::LOGIN);
        }
        http_response_code(401);
        exit('Authentication required.');
    }
    if ($account['must_change_password'] && !$allowRestricted) {
        if (!$api) {
            authRedirect(AuthService::RESTRICTED);
        }
        http_response_code(403);
        exit('Password change required.');
    }
    if ($role !== null && $role !== $account['role']) {
        http_response_code(403);
        exit('Access denied.');
    }
    return $account;
}

