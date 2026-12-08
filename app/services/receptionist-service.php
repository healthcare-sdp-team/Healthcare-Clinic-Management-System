<?php

declare(strict_types=1);

// Receptionist / clinic admin data. Every call runs with the signed-in user's token, so RLS and the
// reception_* functions apply; those functions derive the clinic from the session user, never from input.

require_once __DIR__ . '/../views/availability-shared.php';

const RECEPTION_STATUSES = [
    'pending' => 'Pending', 'confirmed' => 'Confirmed', 'in_progress' => 'In progress',
    'completed' => 'Completed', 'cancelled' => 'Cancelled', 'no_show' => 'No-show',
];
const RECEPTION_INQUIRY_STATUSES = ['open' => 'Open', 'in_progress' => 'In progress', 'resolved' => 'Resolved', 'closed' => 'Closed'];
const RECEPTION_INQUIRY_CATEGORIES = [
    'inquiry' => 'Inquiry', 'complaint' => 'Complaint', 'feedback' => 'Feedback',
    'appointment_request' => 'Appointment request',
];
const RECEPTION_VISIBILITY = [
    'awaiting_sign_in' => 'Awaiting first sign-in', 'incomplete' => 'Profile incomplete',
    'ready' => 'Ready for review', 'public' => 'Public',
];
const RECEPTION_LEAVE_STATUSES = ['pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected', 'withdrawn' => 'Withdrawn'];

function receptionSupportRequestKey(): string
{
    $bytes = random_bytes(16);
    $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
    $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
}

/** Thrown when the receptionist cannot be served: database functions missing or no clinic link. */
final class ReceptionUnavailable extends RuntimeException {}

/** Thrown for a rejected action; the message is safe to show. */
final class ReceptionActionError extends RuntimeException {}

/** Reads. @throws ReceptionUnavailable */
function receptionRpc(string $name, array $args = []): mixed
{
    try {
        return availabilityRpc($name, $args);
    } catch (SupabaseException $error) {
        if ($error->apiCode === 'P0002') {
            throw new ReceptionActionError('That record was not found at your clinic.', 404, $error);
        }
        if ($error->apiCode === '22023' && $error->apiMessage) {
            throw new ReceptionActionError($error->apiMessage, 422, $error);
        }
        throw new ReceptionUnavailable(match ($error->apiCode) {
            'PGRST202' => 'The receptionist module is not set up in the database yet. Ask the project owner to apply the receptionist migration.',
            '42501' => 'Your account is not linked to an active clinic. Ask a system administrator to assign you to your clinic.',
            default => 'The clinic data could not be loaded. Try again in a moment.',
        }, 0, $error);
    }
}

/** Writes. Database rule messages (validation, conflicts, stale versions) are shown as written. @throws ReceptionActionError */
function receptionWriteRpc(string $name, array $args = []): mixed
{
    try {
        return availabilityRpc($name, $args);
    } catch (SupabaseException $error) {
        $reference = bin2hex(random_bytes(4));
        error_log(sprintf('[reception] reference=%s rpc=%s code=%s', $reference, $name, (string) $error->apiCode));
        throw new ReceptionActionError(match (true) {
            in_array($error->apiCode, ['22023', '23514', '23505', '40001'], true) && (string) $error->apiMessage !== '' => (string) $error->apiMessage,
            $error->apiCode === 'P0002' => 'That record was not found at your clinic.',
            $error->apiCode === '23P01' => 'This overlaps another booking or request. Reload and try again.',
            $error->apiCode === '42501' => 'You do not have access to do this.',
            $error->apiCode === 'PGRST202' => 'The receptionist module is not set up in the database yet.',
            default => 'The change could not be saved (reference ' . $reference . '). Nothing was changed.',
        }, 0, $error);
    }
}

// ---------- request helpers ----------
function receptionText(array $input, string $key, int $max): string
{
    $value = is_string($input[$key] ?? null) ? trim($input[$key]) : '';
    $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $value) ?? '';
    return mb_substr($value, 0, $max);
}

function receptionUuidOrNull(array $input, string $key): ?string
{
    $value = receptionText($input, $key, 40);
    return $value === '' ? null : (availabilityUuid($value) !== null ? strtolower($value) : throw new ReceptionActionError('The request was not valid.'));
}

function receptionDateOr(array $input, string $key, string $default): string
{
    $value = receptionText($input, $key, 10);
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $date && $date->format('Y-m-d') === $value ? $value : $default;
}

function receptionToday(): DateTimeImmutable
{
    return new DateTimeImmutable('today', new DateTimeZone('Asia/Colombo'));
}

function receptionEnum(array $input, string $key, array $allowed): ?string
{
    $value = receptionText($input, $key, 30);
    return isset($allowed[$value]) ? $value : null;
}

function receptionFlash(?array $set = null): ?array
{
    if ($set !== null) {
        $_SESSION['reception_flash'] = $set;
        return null;
    }
    $flash = $_SESSION['reception_flash'] ?? null;
    unset($_SESSION['reception_flash']);
    return is_array($flash) ? $flash : null;
}

/**
 * POST handler: CSRF check, run the action, flash the result and redirect (post/redirect/get).
 * The action returns a success message, or [message, redirect path]. Errors are flashed back to $back.
 */
function receptionHandlePost(string $back, callable $action): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        return;
    }
    AuthService::verifyCsrf();
    try {
        $result = $action(receptionText($_POST, 'action', 30));
        [$message, $target] = is_array($result) ? $result : [$result, $back];
        receptionFlash(['type' => 'success', 'message' => $message]);
        authRedirect($target);
    } catch (ReceptionActionError | ReceptionUnavailable $error) {
        receptionFlash(['type' => 'error', 'message' => $error->getMessage()]);
        authRedirect($back);
    }
}

function receptionFormFields(string $action, array $fields = []): string
{
    ob_start();
    availabilityForm($action, $fields);
    return (string) ob_get_clean();
}

function receptionLocal(?string $timestamp, string $format = 'j M Y, H:i'): string
{
    return $timestamp ? availabilityLocal($timestamp)->format($format) : '';
}

// ---------- data ----------
function receptionDashboard(): array
{
    $data = receptionRpc('reception_dashboard');
    if (!is_array($data) || !is_array($data['clinic'] ?? null)) {
        throw new ReceptionUnavailable('The clinic data could not be loaded. Try again in a moment.');
    }
    return $data;
}

/**
 * Cancels this clinic's pending bookings whose time has passed (G5). Runs before the dashboard and the
 * appointments list read their data. A failure here must not block the page, so it is only logged
 * (receptionWriteRpc already logs a reference).
 */
function receptionExpireUnconfirmed(): void
{
    try {
        receptionWriteRpc('reception_expire_unconfirmed');
    } catch (ReceptionActionError) {
    }
}

/** Temporary password for a new staff account: 16 characters with upper, lower, digit and symbol. */
function receptionTemporaryPassword(): string
{
    $sets = ['ABCDEFGHJKLMNPQRSTUVWXYZ', 'abcdefghijkmnopqrstuvwxyz', '23456789', '!@#$%*?-'];
    $all = implode('', $sets);
    $chars = array_map(static fn(string $set): string => $set[random_int(0, strlen($set) - 1)], $sets);
    while (count($chars) < 16) {
        $chars[] = $all[random_int(0, strlen($all) - 1)];
    }
    for ($i = count($chars) - 1; $i > 0; $i--) {
        $j = random_int(0, $i);
        [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
    }
    return implode('', $chars);
}
