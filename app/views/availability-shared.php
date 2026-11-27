<?php

declare(strict_types=1);

require_once __DIR__ . '/../components/layout/dashboard-layout.php';
require_once __DIR__ . '/../components/ui/button.php';
require_once __DIR__ . '/../components/ui/calendar.php';
require_once __DIR__ . '/../components/ui/stat-card.php';

function availabilityRequest(string $method, string $path, array|object|null $body = null): mixed
{
    static $client;
    $client ??= SupabaseClient::fromEnvironment();
    return $client->request($method, '/rest/v1/' . $path, $body, $_SESSION['auth']['access']);
}

function availabilityRows(string $table, array $query = []): array
{
    $rows = [];
    for ($offset = 0; ; $offset += 500) {
        $page = availabilityRequest('GET', $table . '?' . http_build_query(
            $query + ['order' => 'id', 'limit' => 500, 'offset' => $offset]
        ));
        array_push($rows, ...$page);
        if (count($page) < 500) {
            return $rows;
        }
    }
}

function availabilityRpc(string $name, array $args = []): mixed
{
    return availabilityRequest('POST', 'rpc/' . $name, $args ?: (object) []);
}

function availabilityField(string $name, string $default = ''): string
{
    return is_string($_POST[$name] ?? null) ? trim($_POST[$name]) : $default;
}

function availabilityQuery(string $name, string $default = ''): string
{
    return is_string($_GET[$name] ?? null) ? $_GET[$name] : $default;
}

function availabilityDate(string $day): DateTimeImmutable
{
    return new DateTimeImmutable(calendarDate($day, true) ?? 'today', new DateTimeZone('Asia/Colombo'));
}

function availabilityLocal(string $timestamp): DateTimeImmutable
{
    return (new DateTimeImmutable($timestamp))->setTimezone(new DateTimeZone('Asia/Colombo'));
}

function availabilityUuid(string $value): ?string
{
    return preg_match('/\A[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\z/i', $value) ? $value : null;
}

function availabilityError(SupabaseException $error): string
{
    $message = $error->apiMessage ?? '';
    if (in_array($error->apiCode, ['23514', '22023', '40001'], true)
        && preg_match('/\A(Resolve|Update|Select|Use|Removing|Past|Cannot|Schedule|Conflicting|Break|Active|Invalid|Edit|Create|An active|A rejection|The leave|Slot unavailable|Clinic unavailable|Appointment|Reschedule|Assignment|Doctor is|Clinic service)\b/', $message)) {
        return $message;
    }
    if (in_array($error->apiCode, ['23P01', '23505'], true)) {
        return 'This selection overlaps another booking or request. Refresh and choose another time.';
    }
    if (in_array($error->apiCode, ['23514', '22007', '22P02', '22023', '23502'], true)) {
        return 'Check the required fields and make sure the time ranges and breaks are valid and do not overlap.';
    }
    return 'The scheduling request could not be completed. Refresh and try again.';
}

function availabilityWrite(string $path, callable $action): ?string
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        return null;
    }
    AuthService::verifyCsrf();
    try {
        $notice = $action(availabilityField('action'));
        $_SESSION['availability_notice'] = is_string($notice) ? $notice : 'Changes saved.';
        authRedirect($path . (empty($_GET) ? '' : '?' . http_build_query($_GET)));
    } catch (SupabaseException $error) {
        return availabilityError($error);
    }
}

function availabilityForm(string $action, array $fields = []): void
{
    $identity = ['csrf' => AuthService::csrf()];
    if ($action !== '') {
        $identity['action'] = $action;
    }
    foreach ($identity + $fields as $name => $value) {
        echo '<input type="hidden" name="' . dashboardEscape($name) . '" value="' . dashboardEscape((string) $value) . '">';
    }
}

function availabilityButton(string $label, string $variant = 'primary'): string
{
    return renderButton(['text' => $label, 'type' => 'submit', 'variant' => $variant, 'size' => 'small']);
}

function availabilityOptions(array $options, string $selected): void
{
    foreach ($options as $value => $label) {
        echo '<option value="' . dashboardEscape((string) $value) . '"' . ((string) $value === $selected ? ' selected' : '')
            . '>' . dashboardEscape((string) $label) . '</option>';
    }
}

function availabilityPeriods(string $field): array
{
    $rows = [];
    foreach ((array) ($_POST[$field . '_start'] ?? []) as $index => $start) {
        $end = $_POST[$field . '_end'][$index] ?? '';
        if (is_string($start) && is_string($end) && ($start !== '' || $end !== '')) {
            $rows[] = ['start' => $start, 'end' => $end];
        }
    }
    return $rows;
}

function availabilityPeriodEditor(string $field, string $label, array $periods): void
{
    $row = static function (array $period) use ($field, $label): void {
        ?>
        <div class="av-period" data-period>
            <label><?= dashboardEscape($label) ?> start <input type="time" name="<?= $field ?>_start[]" value="<?= dashboardEscape(substr($period['start'] ?? '', 0, 5)) ?>"></label>
            <label><?= dashboardEscape($label) ?> end <input type="time" name="<?= $field ?>_end[]" value="<?= dashboardEscape(substr($period['end'] ?? '', 0, 5)) ?>"></label>
            <button class="ui-btn ui-btn--ghost ui-btn--small" type="button" data-remove-period>Remove</button>
        </div>
        <?php
    };
    ?>
    <div data-period-editor>
        <div data-period-list><?php foreach ($periods as $period) { $row($period); } ?></div>
        <template><?php $row([]); ?></template>
        <button class="ui-btn ui-btn--outline ui-btn--small" type="button" data-add-period>Add <?= dashboardEscape(strtolower($label)) ?></button>
    </div>
    <?php
}

function availabilityTimes(array $periods): string
{
    return implode(', ', array_map(static fn(array $p): string => substr($p['start'], 0, 5) . '–' . substr($p['end'], 0, 5), $periods));
}

function availabilityLeaveSlots(string $doctor, ?string $clinic, string $start, string $end, bool $conflictsOnly): array
{
    $query = [
        'doctor_id' => 'eq.' . $doctor,
        'select' => 'id,clinic_id,start_at,end_at,status,hold_expires_at',
        'and' => '(start_at.gte.' . availabilityDate($start)->format(DATE_ATOM)
            . ',start_at.lt.' . availabilityDate($end)->modify('+1 day')->format(DATE_ATOM) . ')',
        'status' => $conflictsOnly ? 'in.(booked,held)' : 'neq.expired',
        'order' => 'start_at,id',
    ];
    if ($clinic !== null) {
        $query['clinic_id'] = 'eq.' . $clinic;
    }
    return array_values(array_filter(availabilityRows('appointment_slots', $query), static fn(array $slot): bool =>
        $slot['status'] !== 'held' || availabilityLocal($slot['hold_expires_at']) > new DateTimeImmutable()));
}

function availabilityShell(string $role, string $page, string $title, string $description, string $content, ?string $error): void
{
    $escape = 'dashboardEscape';
    $notice = $_SESSION['availability_notice'] ?? '';
    $passwordChanged = $_SESSION['password_change_notice'] ?? false;
    unset($_SESSION['availability_notice'], $_SESSION['password_change_notice']);
    $feedback = $error !== null
        ? '<p class="av-message av-error" role="alert">' . $escape($error) . '</p>'
        : ($notice ? '<p class="av-message" role="status">' . $escape($notice) . '</p>' : '');
    if ($passwordChanged) {
        $feedback .= '<p class="av-message" role="status">Your password has been updated successfully.</p>';
    }
    ?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $escape($title) ?> | Healthcare Clinic</title>
    <link rel="stylesheet" href="/assets/css/theme.css">
    <link rel="stylesheet" href="/assets/css/components.css">
    <link rel="stylesheet" href="/assets/css/layout.css">
    <link rel="stylesheet" href="/assets/css/availability.css">
    <?php if (($role === 'doctor' && in_array($page, ['appointments', 'dashboard', 'consultations'], true))
        || ($role === 'patient' && $page === 'appointments')): ?>
    <link rel="stylesheet" href="/assets/css/doctor-appointments.css">
    <?php endif; ?>
    <script defer src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js"></script>
    <script defer src="/assets/js/layout.js"></script>
    <?php if ($role === 'doctor' && $page === 'appointments'): ?>
    <script defer src="/assets/js/doctor-appointments.js"></script>
    <?php elseif ($page !== 'dashboard' || $role !== 'doctor'): ?>
    <script defer src="/assets/js/availability.js"></script>
    <?php endif; ?>
</head>
<body>
<?= renderDashboardLayout([
    'role' => $role, 'activePage' => $page, 'pageTitle' => $title, 'pageDescription' => $description,
    'logoutAction' => ['url' => '/auth/logout.php', 'csrf' => AuthService::csrf()],
    'content' => '<div class="av-layout">' . $feedback . $content . '</div>',
] + ($role === 'doctor' ? ['settingsUrl' => '/doctor/settings.php'] : [])) ?>
</body>
</html>
    <?php
}
