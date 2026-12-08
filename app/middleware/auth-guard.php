<?php

declare(strict_types=1);

require_once __DIR__ . '/../services/auth-service.php';

function authGuardClient(?SupabaseClient $set = null, bool $clear = false): ?SupabaseClient
{
    static $client = null;
    if ($clear) {
        $client = null;
        return null;
    }
    if ($set !== null) {
        $client = $set;
    }
    return $client;
}

function authRedirect(string $path): never
{
    header('Location: ' . $path, true, 303);
    exit;
}

/** API callers must pass api: true to receive an HTTP denial instead of a redirect. */
function requireAccount(?string $role = null, bool $api = false, bool $allowRestricted = false): array
{
    AuthService::start();
    authGuardClient(null, true);
    $client = null;
    try {
        if (!isset($_SESSION['auth'])) {
            throw new AuthDenied();
        }
        $client = SupabaseClient::fromEnvironment();
        $account = (new AuthService($client))->current();
    } catch (AuthDenied | SupabaseException) {
        authGuardClient(null, true);
        if (isset($_SESSION['auth'])) {
            AuthService::clear();
        }
        if (!$api) {
            authRedirect($role === 'patient' ? AuthService::PATIENT_LOGIN : AuthService::LOGIN);
        }
        http_response_code(401);
        exit('Authentication required.');
    }
    if ($account['must_change_password'] && !$allowRestricted) {
        authGuardClient(null, true);
        if (!$api) {
            authRedirect(AuthService::RESTRICTED);
        }
        http_response_code(403);
        exit('Password change required.');
    }
    if ($role !== null && $role !== $account['role']) {
        authGuardClient(null, true);
        http_response_code(403);
        exit('Access denied.');
    }
    if ($role === 'patient') {
        $_SESSION['auth']['patient_entry'] = true;
    }
    authGuardClient($client);
    return $account;
}

