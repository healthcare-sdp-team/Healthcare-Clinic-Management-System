<?php

declare(strict_types=1);

// System administrator My Profile. Reuses the Manage Users helpers (step-up password check, Auth Admin API client,
// password rules). The account is always the signed-in session's account; no ID is read from, or sent to, the browser.

require_once __DIR__ . '/admin-user-service.php';

function adminProfileLoad(): array
{
    $data = availabilityRpc('admin_my_profile');
    if (!is_array($data)) {
        throw new RuntimeException('The profile returned an unexpected response.');
    }
    return $data;
}

function adminProfileFlash(?array $set = null): ?array
{
    if ($set !== null) {
        $_SESSION['admin_profile_flash'] = $set;
        return null;
    }
    $flash = $_SESSION['admin_profile_flash'] ?? null;
    unset($_SESSION['admin_profile_flash']);
    return is_array($flash) ? $flash : null;
}

/** One key per rendered form; the database ignores a repeated key, so retries never duplicate a notification. */
function adminProfileRequestKey(): string
{
    $bytes = random_bytes(16);
    $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
    $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
    $key = vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    $_SESSION['admin_profile_keys'][$key] = true;
    $_SESSION['admin_profile_keys'] = array_slice($_SESSION['admin_profile_keys'], -30, null, true);
    return $key;
}

function adminProfileRecordFailure(string $key, string $field): void
{
    try {
        availabilityRpc('admin_profile_record_failure', ['p_request_key' => $key, 'p_field' => $field]);
    } catch (Throwable) {
        error_log('[admin_profile] failure notification could not be saved');
    }
}

/** Ends the session and returns to the common login page with a one-time notice. */
function adminProfileSignOut(string $notice): never
{
    try {
        (new AuthService(SupabaseClient::fromEnvironment()))->logout();
    } catch (Throwable) {
        AuthService::clear();
    }
    AuthService::start();
    $_SESSION['registration_flash'] = $notice;
    authRedirect(AuthService::LOGIN);
    exit;
}

function adminProfileFail(string $message, string $edit = ''): string
{
    adminProfileFlash(['type' => 'error', 'message' => $message]);
    return '/admin/profile.php' . ($edit !== '' ? '?edit=' . rawurlencode($edit) : '');
}

/** Handles a POST and returns the URL to redirect to (credential changes and deactivation sign the user out instead). */
function adminProfileHandlePost(array $account): string
{
    $action = adminUsersText($_POST, 'action', 20);
    $key = adminUsersUuid(adminUsersText($_POST, 'request_key', 40));
    $done = '/admin/profile.php';
    if ($key === null || !isset($_SESSION['admin_profile_keys'][$key])) {
        return adminProfileFail('The form expired or was not valid. Please try again.');
    }
    $current = is_string($_POST['current_password'] ?? null) ? $_POST['current_password'] : '';

    try {
        if ($action === 'update_details') {
            $name = adminUsersText($_POST, 'full_name', 120);
            $contact = adminUsersText($_POST, 'contact', 30);
            $edit = adminUsersText($_POST, 'edit_field', 10) === 'contact' ? 'contact' : 'name';
            if (mb_strlen($name) < 2) {
                return adminProfileFail('Enter a full name of 2 to 120 characters.', $edit);
            }
            if ($contact !== '' && !preg_match('/^[0-9+()\-\s]{7,20}$/', $contact)) {
                return adminProfileFail('Use 7 to 20 digits, spaces, +, - or brackets for the contact number.', $edit);
            }
            $result = availabilityRpc('admin_update_profile', ['p_full_name' => $name, 'p_contact' => $contact !== '' ? $contact : null, 'p_request_key' => $key]);
            adminProfileFlash(['type' => 'success', 'message' => ($result['changed'] ?? false) ? 'Profile updated.' : (($result['duplicate'] ?? false) ? 'This update was already saved.' : 'No changes to save.')]);
            return $done;
        }

        $profile = adminProfileLoad();
        $accountId = (string) $account['id'];

        if ($action === 'change_email' || $action === 'change_password') {
            $isEmail = $action === 'change_email';
            $edit = $isEmail ? 'email' : 'password';
            $changes = [];
            if ($isEmail) {
                $new = mb_strtolower(adminUsersText($_POST, 'new_email', 254));
                if (!filter_var($new, FILTER_VALIDATE_EMAIL) || strlen($new) > 254) {
                    return adminProfileFail('Enter a valid email address.', $edit);
                }
                if ($new === mb_strtolower((string) $profile['email'])) {
                    return adminProfileFail('That is already your email address.', $edit);
                }
                if (availabilityRpc('admin_email_available', ['p_email' => $new]) !== true) {
                    return adminProfileFail('An account already uses that email address.', $edit);
                }
                $changes = ['email' => $new, 'email_confirm' => true];
            } else {
                $newPassword = is_string($_POST['new_password'] ?? null) ? $_POST['new_password'] : '';
                $confirm = is_string($_POST['confirm_password'] ?? null) ? $_POST['confirm_password'] : '';
                if ($errors = adminUsersPasswordErrors($newPassword, $confirm)) {
                    return adminProfileFail(implode(' ', $errors), $edit);
                }
                if (hash_equals($current, $newPassword)) {
                    return adminProfileFail('Choose a password that is different from your current one.', $edit);
                }
                $changes = ['password' => $newPassword];
            }
            if ($current === '' || !adminUsersStepUp((string) $profile['email'], $current)) {
                adminProfileRecordFailure($key, $edit);
                return adminProfileFail('Your current password was not accepted. Repeated failures pause this check for 10 minutes.', $edit);
            }
            [$status] = adminUsersAuthApi('PUT', '/auth/v1/admin/users/' . $accountId, $changes);
            if ($status < 200 || $status >= 300) {
                error_log('[admin_profile] credential update rejected http_status=' . $status);
                adminProfileRecordFailure($key, $edit);
                return adminProfileFail($status === 422 && !$isEmail ? 'The new password was not accepted. Choose a stronger one.'
                    : 'The change could not be completed and nothing was changed. Please try again.', $edit);
            }
            try {
                availabilityRpc('admin_profile_record_credential_change', ['p_request_key' => $key, 'p_email' => $isEmail, 'p_password' => !$isEmail]);
            } catch (Throwable) {
                error_log('[admin_profile] credential change recorded without notification');
            }
            adminProfileSignOut('Your ' . ($isEmail ? 'email address' : 'password') . ' was updated. Sign in with your new ' . ($isEmail ? 'email address' : 'password') . '.');
        }

        if ($action === 'deactivate') {
            if (adminUsersText($_POST, 'confirm', 3) !== '1') {
                return adminProfileFail('Tick the box to confirm deactivation.', 'deactivate');
            }
            if ($current === '' || !adminUsersStepUp((string) $profile['email'], $current)) {
                adminProfileRecordFailure($key, 'account');
                return adminProfileFail('Your current password was not accepted. Repeated failures pause this check for 10 minutes.', 'deactivate');
            }
            try {
                availabilityRpc('admin_deactivate_self', ['p_reason' => adminUsersText($_POST, 'reason', 500) ?: null]);
            } catch (SupabaseException $error) {
                $known = ($error->apiCode ?? '') === '22023' && $error->apiMessage;
                return adminProfileFail($known ? $error->apiMessage : 'The account could not be deactivated. Nothing was changed.', 'deactivate');
            }
            try {
                adminUsersAuthApi('PUT', '/auth/v1/admin/users/' . $accountId, ['ban_duration' => '876000h']);
            } catch (Throwable) {
                error_log('[admin_profile] sign-in ban could not be applied; the application already blocks the account');
            }
            adminProfileSignOut('Your account has been deactivated. Contact another system administrator to restore access.');
        }
        return adminProfileFail('The request was not valid.');
    } catch (SupabaseException $error) {
        error_log('[admin_profile] action failed: ' . $action . ' code=' . ($error->apiCode ?? $error->getCode()));
        $known = ($error->apiCode ?? '') === '22023' && $error->apiMessage;
        return adminProfileFail($known ? $error->apiMessage : 'The request could not be completed. Please try again.');
    } catch (RuntimeException $error) {
        error_log('[admin_profile] ' . $action . ' failed');
        return adminProfileFail($error->getMessage());
    }
}