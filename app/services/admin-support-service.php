<?php

declare(strict_types=1);

// Support Inbox (system administrators). Every read and mutation goes through the admin_support_* RPCs, which enforce
// the system-administrator role and the restriction type = 'system' AND category IN (inquiry, complaint, feedback).

require_once __DIR__ . '/../views/availability-shared.php';

const ADMIN_SUPPORT_PAGE_SIZE = 10;
const ADMIN_SUPPORT_CATEGORIES = ['inquiry' => 'Inquiry', 'complaint' => 'Complaint', 'feedback' => 'Feedback'];
const ADMIN_SUPPORT_STATUS = ['open' => 'Open', 'in_progress' => 'In progress', 'resolved' => 'Resolved', 'closed' => 'Closed'];
const ADMIN_SUPPORT_FILTER_KEYS = ['q', 'category', 'status', 'from', 'to', 'sort', 'dir', 'page'];

function adminSupportIsSystemAdmin(): bool
{
    try {
        return availabilityRpc('admin_is_system_admin') === true;
    } catch (Throwable) {
        return false;
    }
}

function adminSupportText(array $input, string $key, int $max = 200): string
{
    $value = is_string($input[$key] ?? null) ? trim($input[$key]) : '';
    return mb_substr(preg_replace('/[\x00-\x08\x0B-\x1F\x7F]/', '', $value) ?? '', 0, $max);
}

function adminSupportUuid(string $value): ?string
{
    return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $value) ? strtolower($value) : null;
}

function adminSupportDate(string $value): ?DateTimeImmutable
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('Asia/Colombo'));
    return $date && $date->format('Y-m-d') === $value ? $date : null;
}

/** @throws InvalidArgumentException */
function adminSupportFilters(array $in): array
{
    $category = adminSupportText($in, 'category', 20);
    $status = adminSupportText($in, 'status', 20);
    $from = adminSupportText($in, 'from', 10);
    $to = adminSupportText($in, 'to', 10);
    if ($category !== '' && !isset(ADMIN_SUPPORT_CATEGORIES[$category])) {
        throw new InvalidArgumentException('The selected category is not valid.');
    }
    if ($status !== '' && !isset(ADMIN_SUPPORT_STATUS[$status])) {
        throw new InvalidArgumentException('The selected status is not valid.');
    }
    $fromDate = $from === '' ? null : adminSupportDate($from);
    $toDate = $to === '' ? null : adminSupportDate($to);
    if (($from !== '' && !$fromDate) || ($to !== '' && !$toDate)) {
        throw new InvalidArgumentException('Enter valid dates (YYYY-MM-DD).');
    }
    if ($fromDate && $toDate && $fromDate > $toDate) {
        throw new InvalidArgumentException('The start date must be on or before the end date.');
    }
    $sort = adminSupportText($in, 'sort', 20);
    return [
        'q' => adminSupportText($in, 'q', 100), 'category' => $category, 'status' => $status, 'from' => $from, 'to' => $to,
        'sort' => in_array($sort, ['created', 'updated', 'reference', 'subject', 'category', 'status', 'patient'], true) ? $sort : 'created',
        'dir' => adminSupportText($in, 'dir', 4) === 'asc' ? 'asc' : 'desc',
        'page' => max(1, (int) adminSupportText($in, 'page', 6)),
    ];
}

function adminSupportOverview(array $f): array
{
    $data = availabilityRpc('admin_support_overview', [
        'p_search' => $f['q'] !== '' ? $f['q'] : null, 'p_category' => $f['category'] ?: null, 'p_status' => $f['status'] ?: null,
        'p_from' => $f['from'] ?: null, 'p_to' => $f['to'] ?: null, 'p_sort' => $f['sort'], 'p_dir' => $f['dir'],
        'p_limit' => ADMIN_SUPPORT_PAGE_SIZE, 'p_offset' => ($f['page'] - 1) * ADMIN_SUPPORT_PAGE_SIZE,
    ]);
    if (!is_array($data)) {
        throw new RuntimeException('The inbox returned an unexpected response.');
    }
    return $data;
}

function adminSupportDetail(string $id): array
{
    $data = availabilityRpc('admin_support_detail', ['p_id' => $id]);
    if (!is_array($data)) {
        throw new RuntimeException('The submission returned an unexpected response.');
    }
    return $data;
}

/** Gmail compose link addressed to the patient. The subject carries the reference and subject only, never the message text. */
function adminSupportGmailUrl(array $detail): ?string
{
    $email = (string) ($detail['patient_email'] ?? '');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return null;
    }
    return 'https://mail.google.com/mail/?view=cm&fs=1&to=' . rawurlencode($email)
        . '&su=' . rawurlencode('Re: [' . $detail['reference'] . '] ' . $detail['subject']);
}

function adminSupportFlash(?array $set = null): ?array
{
    if ($set !== null) {
        $_SESSION['admin_support_flash'] = $set;
        return null;
    }
    $flash = $_SESSION['admin_support_flash'] ?? null;
    unset($_SESSION['admin_support_flash']);
    return is_array($flash) ? $flash : null;
}

/** Form key: the database ignores a repeated key, so double clicks and retries never duplicate a reply or status change. */
function adminSupportRequestKey(): string
{
    $bytes = random_bytes(16);
    $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
    $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
    $key = vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    $_SESSION['admin_support_keys'][$key] = true;
    $_SESSION['admin_support_keys'] = array_slice($_SESSION['admin_support_keys'], -30, null, true);
    return $key;
}

function adminSupportUrl(array $changes = []): string
{
    $query = array_filter(array_intersect_key($_GET, array_flip(ADMIN_SUPPORT_FILTER_KEYS)), 'is_string');
    $query = array_filter(array_replace($query, $changes), static fn($v) => $v !== null && $v !== '');
    return '/admin/support.php' . ($query ? '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986) : '');
}

/** Handles a POST (reply or status change) and returns the URL to redirect to. */
function adminSupportHandlePost(): string
{
    $id = adminSupportUuid(adminSupportText($_GET, 'id', 40));
    $action = adminSupportText($_POST, 'action', 20);
    $key = adminSupportUuid(adminSupportText($_POST, 'request_key', 40));
    $target = adminSupportUrl(['view' => 'detail', 'id' => $id]);
    if ($id === null || $key === null || !isset($_SESSION['admin_support_keys'][$key])) {
        adminSupportFlash(['type' => 'error', 'message' => 'The request was not valid or the form expired. Open the submission and try again.']);
        return $id === null ? adminSupportUrl(['view' => null, 'id' => null]) : $target;
    }
    try {
        if ($action === 'reply') {
            $body = adminSupportText($_POST, 'body', 4000);
            if ($body === '') {
                adminSupportFlash(['type' => 'error', 'message' => 'Enter the reply you sent (up to 4000 characters).']);
                return $target;
            }
            $result = availabilityRpc('admin_support_reply', [
                'p_id' => $id, 'p_body' => $body, 'p_resolve' => adminSupportText($_POST, 'resolve', 3) === '1', 'p_request_key' => $key,
            ]);
            adminSupportFlash(['type' => 'success', 'message' => ($result['duplicate'] ?? false)
                ? 'This reply was already saved.'
                : 'Reply saved and the patient was notified. Status: ' . (ADMIN_SUPPORT_STATUS[$result['status'] ?? ''] ?? 'updated') . '.']);
        } elseif ($action === 'set_status') {
            $status = adminSupportText($_POST, 'status', 20);
            if (!isset(ADMIN_SUPPORT_STATUS[$status])) {
                adminSupportFlash(['type' => 'error', 'message' => 'Choose a valid status.']);
                return $target;
            }
            $result = availabilityRpc('admin_support_set_status', ['p_id' => $id, 'p_status' => $status, 'p_request_key' => $key]);
            adminSupportFlash(['type' => 'success', 'message' => ($result['duplicate'] ?? false)
                ? 'This status change was already applied.' : 'Status updated to ' . ADMIN_SUPPORT_STATUS[$status] . '. The patient was notified.']);
        } else {
            adminSupportFlash(['type' => 'error', 'message' => 'The request was not valid.']);
        }
    } catch (SupabaseException $error) {
        error_log('[admin_support] action failed: ' . $action . ' code=' . ($error->apiCode ?? $error->getCode()));
        $known = in_array($error->apiCode ?? '', ['22023', '42501', 'P0002'], true) && $error->apiMessage;
        adminSupportFlash(['type' => 'error', 'message' => $known ? $error->apiMessage : 'The action could not be completed. Nothing was changed; please try again.']);
    }
    return $target;
}
