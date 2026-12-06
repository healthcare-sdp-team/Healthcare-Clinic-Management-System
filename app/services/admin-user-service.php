<?php

declare(strict_types=1);

// Manage Users (system administrators). Database reads/writes go through the admin_user_* RPCs using the
// signed-in admin's session (RLS and role checks stay in force). The ONLY privileged call is the Supabase
// Auth Admin API (create/ban/unban/delete identity), made server-side with SUPABASE_SECRET_KEY, and only
// after the caller has been verified as a system administrator.

require_once __DIR__ . '/../views/availability-shared.php';

const ADMIN_USERS_PAGE_SIZE = 10;
const ADMIN_USERS_ROLES = [
    'patient' => 'Patient', 'doctor' => 'Doctor', 'receptionist' => 'Receptionist',
    'clinic_admin' => 'Clinic Administrator', 'system_admin' => 'System Administrator',
    'legacy_admin' => 'Administrator (not yet classified)',
];
const ADMIN_USERS_STATUS = ['active' => 'Enabled', 'inactive' => 'Deactivated'];
const ADMIN_USERS_EVENTS = ['account_created' => 'Account created', 'deactivated' => 'Account deactivated', 'reactivated' => 'Account reactivated'];

function adminUsersIsSystemAdmin(): bool
{
    try {
        return availabilityRpc('admin_is_system_admin') === true;
    } catch (Throwable) {
        return false;
    }
}

function adminUsersText(array $input, string $key, int $max = 200): string
{
    $value = is_string($input[$key] ?? null) ? trim($input[$key]) : '';
    $value = preg_replace('/[\x00-\x08\x0B-\x1F\x7F]/', '', $value) ?? '';
    return mb_substr($value, 0, $max);
}

/** Clinic names: trimmed, inner whitespace collapsed. */
function adminUsersClinicName(string $value): string
{
    return trim((string) preg_replace('/\s+/u', ' ', $value));
}

function adminUsersUuid(string $value): ?string
{
    return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $value) ? strtolower($value) : null;
}

function adminUsersDate(string $value): ?DateTimeImmutable
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('Asia/Colombo'));
    return $date && $date->format('Y-m-d') === $value ? $date : null;
}

/** Clinics as id => [name, status]. */
function adminUsersClinics(): array
{
    static $clinics = null;
    if ($clinics === null) {
        $clinics = [];
        foreach (availabilityRows('clinics', ['select' => 'id,name,status', 'order' => 'name,id']) as $row) {
            $clinics[$row['id']] = ['name' => $row['name'], 'status' => $row['status']];
        }
    }
    return $clinics;
}

/** @throws InvalidArgumentException */
function adminUsersFilters(array $in): array
{
    $role = adminUsersText($in, 'role', 30);
    $status = adminUsersText($in, 'status', 20);
    $clinic = adminUsersText($in, 'clinic', 40);
    $from = adminUsersText($in, 'from', 10);
    $to = adminUsersText($in, 'to', 10);
    if ($role !== '' && !isset(ADMIN_USERS_ROLES[$role])) {
        throw new InvalidArgumentException('The selected role is not valid.');
    }
    if ($status !== '' && !isset(ADMIN_USERS_STATUS[$status])) {
        throw new InvalidArgumentException('The selected status is not valid.');
    }
    if ($clinic !== '' && !isset(adminUsersClinics()[adminUsersUuid($clinic) ?? ''])) {
        throw new InvalidArgumentException('The selected clinic is not valid.');
    }
    $fromDate = $from === '' ? null : adminUsersDate($from);
    $toDate = $to === '' ? null : adminUsersDate($to);
    if (($from !== '' && !$fromDate) || ($to !== '' && !$toDate)) {
        throw new InvalidArgumentException('Enter valid dates (YYYY-MM-DD).');
    }
    if ($fromDate && $toDate && $fromDate > $toDate) {
        throw new InvalidArgumentException('The start date must be on or before the end date.');
    }
    $sort = adminUsersText($in, 'sort', 20);
    return [
        'q' => adminUsersText($in, 'q', 100), 'role' => $role, 'status' => $status, 'clinic' => $clinic !== '' ? adminUsersUuid($clinic) : null,
        'from' => $from, 'to' => $to,
        'sort' => in_array($sort, ['name', 'email', 'role', 'status', 'created', 'last_login'], true) ? $sort : 'created',
        'dir' => adminUsersText($in, 'dir', 4) === 'asc' ? 'asc' : 'desc',
        'page' => max(1, (int) adminUsersText($in, 'page', 6)),
    ];
}

function adminUsersOverview(array $f): array
{
    $data = availabilityRpc('admin_users_overview', [
        'p_search' => $f['q'] !== '' ? $f['q'] : null, 'p_role' => $f['role'] ?: null, 'p_status' => $f['status'] ?: null,
        'p_clinic' => $f['clinic'], 'p_from' => $f['from'] ?: null, 'p_to' => $f['to'] ?: null,
        'p_sort' => $f['sort'], 'p_dir' => $f['dir'], 'p_limit' => ADMIN_USERS_PAGE_SIZE, 'p_offset' => ($f['page'] - 1) * ADMIN_USERS_PAGE_SIZE,
    ]);
    if (!is_array($data)) {
        throw new RuntimeException('The user list returned an unexpected response.');
    }
    return $data;
}

function adminUsersDetail(string $id): array
{
    $data = availabilityRpc('admin_user_detail', ['p_account' => $id]);
    if (!is_array($data)) {
        throw new RuntimeException('The account details returned an unexpected response.');
    }
    return $data;
}

// ---------- flash messages and form state ----------
function adminUsersFlash(?array $set = null): ?array
{
    if ($set !== null) {
        $_SESSION['admin_users_flash'] = $set;
        return null;
    }
    $flash = $_SESSION['admin_users_flash'] ?? null;
    unset($_SESSION['admin_users_flash']);
    return is_array($flash) ? $flash : null;
}

function adminUsersFormState(?array $set = null): array
{
    static $state = ['errors' => [], 'values' => [], 'message' => null];
    if ($set !== null) {
        $state = $set + $state;
    }
    return $state;
}

/** One-time token that prevents a double-submitted form from running twice. */
function adminUsersRequestId(): string
{
    $id = bin2hex(random_bytes(16));
    $_SESSION['admin_users_request_ids'][$id] = true;
    $_SESSION['admin_users_request_ids'] = array_slice($_SESSION['admin_users_request_ids'], -20, null, true);
    return $id;
}

function adminUsersConsumeRequestId(string $id): bool
{
    if (!isset($_SESSION['admin_users_request_ids'][$id])) {
        return false;
    }
    unset($_SESSION['admin_users_request_ids'][$id]);
    return true;
}

// ---------- Auth Admin API (privileged, server-side only) ----------
function adminUsersSecretKey(): string
{
    $key = getenv('SUPABASE_SECRET_KEY');
    if (($key === false || trim($key) === '') && is_file(dirname(__DIR__, 2) . '/.env')) {
        foreach (@file(dirname(__DIR__, 2) . '/.env', FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            $parts = explode('=', $line, 2);
            if (count($parts) === 2 && trim($parts[0]) === 'SUPABASE_SECRET_KEY') {
                $key = trim($parts[1], " \t\"'");
            }
        }
    }
    if (!is_string($key) || trim($key) === '') {
        throw new RuntimeException('Account provisioning is not configured. Set SUPABASE_SECRET_KEY in the server .env file.');
    }
    return trim($key);
}

/** @return array{0:int,1:mixed} HTTP status and decoded JSON body. Bodies and keys are never logged. */
function adminUsersAuthApi(string $method, string $path, ?array $body = null): array
{
    $config = require __DIR__ . '/../config/supabase.php';
    $key = adminUsersSecretKey();
    if (!preg_match('~\A/auth/v1/admin/users(/[0-9a-f-]{36})?\z~', $path)) {
        throw new RuntimeException('Unsupported provisioning path.');
    }
    $headers = ['apikey: ' . $key, 'Accept: application/json', 'Content-Type: application/json'];
    if (str_starts_with($key, 'eyJ')) {
        $headers[] = 'Authorization: Bearer ' . $key;
    }
    $handle = curl_init(rtrim((string) $config['SUPABASE_URL'], '/') . $path);
    curl_setopt_array($handle, [
        CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $headers, CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 20, CURLOPT_FOLLOWLOCATION => false,
    ]);
    if ($body !== null) {
        curl_setopt($handle, CURLOPT_POSTFIELDS, json_encode($body, JSON_THROW_ON_ERROR));
    }
    $raw = curl_exec($handle);
    $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    curl_close($handle);
    if ($raw === false) {
        throw new RuntimeException('The authentication service could not be reached.');
    }
    return [$status, json_decode((string) $raw, true)];
}

function adminUsersLog(string $stage, string $reference, int $status = 0): void
{
    error_log(sprintf('[admin_users] reference=%s stage=%s http_status=%d', $reference, $stage, $status));
}

// ---------- step-up check for system administrator creation ----------
function adminUsersStepUp(string $email, #[SensitiveParameter] string $password): bool
{
    $state = $_SESSION['admin_stepup'] ?? ['count' => 0, 'until' => 0];
    if ($state['until'] > time()) {
        return false;
    }
    $ok = false;
    try {
        $session = SupabaseClient::fromEnvironment()->request('POST', '/auth/v1/token?grant_type=password', ['email' => $email, 'password' => $password]);
        $ok = is_array($session) && isset($session['access_token']);
        if ($ok) {
            try {
                SupabaseClient::fromEnvironment()->request('POST', '/auth/v1/logout', null, (string) $session['access_token']);
            } catch (Throwable) {
                // The verification session expires on its own.
            }
        }
    } catch (Throwable) {
        $ok = false;
    }
    if ($ok) {
        unset($_SESSION['admin_stepup']);
        return true;
    }
    $count = (int) $state['count'] + 1;
    $_SESSION['admin_stepup'] = ['count' => $count >= 5 ? 0 : $count, 'until' => $count >= 5 ? time() + 600 : 0];
    return false;
}

// ---------- create administrator ----------
function adminUsersPasswordErrors(#[SensitiveParameter] string $password, #[SensitiveParameter] string $confirm): array
{
    $errors = [];
    if (strlen($password) < 12 || strlen($password) > 72 || !preg_match('/[a-z]/', $password) || !preg_match('/[A-Z]/', $password) || !preg_match('/\d/', $password)) {
        $errors[] = 'Use 12 to 72 characters with upper-case, lower-case and a number.';
    }
    if (!hash_equals($password, $confirm)) {
        $errors[] = 'The passwords do not match.';
    }
    return $errors;
}

/** @return array{ok:bool,errors:array,values:array,id?:string,message?:string} */
function adminUsersCreateAdmin(array $post, array $actor): array
{
    $values = [
        'full_name' => adminUsersText($post, 'full_name', 120), 'email' => mb_strtolower(adminUsersText($post, 'email', 254)),
        'contact' => adminUsersText($post, 'contact', 30), 'level' => adminUsersText($post, 'level', 10),
        'clinic_name' => adminUsersClinicName(adminUsersText($post, 'clinic_name', 120)),
    ];
    $errors = [];
    $password = is_string($post['temp_password'] ?? null) ? $post['temp_password'] : '';
    $confirm = is_string($post['temp_password_confirm'] ?? null) ? $post['temp_password_confirm'] : '';
    $fail = static fn(array $errors, ?string $message = null): array => ['ok' => false, 'errors' => $errors, 'values' => $values, 'message' => $message];

    if (!adminUsersConsumeRequestId(adminUsersText($post, 'request_id', 40))) {
        return $fail([], 'This form was already submitted or has expired. Review the user list, then open the form again if needed.');
    }
    if (mb_strlen($values['full_name']) < 2) {
        $errors['full_name'] = 'Enter the full name (2 to 120 characters).';
    }
    if (!filter_var($values['email'], FILTER_VALIDATE_EMAIL) || strlen($values['email']) > 254) {
        $errors['email'] = 'Enter a valid email address.';
    }
    if ($values['contact'] !== '' && !preg_match('/^[0-9+()\-\s]{7,20}$/', $values['contact'])) {
        $errors['contact'] = 'Use 7 to 20 digits, spaces, +, - or brackets.';
    }
    if (!in_array($values['level'], ['clinic', 'system'], true)) {
        $errors['level'] = 'Choose Clinic Administrator or System Administrator.';
    }
    if ($values['level'] === 'clinic') {
        if (mb_strlen($values['clinic_name']) < 2) {
            $errors['clinic_name'] = 'Enter the new clinic name (2 to 120 characters).';
        } else {
            foreach (adminUsersClinics() as $clinic) {
                if (mb_strtolower(adminUsersClinicName($clinic['name'])) === mb_strtolower($values['clinic_name'])) {
                    $errors['clinic_name'] = 'A clinic with this name already exists. Each clinic has one clinic administrator account, so enter a new clinic name.';
                    break;
                }
            }
        }
    } else {
        $values['clinic_name'] = '';
    }
    if ($pw = adminUsersPasswordErrors($password, $confirm)) {
        $errors['temp_password'] = implode(' ', $pw);
    }
    if ($values['level'] === 'system') {
        if (adminUsersText($post, 'confirm_system', 3) !== '1') {
            $errors['confirm_system'] = 'Confirm that this role grants system-wide account-management access.';
        }
        $stepUp = is_string($post['stepup_password'] ?? null) ? $post['stepup_password'] : '';
        if (!isset($errors['confirm_system']) && ($stepUp === '' || !adminUsersStepUp((string) (adminUsersDetail($actor['id'])['email'] ?? ''), $stepUp))) {
            $errors['stepup_password'] = 'Your current password was not accepted. Repeated failures pause this check for 10 minutes.';
        }
    }
    if ($errors) {
        return $fail($errors);
    }

    $reference = bin2hex(random_bytes(4));
    try {
        $check = availabilityRpc('admin_precheck_new_admin', ['p_email' => $values['email']]);
        if (!is_array($check) || ($check['available'] ?? false) !== true) {
            return $fail(['email' => 'An account or sign-in identity already exists for this email. Existing accounts are never converted into administrators here.']);
        }
        [$status, $identity] = adminUsersAuthApi('POST', '/auth/v1/admin/users', [
            'email' => $values['email'], 'password' => $password, 'email_confirm' => true, 'user_metadata' => ['full_name' => $values['full_name']],
        ]);
        if ($status === 422 || $status === 409) {
            return $fail(['email' => 'An account or sign-in identity already exists for this email.']);
        }
        $newId = is_array($identity) ? adminUsersUuid((string) ($identity['id'] ?? '')) : null;
        if ($status < 200 || $status >= 300 || $newId === null) {
            adminUsersLog('create_identity', $reference, $status);
            return $fail([], 'The sign-in identity could not be created (reference ' . $reference . '). Nothing was saved. Check the password rules and try again.');
        }
        try {
            availabilityRpc('admin_register_new_admin', [
                'p_account' => $newId, 'p_full_name' => $values['full_name'], 'p_contact' => $values['contact'] ?: null,
                'p_level' => $values['level'], 'p_clinic_name' => $values['clinic_name'] !== '' ? $values['clinic_name'] : null,
            ]);
        } catch (Throwable $error) {
            adminUsersLog('register_records', $reference, $error instanceof SupabaseException ? $error->getCode() : 0);
            [$cleanup] = adminUsersAuthApi('DELETE', '/auth/v1/admin/users/' . $newId);
            adminUsersLog('cleanup_identity', $reference, $cleanup);
            $apiMessage = $error instanceof SupabaseException && ($error->apiCode ?? '') === '22023' ? (string) $error->apiMessage : '';
            if ($cleanup >= 200 && $cleanup < 300 && $apiMessage !== '' && str_contains($apiMessage, 'clinic')) {
                return $fail(['clinic_name' => $apiMessage]);
            }
            return $fail([], $cleanup >= 200 && $cleanup < 300
                ? 'The account could not be completed and the new sign-in identity was removed. No privileges were granted (reference ' . $reference . '). Try again.'
                : 'The account could not be completed and cleanup also failed. The identity has no application access. Quote reference ' . $reference . ' to the developers.');
        }
    } catch (SupabaseException) {
        adminUsersLog('database', $reference);
        return $fail([], 'The account could not be created because the database request failed (reference ' . $reference . '). Nothing was granted.');
    } catch (RuntimeException $error) {
        adminUsersLog('provisioning', $reference);
        return $fail([], $error->getMessage());
    }
    return ['ok' => true, 'errors' => [], 'values' => [], 'id' => $newId,
        'message' => 'Account created' . ($values['level'] === 'clinic' ? ' and the clinic "' . $values['clinic_name'] . '" was added to the system' : '')
            . '. A welcome notification was saved for the new administrator. Share the temporary password through a secure channel; it is not stored or shown again, and the user must change it at first sign-in.'];
}

// ---------- deactivate / reactivate ----------
/** @return array{ok:bool,message:string,warning?:string} */
function adminUsersChangeStatus(string $id, string $action, string $reason): array
{
    $reference = bin2hex(random_bytes(4));
    $deactivate = $action === 'deactivate';
    try {
        if (!$deactivate) {
            [$unban] = adminUsersAuthApi('PUT', '/auth/v1/admin/users/' . $id, ['ban_duration' => 'none']);
            if ($unban < 200 || $unban >= 300) {
                adminUsersLog('unban', $reference, $unban);
                return ['ok' => false, 'message' => 'Access could not be restored in the authentication service (reference ' . $reference . '). Nothing was changed.'];
            }
        }
        availabilityRpc('admin_set_account_status', ['p_account' => $id, 'p_status' => $deactivate ? 'inactive' : 'active', 'p_reason' => $reason]);
    } catch (SupabaseException $error) {
        adminUsersLog('set_status', $reference, $error->getCode());
        $message = in_array($error->apiCode ?? '', ['22023', '42501', 'P0002'], true) && $error->apiMessage ? $error->apiMessage : 'The account status could not be changed (reference ' . $reference . ').';
        return ['ok' => false, 'message' => $message];
    } catch (RuntimeException $error) {
        adminUsersLog('provisioning', $reference);
        return ['ok' => false, 'message' => $error->getMessage()];
    }
    $warning = null;
    if ($deactivate) {
        try {
            [$ban] = adminUsersAuthApi('PUT', '/auth/v1/admin/users/' . $id, ['ban_duration' => '876000h']);
            if ($ban < 200 || $ban >= 300) {
                adminUsersLog('ban', $reference, $ban);
                $warning = 'The account is deactivated and blocked by the application, but the sign-in service ban could not be applied (reference ' . $reference . ').';
            }
        } catch (RuntimeException) {
            $warning = 'The account is deactivated and blocked by the application, but the sign-in service ban could not be applied (reference ' . $reference . ').';
        }
    }
    return ['ok' => true, 'message' => $deactivate
        ? 'Account deactivated. Sign-in and existing sessions are blocked; history and records are kept.'
        : 'Account reactivated. The user must sign in again; schedules, appointments and assignments were not changed.'] + ($warning ? ['warning' => $warning] : []);
}

/** Handles a POST. Returns a redirect URL on success, or null to re-render the form with errors. */
function adminUsersHandlePost(array $actor): ?string
{
    $action = adminUsersText($_POST, 'action', 20);
    if ($action === 'create_admin') {
        $result = adminUsersCreateAdmin($_POST, $actor);
        if ($result['ok']) {
            adminUsersFlash(['type' => 'success', 'message' => $result['message']]);
            return '/admin/users.php?view=detail&account=' . rawurlencode($result['id']);
        }
        adminUsersFormState(['errors' => $result['errors'], 'values' => $result['values'], 'message' => $result['message'] ?? null]);
        return null;
    }
    if ($action === 'set_status') {
        $id = adminUsersUuid(adminUsersText($_POST, 'account', 40));
        $do = adminUsersText($_POST, 'do', 12);
        $reason = adminUsersText($_POST, 'reason', 500);
        $errors = [];
        if ($id === null || !in_array($do, ['deactivate', 'reactivate'], true)) {
            adminUsersFormState(['message' => 'The request was not valid.']);
            return null;
        }
        if (!adminUsersConsumeRequestId(adminUsersText($_POST, 'request_id', 40))) {
            adminUsersFormState(['message' => 'This form was already submitted or has expired. Check the account status below.']);
            return '/admin/users.php?view=detail&account=' . rawurlencode($id);
        }
        if (mb_strlen($reason) < 5) {
            $errors['reason'] = 'Enter a reason of at least 5 characters.';
        }
        if (adminUsersText($_POST, 'confirm', 3) !== '1') {
            $errors['confirm'] = 'Tick the box to confirm.';
        }
        if ($errors) {
            adminUsersFormState(['errors' => $errors, 'values' => ['reason' => $reason]]);
            $_SESSION['admin_users_request_ids'][adminUsersText($_POST, 'request_id', 40)] = true;
            return null;
        }
        $result = adminUsersChangeStatus($id, $do, $reason);
        adminUsersFlash(['type' => $result['ok'] ? 'success' : 'error', 'message' => $result['message'], 'warning' => $result['warning'] ?? null]);
        return '/admin/users.php?view=detail&account=' . rawurlencode($id);
    }
    adminUsersFormState(['message' => 'The request was not valid.']);
    return null;
}