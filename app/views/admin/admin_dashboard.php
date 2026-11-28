<?php

declare(strict_types=1);

require_once __DIR__ . '/../availability-shared.php';
foreach (['card', 'badge', 'button', 'stat-card', 'table', 'bar-chart', 'line-chart', 'pie-chart', 'chart-assets'] as $adComponent) {
    require_once __DIR__ . '/../../components/ui/' . $adComponent . '.php';
}

const AD_STATUS = [
    'pending' => 'Pending', 'confirmed' => 'Confirmed', 'in_progress' => 'In progress',
    'completed' => 'Completed', 'cancelled' => 'Cancelled', 'no_show' => 'No-show',
];
const AD_STATUS_ICON = [
    'pending' => 'calendar-clock', 'confirmed' => 'calendar-check', 'in_progress' => 'activity',
    'completed' => 'user-round-check', 'cancelled' => 'calendar-x', 'no_show' => 'clock',
];
const AD_COLORS = ['#2563eb', '#16a34a', '#f59e0b', '#dc2626', '#7c3aed', '#0891b2', '#db2777', '#6b7280'];
const AD_ROLES = ['patient' => 'Patients', 'doctor' => 'Doctors', 'receptionist' => 'Receptionists', 'admin' => 'Administrators'];

// helpers
function adE(mixed $value): string
{
    return dashboardEscape((string) $value);
}

function adQuery(string $key, string $default = ''): string
{
    return is_string($_GET[$key] ?? null) ? trim($_GET[$key]) : $default;
}

function adUuid(string $value): ?string
{
    return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $value) ? strtolower($value) : null;
}

function adDate(string $value): ?DateTimeImmutable
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('Asia/Colombo'));
    return $date && $date->format('Y-m-d') === $value ? $date : null;
}

/** @return array{0:string,1:DateTimeImmutable,2:DateTimeImmutable} */
function adRange(): array
{
    $today = new DateTimeImmutable('today', new DateTimeZone('Asia/Colombo'));
    $key = adQuery('range', 'month');
    $from = $today->modify('first day of this month');
    $to = $today->modify('last day of this month');
    switch ($key) {
        case 'today':
            $from = $to = $today;
            break;
        case '7d':
            [$from, $to] = [$today->modify('-6 days'), $today];
            break;
        case '30d':
            [$from, $to] = [$today->modify('-29 days'), $today];
            break;
        case 'last_month':
            [$from, $to] = [$today->modify('first day of last month'), $today->modify('last day of last month')];
            break;
        case 'custom':
            $start = adDate(adQuery('from'));
            $end = adDate(adQuery('to'));
            if ($start && $end && $start <= $end && $start->diff($end)->days <= 366) {
                [$from, $to] = [$start, $end];
            } else {
                $key = 'month';
            }
            break;
        default:
            $key = 'month';
    }
    return [$key, $from, $to];
}

function adUrl(array $changes = []): string
{
    $query = array_filter(array_replace(array_filter($_GET, 'is_string'), $changes), static fn($v) => $v !== null && $v !== '');
    return '/admin/index.php' . ($query ? '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986) : '');
}

function adSelect(string $name, string $label, array $options, string $selected, ?string $all = 'All'): string
{
    $html = '<label class="ad-field"><span>' . adE($label) . '</span><select name="' . adE($name) . '">';
    if ($all !== null) {
        $html .= '<option value="">' . adE($all) . '</option>';
    }
    foreach ($options as $value => $text) {
        $html .= '<option value="' . adE($value) . '"' . ((string) $value === $selected ? ' selected' : '') . '>' . adE($text) . '</option>';
    }
    return $html . '</select></label>';
}

function adInput(string $name, string $label, string $type, string $value, string $placeholder = ''): string
{
    return '<label class="ad-field"><span>' . adE($label) . '</span><input type="' . adE($type) . '" name="' . adE($name)
        . '" value="' . adE($value) . '" placeholder="' . adE($placeholder) . '"></label>';
}

function adBadge(string $status): string
{
    return renderBadge(['label' => AD_STATUS[$status] ?? ucfirst(str_replace('_', ' ', $status)), 'status' => str_replace('_', ' ', $status)]);
}

function adPeriod(string $period, string $group): string
{
    $date = DateTimeImmutable::createFromFormat('Y-m-d', $period);
    if (!$date) {
        return $period;
    }
    return ($group === 'week' ? 'Wk ' : '') . $date->format($group === 'month' ? 'M Y' : 'j M');
}

/** Build chart labels and datasets from rows of [label, series, count]. */
function adMatrix(array $rows, string $labelKey, string $seriesKey): array
{
    $labels = array_values(array_unique(array_column($rows, $labelKey)));
    $series = [];
    foreach ($rows as $row) {
        $series[$row[$seriesKey]][$row[$labelKey]] = (int) $row['count'];
    }
    $datasets = [];
    foreach ($series as $name => $values) {
        $datasets[] = [
            'label' => (string) $name,
            'color' => AD_COLORS[count($datasets) % count(AD_COLORS)],
            'data' => array_map(static fn($label) => $values[$label] ?? 0, $labels),
        ];
    }
    return [$labels, $datasets];
}

function adStats(array $cards): string
{
    $html = '<div class="ad-stats">';
    foreach ($cards as $card) {
        $html .= renderStatCard(array_filter([
            'label' => $card[0], 'value' => (string) $card[1], 'icon' => $card[2],
            'href' => $card[3] ?? null, 'text' => $card[4] ?? null,
        ], static fn($v) => $v !== null));
    }
    return $html . '</div>';
}

function adFilters(string $view, string $fields, string $rangeKey, DateTimeImmutable $from, DateTimeImmutable $to): string
{
    $ranges = ['today' => 'Today', '7d' => 'Last 7 days', '30d' => 'Last 30 days', 'month' => 'This month', 'last_month' => 'Last month', 'custom' => 'Custom range'];
    ob_start();
    ?>
    <form method="get" action="/admin/index.php" class="ad-filters" aria-label="Filters">
        <input type="hidden" name="view" value="<?= adE($view) ?>">
        <?= adSelect('range', 'Period', $ranges, $rangeKey, null) ?>
        <?= adInput('from', 'From (custom)', 'date', $from->format('Y-m-d')) ?>
        <?= adInput('to', 'To (custom)', 'date', $to->format('Y-m-d')) ?>
        <?= $fields ?>
        <div class="ad-filter-actions">
            <?= renderButton(['text' => 'Apply filters', 'type' => 'submit', 'variant' => 'primary']) ?>
            <a class="ad-reset" href="<?= adE('/admin/index.php?view=' . $view) ?>">Reset</a>
        </div>
    </form>
    <p class="ad-note">Showing <?= adE($from->format('j M Y')) ?> to <?= adE($to->format('j M Y')) ?> (Asia/Colombo time).</p>
    <?php
    return (string) ob_get_clean();
}

// appointment activity
function adAppointmentsView(string $rangeKey, DateTimeImmutable $from, DateTimeImmutable $to): string
{
    $clinics = array_column(availabilityRows('clinics', ['select' => 'id,name', 'order' => 'name,id']), 'name', 'id');
    $doctors = array_column(availabilityRows('doctor_profiles', ['select' => 'id,full_name', 'order' => 'full_name,id']), 'full_name', 'id');
    $services = array_column(availabilityRows('healthcare_services', ['select' => 'id,name', 'order' => 'name,id']), 'name', 'id');
    $clinic = adUuid(adQuery('clinic'));
    $doctor = adUuid(adQuery('doctor'));
    $service = adUuid(adQuery('service'));
    $status = array_key_exists(adQuery('status'), AD_STATUS) ? adQuery('status') : null;
    $page = max(1, (int) adQuery('page', '1'));
    $group = $from->diff($to)->days > 45 ? 'week' : 'day';

    $data = availabilityRpc('admin_monitor_appointments', [
        'p_from' => $from->format('Y-m-d'), 'p_to' => $to->format('Y-m-d'), 'p_clinic' => $clinic, 'p_doctor' => $doctor,
        'p_service' => $service, 'p_status' => $status, 'p_group' => $group, 'p_limit' => 10, 'p_offset' => ($page - 1) * 10,
    ]);
    $by = (array) ($data['by_status'] ?? []);
    $total = (int) ($data['total'] ?? 0);
    $cancelled = (int) ($by['cancelled'] ?? 0);
    $rate = $total > 0 ? round($cancelled * 100 / $total, 1) : 0.0;

    $cards = [['Total appointments', number_format($total), 'calendar-days', adUrl(['status' => null, 'page' => null]) . '#appointment-list', 'In selected period']];
    foreach (AD_STATUS as $key => $label) {
        $cards[] = [$label, number_format((int) ($by[$key] ?? 0)), AD_STATUS_ICON[$key], adUrl(['status' => $key, 'page' => null]) . '#appointment-list',
            $total > 0 ? round(((int) ($by[$key] ?? 0)) * 100 / $total, 1) . '% of total' : null];
    }

    $daily = (array) ($data['daily'] ?? []);
    $statusLabels = [];
    $statusData = [];
    $statusColors = [];
    $colorByStatus = ['pending' => '#f59e0b', 'confirmed' => '#2563eb', 'in_progress' => '#7c3aed', 'completed' => '#16a34a', 'cancelled' => '#dc2626', 'no_show' => '#6b7280'];
    foreach (AD_STATUS as $key => $label) {
        if ((int) ($by[$key] ?? 0) > 0) {
            [$statusLabels[], $statusData[], $statusColors[]] = [$label, (int) $by[$key], $colorByStatus[$key]];
        }
    }

    $util = array_map(static function (array $row): array {
        $row['utilisation'] = $row['utilisation'] === null ? 0.0 : (float) $row['utilisation'];
        return $row;
    }, (array) ($data['utilisation'] ?? []));
    $full = count(array_filter($util, static fn($r) => $r['total_slots'] > 0 && $r['utilisation'] >= 90));
    $under = count(array_filter($util, static fn($r) => $r['total_slots'] > 0 && $r['utilisation'] < 30));

    $fields = adSelect('clinic', 'Clinic', $clinics, (string) $clinic, 'All clinics')
        . adSelect('doctor', 'Doctor', $doctors, (string) $doctor, 'All doctors')
        . adSelect('service', 'Service', $services, (string) $service, 'All services')
        . adSelect('status', 'Status', AD_STATUS, (string) $status, 'All statuses');

    ob_start();
    echo adFilters('appointments', $fields, $rangeKey, $from, $to);
    echo adStats($cards);
    ?>
    <div class="ad-grid">
        <?= renderLineChart([
            'title' => 'Appointments per ' . $group, 'description' => 'Booking volume and cancellations in the selected period.',
            'labels' => array_map(static fn($r) => adPeriod($r['period'], $group), $daily), 'height' => 280,
            'datasets' => [
                ['label' => 'Appointments', 'color' => '#2563eb', 'data' => array_map(static fn($r) => (int) $r['total'], $daily)],
                ['label' => 'Cancelled', 'color' => '#dc2626', 'data' => array_map(static fn($r) => (int) $r['cancelled'], $daily)],
            ],
        ]) ?>
        <?= renderPieChart(['title' => 'Status breakdown', 'labels' => $statusLabels, 'data' => $statusData, 'colors' => $statusColors, 'height' => 280]) ?>
    </div>

    <h2 class="ad-heading">Cancellations</h2>
    <?= adStats([
        ['Cancelled appointments', number_format($cancelled), 'calendar-x', adUrl(['status' => 'cancelled', 'page' => null]) . '#appointment-list'],
        ['Cancellation rate', $rate . '%', 'activity', null, 'Cancelled / total appointments'],
        ['No-shows', number_format((int) ($by['no_show'] ?? 0)), 'clock', adUrl(['status' => 'no_show', 'page' => null]) . '#appointment-list'],
    ]) ?>
    <?= renderTable([
        'id' => 'ad-cancel-reasons', 'mode' => 'client', 'title' => 'Recorded cancellation reasons',
        'description' => 'Most frequent reasons, to spot recurring issues.', 'rows' => (array) ($data['reasons'] ?? []),
        'columns' => [['key' => 'reason', 'label' => 'Reason'], ['key' => 'count', 'label' => 'Cancellations', 'sortable' => true]],
        'emptyState' => ['title' => 'No cancellations', 'description' => 'No cancelled appointments in this selection.'],
    ]) ?>

    <h2 class="ad-heading">Schedule utilisation</h2>
    <p class="ad-note"><?= adE($full) ?> schedule(s) at 90% or more of slots booked, <?= adE($under) ?> under 30%. Blocked and expired slots are excluded.</p>
    <?= renderTable([
        'id' => 'ad-utilisation', 'mode' => 'client', 'title' => 'Booked vs available slots', 'searchable' => true, 'sortable' => true, 'rows' => $util,
        'columns' => [
            ['key' => 'doctor', 'label' => 'Doctor', 'sortable' => true], ['key' => 'clinic', 'label' => 'Clinic', 'sortable' => true],
            ['key' => 'total_slots', 'label' => 'Total slots', 'sortable' => true], ['key' => 'booked_slots', 'label' => 'Booked', 'sortable' => true],
            ['key' => 'available_slots', 'label' => 'Available', 'sortable' => true],
            ['key' => 'utilisation', 'label' => 'Utilisation', 'sortable' => true, 'render' => static function ($v, array $row): string {
                $badge = $row['total_slots'] <= 0 ? '' : ($row['utilisation'] >= 90 ? renderBadge(['label' => 'Full', 'status' => 'held'])
                    : ($row['utilisation'] < 30 ? renderBadge(['label' => 'Underused', 'status' => 'expired']) : ''));
                return adE($row['utilisation']) . '% ' . $badge;
            }],
        ],
        'pagination' => ['enabled' => true, 'pageSize' => 10],
        'emptyState' => ['title' => 'No schedules', 'description' => 'No appointment slots exist for this selection.'],
    ]) ?>

    <h2 class="ad-heading" id="appointment-list">Appointments<?= $status ? ' (' . adE(AD_STATUS[$status]) . ')' : '' ?></h2>
    <?= renderTable([
        'id' => 'ad-appointments', 'mode' => 'server', 'caption' => 'Appointment records', 'query' => array_filter($_GET, 'is_string'),
        'rows' => (array) ($data['rows'] ?? []),
        'columns' => [
            ['key' => 'code', 'label' => 'Reference'], ['key' => 'patient', 'label' => 'Patient'], ['key' => 'doctor', 'label' => 'Doctor'],
            ['key' => 'clinic', 'label' => 'Clinic'], ['key' => 'service', 'label' => 'Service'], ['key' => 'starts_at', 'label' => 'Appointment time'],
            ['key' => 'status', 'label' => 'Status', 'render' => static fn($v, array $row): string => adBadge((string) $row['status'])],
        ],
        'pagination' => ['enabled' => true, 'currentPage' => $page, 'totalRecords' => (int) ($data['list_total'] ?? 0), 'pageSize' => 10, 'pageSizeOptions' => [10]],
        'emptyState' => ['title' => 'No matching appointments', 'description' => 'Change the filters or period.'],
    ]) ?>
    <?php
    return (string) ob_get_clean();
}

// service demand
function adServicesView(string $rangeKey, DateTimeImmutable $from, DateTimeImmutable $to): string
{
    $clinics = array_column(availabilityRows('clinics', ['select' => 'id,name', 'order' => 'name,id']), 'name', 'id');
    $clinic = adUuid(adQuery('clinic'));
    $group = adQuery('group') === 'month' ? 'month' : 'week';
    $data = availabilityRpc('admin_monitor_services', [
        'p_from' => $from->format('Y-m-d'), 'p_to' => $to->format('Y-m-d'), 'p_clinic' => $clinic, 'p_group' => $group,
    ]);
    $services = (array) ($data['services'] ?? []);
    $ranked = [];
    foreach ($services as $index => $service) {
        $capacity = (int) $service['booked_slots'] + (int) $service['available_slots'];
        $service['rank'] = $index + 1;
        $service['fill'] = $capacity > 0 ? round((int) $service['booked_slots'] * 100 / $capacity, 1) : null;
        $ranked[] = $service;
    }
    $used = array_values(array_filter($ranked, static fn($s) => $s['total'] > 0));
    [$periods, $trend] = adMatrix((array) ($data['trend'] ?? []), 'period', 'service');
    [$clinicLabels, $byClinic] = adMatrix((array) ($data['by_clinic'] ?? []), 'clinic', 'service');
    $top = $used[0] ?? null;

    $fields = adSelect('clinic', 'Clinic', $clinics, (string) $clinic, 'All clinics')
        . adSelect('group', 'Trend by', ['week' => 'Week', 'month' => 'Month'], $group, null);

    ob_start();
    echo adFilters('services', $fields, $rangeKey, $from, $to);
    echo adStats([
        ['Appointments in period', number_format((int) ($data['total'] ?? 0)), 'calendar-days'],
        ['Most booked service', $top['name'] ?? 'None', 'star', null, $top ? $top['total'] . ' appointments (' . $top['share'] . '%)' : null],
        ['Services with bookings', count($used) . ' of ' . count($ranked), 'clipboard-list'],
    ]);
    ?>
    <div class="ad-grid">
        <?= renderBarChart([
            'title' => 'Services ranked by bookings', 'orientation' => 'horizontal', 'legend' => false, 'height' => 320,
            'labels' => array_column($used, 'name'),
            'datasets' => [['label' => 'Appointments', 'color' => '#2563eb', 'data' => array_map('intval', array_column($used, 'total'))]],
        ]) ?>
        <?= renderPieChart(['title' => 'Share of appointments', 'labels' => array_column($used, 'name'), 'data' => array_map('intval', array_column($used, 'total')), 'height' => 320]) ?>
    </div>
    <div class="ad-grid">
        <?= renderLineChart([
            'title' => 'Bookings per ' . $group . ' (top 5 services)', 'height' => 300,
            'labels' => array_map(static fn($p) => adPeriod($p, $group), $periods), 'datasets' => $trend,
        ]) ?>
        <?= renderBarChart(['title' => 'Demand by clinic (top 5 services)', 'stacked' => true, 'height' => 300, 'labels' => $clinicLabels, 'datasets' => $byClinic]) ?>
    </div>
    <?= renderTable([
        'id' => 'ad-service-ranking', 'mode' => 'client', 'title' => 'Service demand ranking', 'searchable' => true, 'sortable' => true, 'rows' => $ranked,
        'description' => 'Slot counts use each doctor schedule\'s linked services. Slot fill = booked / (booked + available).',
        'columns' => [
            ['key' => 'rank', 'label' => 'Rank', 'sortable' => true], ['key' => 'name', 'label' => 'Service', 'sortable' => true],
            ['key' => 'total', 'label' => 'Appointments', 'sortable' => true],
            ['key' => 'share', 'label' => 'Share', 'sortable' => true, 'render' => static fn($v, array $r): string => adE($r['share']) . '%'],
            ['key' => 'completed', 'label' => 'Completed', 'sortable' => true], ['key' => 'cancelled', 'label' => 'Cancelled', 'sortable' => true],
            ['key' => 'booked_slots', 'label' => 'Booked slots', 'sortable' => true], ['key' => 'available_slots', 'label' => 'Available slots', 'sortable' => true],
            ['key' => 'fill', 'label' => 'Slot fill', 'render' => static function ($v, array $r): string {
                if ($r['fill'] === null) {
                    return 'No slots';
                }
                $badge = $r['fill'] >= 85 ? renderBadge(['label' => 'May need more sessions', 'status' => 'held'])
                    : ($r['fill'] < 30 ? renderBadge(['label' => 'Underused', 'status' => 'expired']) : '');
                return adE($r['fill']) . '% ' . $badge;
            }],
        ],
        'pagination' => ['enabled' => true, 'pageSize' => 10],
        'emptyState' => ['title' => 'No services', 'description' => 'No healthcare services are defined.'],
    ]) ?>
    <?php
    return (string) ob_get_clean();
}

// user activity
function adUsersView(string $rangeKey, DateTimeImmutable $from, DateTimeImmutable $to): string
{
    $role = array_key_exists(adQuery('role'), AD_ROLES) ? adQuery('role') : null;
    $days = in_array((int) adQuery('days', '30'), [7, 14, 30, 60, 90], true) ? (int) adQuery('days', '30') : 30;
    $unused = adQuery('unused') === '1';
    $accPage = max(1, (int) adQuery('acc_page', '1'));
    $logPage = max(1, (int) adQuery('log_page', '1'));
    $logFrom = adDate(adQuery('log_from'));
    $logTo = adDate(adQuery('log_to'));

    $data = availabilityRpc('admin_monitor_users', [
        'p_from' => $from->format('Y-m-d'), 'p_to' => $to->format('Y-m-d'), 'p_role' => $role, 'p_search' => adQuery('q') ?: null,
        'p_inactive_days' => $days, 'p_inactive_only' => $unused, 'p_log_search' => adQuery('log_q') ?: null,
        'p_log_action' => adQuery('log_action') ?: null, 'p_log_from' => $logFrom?->format('Y-m-d'), 'p_log_to' => $logTo?->format('Y-m-d'),
        'p_acc_limit' => 10, 'p_acc_offset' => ($accPage - 1) * 10, 'p_log_limit' => 10, 'p_log_offset' => ($logPage - 1) * 10,
    ]);
    $roles = (array) ($data['roles'] ?? []);
    $totalAccounts = array_sum(array_map(static fn($r) => (int) $r['total'], $roles));
    $inactive = array_sum(array_map(static fn($r) => (int) $r['inactive'], $roles));
    $recent = (int) ($data['signed_in_recently'] ?? 0);
    $regs = (array) ($data['registrations'] ?? []);
    $actions = array_combine((array) ($data['actions'] ?? []), array_map(static fn($a) => ucfirst(str_replace('_', ' ', (string) $a)), (array) ($data['actions'] ?? [])));

    $cards = [];
    $icons = ['patient' => 'users', 'doctor' => 'stethoscope', 'receptionist' => 'clipboard-list', 'admin' => 'building-2'];
    foreach (AD_ROLES as $key => $label) {
        $r = (array) ($roles[$key] ?? ['total' => 0, 'active' => 0, 'inactive' => 0]);
        $cards[] = [$label, number_format((int) $r['total']), $icons[$key], adUrl(['role' => $key, 'acc_page' => null]) . '#accounts', $r['active'] . ' active, ' . $r['inactive'] . ' deactivated'];
    }
    $cards[] = ['New registrations', number_format((int) ($data['new_registrations'] ?? 0)), 'user-round-check', null, 'In selected period'];
    $cards[] = ['Signed in within ' . $days . ' days', number_format($recent), 'activity', null, 'Active = logged in during this window'];
    $cards[] = ['Not signed in recently', number_format($totalAccounts - $recent), 'clock', adUrl(['unused' => '1', 'acc_page' => null]) . '#accounts', 'Includes accounts that never logged in'];
    $cards[] = ['Deactivated accounts', number_format($inactive), 'calendar-x', null, 'Of ' . number_format($totalAccounts) . ' accounts'];

    $fields = adSelect('role', 'Role', AD_ROLES, (string) $role, 'All roles')
        . adInput('q', 'Search name or email', 'search', adQuery('q'), 'Name or email')
        . adSelect('days', 'Recent activity window', [7 => '7 days', 14 => '14 days', 30 => '30 days', 60 => '60 days', 90 => '90 days'], (string) $days, null)
        . '<label class="ad-field ad-check"><input type="checkbox" name="unused" value="1"' . ($unused ? ' checked' : '') . '><span>Only accounts not used in this window</span></label>'
        . adInput('log_q', 'Log: user', 'search', adQuery('log_q'), 'Name or email')
        . adSelect('log_action', 'Log: action', $actions, adQuery('log_action'), 'All actions')
        . adInput('log_from', 'Log: from', 'date', adQuery('log_from'))
        . adInput('log_to', 'Log: to', 'date', adQuery('log_to'));

    ob_start();
    echo adFilters('users', $fields, $rangeKey, $from, $to);
    echo adStats($cards);
    ?>
    <div class="ad-grid">
        <?= renderBarChart(['title' => 'New registrations per week', 'legend' => false, 'height' => 280,
            'labels' => array_map(static fn($r) => adPeriod($r['period'], 'week'), $regs),
            'datasets' => [['label' => 'Registrations', 'color' => '#2563eb', 'data' => array_map(static fn($r) => (int) $r['count'], $regs)]]]) ?>
        <?= renderPieChart(['title' => 'Accounts by role', 'height' => 280,
            'labels' => array_values(array_intersect_key(AD_ROLES, $roles)), 'data' => array_map(static fn($k) => (int) $roles[$k]['total'], array_keys(array_intersect_key(AD_ROLES, $roles)))]) ?>
    </div>

    <h2 class="ad-heading" id="accounts">Accounts</h2>
    <?= renderTable([
        'id' => 'ad-accounts', 'mode' => 'server', 'caption' => 'User accounts', 'query' => array_filter($_GET, 'is_string'),
        'params' => ['page' => 'acc_page'], 'rows' => (array) ($data['accounts'] ?? []),
        'columns' => [
            ['key' => 'name', 'label' => 'Name'], ['key' => 'role', 'label' => 'Role', 'render' => static fn($v, array $r): string => adE(AD_ROLES[$r['role']] ?? $r['role'])],
            ['key' => 'email', 'label' => 'Email'],
            ['key' => 'status', 'label' => 'Status', 'render' => static fn($v, array $r): string => renderBadge(['label' => ucfirst((string) $r['status']), 'status' => (string) $r['status']])],
            ['key' => 'created', 'label' => 'Registered'],
            ['key' => 'last_login', 'label' => 'Last login', 'render' => static fn($v, array $r): string => adE($r['last_login'] ?? 'Never')],
        ],
        // Account controls live on the Manage users page.
        'actions' => static fn(array $r): array => [['label' => 'Open account', 'accessibleLabel' => 'Open account for ' . $r['name'],
            'url' => '/admin/users.php?account=' . rawurlencode((string) $r['id']), 'variant' => 'outline']],
        'pagination' => ['enabled' => true, 'currentPage' => $accPage, 'totalRecords' => (int) ($data['accounts_total'] ?? 0), 'pageSize' => 10, 'pageSizeOptions' => [10]],
        'emptyState' => ['title' => 'No matching accounts', 'description' => 'Change the role or search filters.'],
    ]) ?>

    <h2 class="ad-heading" id="activity-log">Recent operational actions</h2>
    <p class="ad-note">The log shows actions the application records (appointments, schedules, leave, profile and clinic changes). Sign-ins are not logged here.</p>
    <?= renderTable([
        'id' => 'ad-activity-log', 'mode' => 'server', 'caption' => 'Activity log', 'query' => array_filter($_GET, 'is_string'),
        'params' => ['page' => 'log_page'], 'rows' => (array) ($data['log'] ?? []),
        'columns' => [
            ['key' => 'time', 'label' => 'Time'],
            ['key' => 'user', 'label' => 'User', 'render' => static fn($v, array $r): string => adE($r['user']) . ' <small>(' . adE(AD_ROLES[$r['role']] ?? $r['role']) . ')</small>'],
            ['key' => 'action', 'label' => 'Action', 'render' => static fn($v, array $r): string => adE(ucfirst(str_replace('_', ' ', (string) $r['action'])))],
            ['key' => 'record', 'label' => 'Related record'],
        ],
        'pagination' => ['enabled' => true, 'currentPage' => $logPage, 'totalRecords' => (int) ($data['log_total'] ?? 0), 'pageSize' => 10, 'pageSizeOptions' => [10]],
        'emptyState' => ['title' => 'No recorded actions', 'description' => 'No actions match these filters.'],
    ]) ?>
    <?php
    return (string) ob_get_clean();
}

// page
function renderAdminDashboardPage(): void
{
    $views = ['appointments' => 'Appointment activity', 'services' => 'Service demand', 'users' => 'User activity'];
    $view = array_key_exists(adQuery('view'), $views) ? adQuery('view') : 'appointments';
    [$rangeKey, $from, $to] = adRange();

    $error = null;
    try {
        $content = match ($view) {
            'services' => adServicesView($rangeKey, $from, $to),
            'users' => adUsersView($rangeKey, $from, $to),
            default => adAppointmentsView($rangeKey, $from, $to),
        };
    } catch (SupabaseException $exception) {
        $content = '';
        $error = 'Monitoring data is unavailable. Check that the admin monitoring migration has been applied. (' . availabilityError($exception) . ')';
    }

    $passwordChanged = $_SESSION['password_change_notice'] ?? false;
    unset($_SESSION['password_change_notice']);
    $tabs = '<nav class="ad-tabs" aria-label="Operations monitoring">';
    foreach ($views as $key => $label) {
        $tabs .= '<a href="' . adE('/admin/index.php?view=' . $key) . '"' . ($key === $view ? ' aria-current="page"' : '') . '>' . adE($label) . '</a>';
    }
    $tabs .= '</nav>';
    $notice = ($passwordChanged ? '<p class="ad-note" role="status">Your password has been updated successfully.</p>' : '')
        . ($error !== null ? '<p class="ad-error" role="alert">' . adE($error) . '</p>' : '');
    ?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Admin Dashboard | Healthcare Clinic</title>
    <link rel="stylesheet" href="/assets/css/theme.css">
    <link rel="stylesheet" href="/assets/css/components.css">
    <link rel="stylesheet" href="/assets/css/layout.css">
    <link rel="stylesheet" href="/assets/css/admin_dashboard.css">
    <?= renderChartAssets('/assets') ?>
    <script defer src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js"></script>
    <script defer src="/assets/js/layout.js"></script>
    <script defer src="/assets/js/button.js"></script>
    <script defer src="/assets/js/table.js"></script>
</head>
<body>
<?= renderDashboardLayout([
    'role' => 'admin', 'activePage' => 'dashboard', 'pageTitle' => 'Admin Dashboard', 'headingTitle' => 'System Activity',
    'pageDescription' => 'Monitor appointment activity, service demand and user activity across the clinic network.',
    'className' => 'admin-dashboard', 'user' => ['roleLabel' => 'System Admin', 'initials' => 'A'],
    'logoutAction' => ['url' => '/auth/logout.php', 'csrf' => AuthService::csrf()],
    'content' => '<div class="ad-page">' . $notice . $tabs . $content . '</div>',
]) ?>
<script>
    document.addEventListener("DOMContentLoaded", () => window.lucide?.createIcons());
</script>
</body>
</html>
    <?php
}

renderAdminDashboardPage();