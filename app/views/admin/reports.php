<?php

declare(strict_types=1);

// Operational Insights (reports) page. Included by public/admin/reports.php after requireAccount('admin').

require_once __DIR__ . '/../../services/admin-report-service.php';
foreach (['card', 'badge', 'button', 'stat-card', 'table', 'bar-chart', 'line-chart', 'pie-chart', 'chart-assets'] as $arComponent) {
    require_once __DIR__ . '/../../components/ui/' . $arComponent . '.php';
}

const AR_STATUS_ICON = [
    'pending' => 'calendar-clock', 'confirmed' => 'calendar-check', 'in_progress' => 'activity',
    'completed' => 'user-round-check', 'cancelled' => 'calendar-x', 'no_show' => 'clock',
];
const AR_STATUS_COLOR = ['pending' => '#f59e0b', 'confirmed' => '#2563eb', 'in_progress' => '#7c3aed', 'completed' => '#16a34a', 'cancelled' => '#dc2626', 'no_show' => '#6b7280'];

function arE(mixed $value): string
{
    return dashboardEscape((string) $value);
}

function arQuery(): array
{
    return array_filter($_GET, 'is_string');
}

function arUrl(array $changes = [], string $path = '/admin/reports.php'): string
{
    $query = array_filter(array_replace(arQuery(), $changes), static fn($v) => $v !== null && $v !== '');
    return $path . ($query ? '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986) : '');
}

function arSelect(string $name, string $label, array $options, string $selected, ?string $all = 'All'): string
{
    $html = '<label class="ar-field"><span>' . arE($label) . '</span><select name="' . arE($name) . '">';
    if ($all !== null) {
        $html .= '<option value="">' . arE($all) . '</option>';
    }
    foreach ($options as $value => $text) {
        $html .= '<option value="' . arE($value) . '"' . ((string) $value === $selected ? ' selected' : '') . '>' . arE($text) . '</option>';
    }
    return $html . '</select></label>';
}

function arInput(string $name, string $label, string $type, string $value, string $attributes = ''): string
{
    return '<label class="ar-field"><span>' . arE($label) . '</span><input type="' . arE($type) . '" name="' . arE($name) . '" value="' . arE($value) . '" ' . $attributes . '></label>';
}

function arStats(array $cards): string
{
    $html = '<div class="ar-stats">';
    foreach ($cards as $card) {
        $html .= renderStatCard(array_filter(['label' => $card[0], 'value' => (string) $card[1], 'icon' => $card[2], 'text' => $card[3] ?? null], static fn($v) => $v !== null));
    }
    return $html . '</div>';
}

function arBadge(string $status): string
{
    return renderBadge(['label' => ADMIN_REPORT_STATUS[$status] ?? ucfirst($status), 'status' => str_replace('_', ' ', $status)]);
}

function arSeries(array $series, string $group): array
{
    return [array_map(static fn($r) => adminReportPeriodLabel((string) $r['period'], $group), $series), array_map(static fn($r) => (int) $r['count'], $series)];
}

function arFilterForm(array $f, array $lookups): string
{
    $report = $f['report'];
    $fields = arSelect('range', 'Date preset', ADMIN_REPORT_RANGES, $f['range'], null)
        . arInput('from', 'Start date', 'date', $f['from']->format('Y-m-d'), 'data-custom-date')
        . arInput('to', 'End date', 'date', $f['to']->format('Y-m-d'), 'data-custom-date')
        . arSelect('clinic', 'Clinic', $lookups['clinics'], (string) $f['clinic'], 'All accessible clinics');
    if ($report !== 'services') {
        $fields .= arSelect('doctor', 'Doctor', $lookups['doctors'], (string) $f['doctor'], 'All doctors');
    }
    $fields .= arSelect('service', 'Service', $lookups['services'], (string) $f['service'], 'All services');
    if ($report === 'bookings') {
        $fields .= arSelect('basis', 'Date basis', ['created' => 'Booking creation date', 'scheduled' => 'Scheduled appointment date'], $f['basis'], null)
            . arSelect('status', 'Current status', ADMIN_REPORT_STATUS, (string) $f['status'], 'All statuses');
    }
    if ($report === 'cancellations') {
        $fields .= arSelect('actor', 'Cancelled by', ADMIN_REPORT_ACTORS, (string) $f['actor'], 'Anyone')
            . arInput('reason', 'Reason contains', 'search', (string) $f['reason'], 'maxlength="100" placeholder="Any reason"');
    }
    if ($report !== 'bookings' && $report !== 'cancellations') {
        $fields .= arSelect('group', 'Group by', ['day' => 'Day', 'week' => 'Week', 'month' => 'Month'], $f['group'], null);
    }
    if ($report === 'services') {
        $fields .= '<label class="ar-field ar-check"><input type="checkbox" name="compare" value="1"' . ($f['compare'] ? ' checked' : '') . '><span>Compare with previous period</span></label>';
    }
    if ($report === 'clinics') {
        $fields .= '<label class="ar-field ar-check"><input type="checkbox" name="hide_empty" value="1"' . ($f['hide_empty'] ? ' checked' : '') . '><span>Hide clinics with no appointments</span></label>';
    }
    ob_start();
    ?>
    <form method="get" action="/admin/reports.php" class="ar-filters" id="ar-form" aria-label="Report filters">
        <input type="hidden" name="report" value="<?= arE($report) ?>">
        <?= $fields ?>
        <div class="ar-actions">
            <?= renderButton(['text' => 'Generate report', 'type' => 'submit']) ?>
            <a class="ui-btn ui-btn--outline ui-btn--medium ar-link-btn" href="<?= arE('/admin/reports.php?report=' . $report) ?>">Reset filters</a>
            <a class="ui-btn ui-btn--outline ui-btn--medium ar-link-btn" href="<?= arE(arUrl([], '/admin/report-export.php')) ?>">Export PDF</a>
        </div>
    </form>
    <?php
    return (string) ob_get_clean();
}

function arHeader(array $f): string
{
    $items = adminReportAppliedFilters($f);
    $items[] = ['Timezone', ADMIN_REPORT_TZ];
    $items[] = ['Generated', adminReportNow()->format('j M Y, H:i')];
    $html = '<section class="ar-summary" aria-label="Report details"><h2>' . arE(ADMIN_REPORTS[$f['report']]) . ' report</h2><dl>';
    foreach ($items as [$label, $value]) {
        $html .= '<div><dt>' . arE($label) . '</dt><dd>' . arE($value) . '</dd></div>';
    }
    return $html . '</dl></section>';
}

function arDefinitions(string $report): string
{
    $html = '<details class="ar-definitions"><summary>Metric definitions and data limitations</summary><ul>';
    foreach (adminReportDefinitions($report) as $line) {
        $html .= '<li>' . arE($line) . '</li>';
    }
    return $html . '</ul></details>';
}

function arRecordsTable(array $f, string $id, string $caption, array $columns, array $rows, int $total, bool $sortable): string
{
    return renderTable([
        'id' => $id, 'mode' => 'server', 'caption' => $caption, 'query' => arQuery(), 'rows' => $rows, 'sortable' => $sortable,
        'sortKey' => $f['sort'], 'sortDirection' => $f['dir'], 'params' => ['direction' => 'dir'], 'columns' => $columns,
        'pagination' => ['enabled' => true, 'currentPage' => $f['page'], 'totalRecords' => $total, 'pageSize' => ADMIN_REPORT_PAGE_SIZE, 'pageSizeOptions' => [ADMIN_REPORT_PAGE_SIZE]],
        'emptyState' => ['title' => 'No matching records', 'description' => 'No appointments match these filters and this period.'],
    ]) . '<p class="ar-note">Total records: ' . arE(number_format($total)) . '.</p>';
}

function arBookings(array $f): string
{
    $data = adminReportData($f, ADMIN_REPORT_PAGE_SIZE, ($f['page'] - 1) * ADMIN_REPORT_PAGE_SIZE);
    $by = (array) $data['by_status'];
    $total = (int) $data['total'];
    $cards = [['Total appointments', number_format($total), 'calendar-days', $f['status'] ? 'Filtered to ' . ADMIN_REPORT_STATUS[$f['status']] : 'Matching the filters'],
        ['Distinct patients', number_format((int) $data['distinct_patients']), 'users']];
    foreach (ADMIN_REPORT_STATUS as $key => $label) {
        $cards[] = [$label, number_format((int) ($by[$key] ?? 0)), AR_STATUS_ICON[$key], 'Current status'];
    }
    [$labels, $values] = arSeries((array) $data['series'], $f['group']);
    $pieLabels = $pieData = $pieColors = [];
    foreach (ADMIN_REPORT_STATUS as $key => $label) {
        if (!empty($by[$key])) {
            [$pieLabels[], $pieData[], $pieColors[]] = [$label, (int) $by[$key], AR_STATUS_COLOR[$key]];
        }
    }
    ob_start();
    echo '<p class="ar-note">Status counts are each appointment\'s current status, not its status at the end of the period.'
        . ($f['status'] ? ' A status filter is applied, so all figures describe only that filtered selection.' : '') . '</p>';
    echo arStats($cards);
    ?>
    <div class="ar-grid">
        <?= renderLineChart(['title' => 'Appointments over time', 'description' => ($f['basis'] === 'scheduled' ? 'By scheduled date' : 'By booking creation date') . ', grouped by ' . $f['group'] . '.',
            'labels' => $labels, 'height' => 280, 'datasets' => [['label' => 'Appointments', 'color' => '#2563eb', 'data' => $values]]]) ?>
        <?= renderPieChart(['title' => 'Current status distribution', 'labels' => $pieLabels, 'data' => $pieData, 'colors' => $pieColors, 'height' => 280]) ?>
    </div>
    <?= arRecordsTable($f, 'ar-bookings', 'Appointment records', [
        ['key' => 'code', 'label' => 'Reference', 'sortable' => true], ['key' => 'created_at', 'label' => 'Booked', 'sortable' => true],
        ['key' => 'scheduled', 'label' => 'Scheduled', 'sortable' => true], ['key' => 'patient_code', 'label' => 'Patient ID'],
        ['key' => 'doctor', 'label' => 'Doctor', 'sortable' => true], ['key' => 'clinic', 'label' => 'Clinic', 'sortable' => true],
        ['key' => 'service', 'label' => 'Service', 'sortable' => true],
        ['key' => 'status', 'label' => 'Current status', 'sortable' => true, 'render' => static fn($v, array $r): string => arBadge((string) $r['status'])],
    ], (array) $data['rows'], $total, true) ?>
    <?php
    return (string) ob_get_clean();
}

function arCancellations(array $f): string
{
    $data = adminReportData($f, ADMIN_REPORT_PAGE_SIZE, ($f['page'] - 1) * ADMIN_REPORT_PAGE_SIZE);
    $total = (int) $data['total'];
    $reasons = (array) $data['reasons'];
    $shown = array_slice($reasons, 0, 10);
    $other = array_sum(array_map(static fn($r) => (int) $r['count'], array_slice($reasons, 10)));
    $clinics = (array) $data['by_clinic'];
    [$labels, $values] = arSeries((array) $data['series'], $f['group']);
    ob_start();
    echo '<p class="ar-note">Counts cancelled appointments by their cancellation date. No-shows are not included. Reasons are free text; categories are not recorded.</p>';
    echo arStats([
        ['Cancelled appointments', number_format($total), 'calendar-x', 'Each appointment counted once'],
        ['Patient-initiated', number_format((int) $data['patient']), 'users', 'From the recorded cancel event'],
        ['Staff-initiated', number_format((int) $data['staff']), 'stethoscope', 'Doctor, receptionist or admin'],
        ['Actor not recorded', number_format((int) $data['unknown_actor']), 'clock', 'No cancel event found'],
        ['Most common reason', (string) ($reasons[0]['reason'] ?? 'None'), 'clipboard-list'],
    ]);
    ?>
    <div class="ar-grid">
        <?= renderLineChart(['title' => 'Cancellations over time', 'description' => 'By cancellation date, grouped by ' . $f['group'] . '.', 'labels' => $labels, 'height' => 280,
            'datasets' => [['label' => 'Cancellations', 'color' => '#dc2626', 'data' => $values]]]) ?>
        <?= renderBarChart(['title' => 'Cancellation reasons', 'orientation' => 'horizontal', 'legend' => false, 'height' => 280,
            'labels' => array_merge(array_column($shown, 'reason'), $other > 0 ? ['All other reasons'] : []),
            'datasets' => [['label' => 'Cancellations', 'color' => '#dc2626', 'data' => array_merge(array_map(static fn($r) => (int) $r['count'], $shown), $other > 0 ? [$other] : [])]]]) ?>
    </div>
    <?= renderBarChart(['title' => 'Cancellations by clinic', 'legend' => false, 'height' => 260, 'labels' => array_column($clinics, 'clinic'),
        'datasets' => [['label' => 'Cancellations', 'color' => '#7c3aed', 'data' => array_map(static fn($r) => (int) $r['count'], $clinics)]]]) ?>
    <?= arRecordsTable($f, 'ar-cancellations', 'Cancelled appointments', [
        ['key' => 'code', 'label' => 'Reference'], ['key' => 'scheduled', 'label' => 'Scheduled'], ['key' => 'cancelled_at', 'label' => 'Cancelled'],
        ['key' => 'clinic', 'label' => 'Clinic'], ['key' => 'doctor', 'label' => 'Doctor'], ['key' => 'service', 'label' => 'Service'],
        ['key' => 'actor_role', 'label' => 'Cancelled by', 'render' => static fn($v, array $r): string => arE(ADMIN_REPORT_ACTORS[$r['actor_role']] ?? $r['actor_role'])],
        ['key' => 'reason', 'label' => 'Reason (free text)'],
    ], (array) $data['rows'], $total, false) ?>
    <?php
    return (string) ob_get_clean();
}

function arClinics(array $f): string
{
    $data = adminReportData($f, ADMIN_REPORT_PAGE_SIZE, ($f['page'] - 1) * ADMIN_REPORT_PAGE_SIZE);
    $o = (array) $data['overall'];
    $total = (int) $o['total'];
    $clinics = (array) $data['clinics'];
    $pct = static fn(int $n): string => adminReportPercentText(adminReportPercent($n, $total));
    [$timeLabels, $timeSets] = adminReportMatrix((array) $data['series'], 'period', 'clinic');
    $statusSets = [];
    foreach (ADMIN_REPORT_STATUS as $key => $label) {
        $statusSets[] = ['label' => $label, 'color' => AR_STATUS_COLOR[$key], 'data' => array_map(static fn($c) => (int) $c[$key], $clinics)];
    }
    ob_start();
    echo '<p class="ar-note">Appointments by scheduled date. Status counts are current statuses. Rates use the same appointments as their denominator; a period that has not ended has fewer completed appointments.</p>';
    echo arStats([
        ['Total appointments', number_format($total), 'calendar-days'], ['Completed', number_format((int) $o['completed']), 'user-round-check', 'Completion ' . $pct((int) $o['completed'])],
        ['Cancelled', number_format((int) $o['cancelled']), 'calendar-x', 'Cancellation ' . $pct((int) $o['cancelled'])], ['No-show', number_format((int) $o['no_show']), 'clock', 'No-show ' . $pct((int) $o['no_show'])],
        ['Clinics with appointments', number_format((int) $o['clinics_with_appointments']), 'building-2'],
        ['Distinct patients', number_format((int) $o['distinct_patients']), 'users', 'Counted across all clinics'],
    ]);
    ?>
    <div class="ar-grid">
        <?= renderBarChart(['title' => 'Appointments by clinic', 'legend' => false, 'height' => 280, 'labels' => array_column($clinics, 'name'),
            'datasets' => [['label' => 'Appointments', 'color' => '#2563eb', 'data' => array_map(static fn($c) => (int) $c['total'], $clinics)]]]) ?>
        <?= renderBarChart(['title' => 'Status breakdown by clinic', 'stacked' => true, 'height' => 280, 'labels' => array_column($clinics, 'name'), 'datasets' => $statusSets]) ?>
    </div>
    <?= renderLineChart(['title' => 'Activity over time', 'description' => ($f['clinic'] ? 'Selected clinic' : 'Comparison of the five busiest clinics') . ', grouped by ' . $f['group'] . '.',
        'labels' => array_map(static fn($p) => adminReportPeriodLabel((string) $p, $f['group']), $timeLabels), 'height' => 300, 'datasets' => $timeSets]) ?>
    <?= renderTable([
        'id' => 'ar-clinic-table', 'mode' => 'client', 'title' => 'Clinic comparison', 'searchable' => true, 'sortable' => true, 'rows' => $clinics,
        'description' => 'Rates = count / total appointments for the same clinic and period. N/A when a clinic has no appointments.',
        'columns' => [
            ['key' => 'name', 'label' => 'Clinic', 'sortable' => true], ['key' => 'total', 'label' => 'Total', 'sortable' => true],
            ['key' => 'pending', 'label' => 'Pending'], ['key' => 'confirmed', 'label' => 'Confirmed'], ['key' => 'in_progress', 'label' => 'In progress'],
            ['key' => 'completed', 'label' => 'Completed', 'sortable' => true], ['key' => 'cancelled', 'label' => 'Cancelled', 'sortable' => true], ['key' => 'no_show', 'label' => 'No-show'],
            ['key' => 'patients', 'label' => 'Patients'], ['key' => 'doctors', 'label' => 'Doctors'],
            ['key' => 'completion', 'label' => 'Completion', 'render' => static fn($v, array $r): string => arE(adminReportPercentText(adminReportPercent((int) $r['completed'], (int) $r['total'])))],
            ['key' => 'cancellation', 'label' => 'Cancellation', 'render' => static fn($v, array $r): string => arE(adminReportPercentText(adminReportPercent((int) $r['cancelled'], (int) $r['total'])))],
            ['key' => 'noshow', 'label' => 'No-show rate', 'render' => static fn($v, array $r): string => arE(adminReportPercentText(adminReportPercent((int) $r['no_show'], (int) $r['total'])))],
        ],
        'actions' => static fn(array $r): array => [['label' => 'View details', 'accessibleLabel' => 'View details for ' . $r['name'], 'url' => arUrl(['clinic' => $r['id'], 'page' => null]) . '#clinic-detail', 'variant' => 'outline']],
        'pagination' => ['enabled' => true, 'pageSize' => 10],
        'emptyState' => ['title' => 'No clinics', 'description' => 'No clinics match this selection.'],
    ]) ?>
    <?php if ($f['clinic']): ?>
        <h2 class="ar-heading" id="clinic-detail">Clinic detail: supporting appointments</h2>
        <p class="ar-note"><a href="<?= arE(arUrl(['clinic' => null, 'page' => null])) ?>">Show all clinics</a></p>
        <?= arRecordsTable($f, 'ar-clinic-records', 'Appointments for the selected clinic', [
            ['key' => 'code', 'label' => 'Reference'], ['key' => 'scheduled', 'label' => 'Scheduled'], ['key' => 'patient_code', 'label' => 'Patient ID'],
            ['key' => 'doctor', 'label' => 'Doctor'], ['key' => 'service', 'label' => 'Service'],
            ['key' => 'status', 'label' => 'Current status', 'render' => static fn($v, array $r): string => arBadge((string) $r['status'])],
        ], (array) $data['rows'], (int) $data['row_total'], false) ?>
    <?php endif; ?>
    <?php
    return (string) ob_get_clean();
}

function arServices(array $f): string
{
    $data = adminReportData($f);
    $services = (array) $data['services'];
    $total = (int) $data['total'];
    $used = array_values(array_filter($services, static fn($s) => $s['total'] > 0));
    [$periods, $trend] = adminReportMatrix((array) $data['trend'], 'period', 'service');
    [$clinicLabels, $byClinic] = adminReportMatrix((array) $data['by_clinic'], 'clinic', 'service');
    $cards = [['Total appointments', number_format($total), 'calendar-days', 'Observed service usage'],
        ['Most booked service', (string) ($used[0]['name'] ?? 'None'), 'star', $used ? $used[0]['total'] . ' appointments' : null],
        ['Services with appointments', (string) count($used), 'clipboard-list']];
    if ($f['compare']) {
        $prev = (int) $data['previous_total'];
        $cards[] = ['Change vs previous period', sprintf('%+d', $total - $prev), 'activity', adminReportChangeText($total, $prev) . ' (previous: ' . number_format($prev) . ')'];
    }
    $columns = [
        ['key' => 'name', 'label' => 'Service', 'sortable' => true], ['key' => 'total', 'label' => 'Appointments', 'sortable' => true],
        ['key' => 'share', 'label' => 'Share', 'sortable' => true, 'render' => static fn($v, array $r): string => arE(adminReportPercentText($r['share'] === null ? null : (float) $r['share']))],
        ['key' => 'completed', 'label' => 'Completed', 'sortable' => true], ['key' => 'cancelled', 'label' => 'Cancelled', 'sortable' => true],
    ];
    if ($f['compare']) {
        $columns[] = ['key' => 'previous', 'label' => 'Previous period', 'sortable' => true];
        $columns[] = ['key' => 'change', 'label' => 'Change', 'render' => static fn($v, array $r): string => arE(sprintf('%+d', (int) $r['total'] - (int) $r['previous']))];
        $columns[] = ['key' => 'pct', 'label' => '% change', 'render' => static fn($v, array $r): string => arE(adminReportChangeText((int) $r['total'], (int) $r['previous']))];
    }
    ob_start();
    echo '<p class="ar-note">Appointments by scheduled date, one service per appointment. Counts show observed usage, not unmet demand. Top five services are ranked over the whole period.'
        . ($f['compare'] ? ' Comparison period: ' . arE($data['previous_from']) . ' to ' . arE($data['previous_to']) . '.' : '') . '</p>';
    echo arStats($cards);
    ?>
    <div class="ar-grid">
        <?= renderBarChart(['title' => 'Services ranked by appointments', 'orientation' => 'horizontal', 'legend' => false, 'height' => 320, 'labels' => array_column($used, 'name'),
            'datasets' => [['label' => 'Appointments', 'color' => '#2563eb', 'data' => array_map(static fn($s) => (int) $s['total'], $used)]]]) ?>
        <?= renderLineChart(['title' => 'Top five services over time', 'description' => 'Grouped by ' . $f['group'] . '. Intervals with no appointments show as zero.', 'height' => 320,
            'labels' => array_map(static fn($p) => adminReportPeriodLabel((string) $p, $f['group']), $periods), 'datasets' => $trend]) ?>
    </div>
    <?= renderBarChart(['title' => 'Service distribution by clinic (top five services)', 'stacked' => true, 'height' => 300, 'labels' => $clinicLabels, 'datasets' => $byClinic]) ?>
    <?= renderTable([
        'id' => 'ar-service-table', 'mode' => 'client', 'title' => 'Service comparison', 'searchable' => true, 'sortable' => true, 'rows' => $services, 'columns' => $columns,
        'pagination' => ['enabled' => true, 'pageSize' => 10], 'emptyState' => ['title' => 'No appointments', 'description' => 'No appointments match this selection.'],
    ]) ?>
    <?php
    return (string) ob_get_clean();
}

function arErrorText(Throwable $error): string
{
    if ($error instanceof SupabaseException && ($error->apiCode ?? '') === '22023' && $error->apiMessage) {
        return $error->apiMessage;
    }
    return $error instanceof SupabaseException
        ? 'The report could not be generated. Check that the operational reports migration has been applied. No figures are shown because the query failed.'
        : $error->getMessage();
}

function renderAdminReportsPage(): void
{
    $error = null;
    $content = '';
    $f = null;
    $lookups = ['clinics' => [], 'doctors' => [], 'services' => []];
    try {
        $lookups = adminReportLookups();
        $f = adminReportFilters($_GET);
        $content = match ($f['report']) {
            'cancellations' => arCancellations($f),
            'clinics' => arClinics($f),
            'services' => arServices($f),
            default => arBookings($f),
        };
    } catch (InvalidArgumentException | SupabaseException | RuntimeException $exception) {
        $error = arErrorText($exception);
        if ($f === null) {
            $report = isset(ADMIN_REPORTS[adminReportText($_GET, 'report')]) ? adminReportText($_GET, 'report') : 'bookings';
            try {
                $f = adminReportFilters(['report' => $report]);
            } catch (Throwable) {
                $f = null;
            }
        }
    }

    $tabs = '<nav class="ar-tabs" aria-label="Report type">';
    foreach (ADMIN_REPORTS as $key => $label) {
        $current = $f !== null && $f['report'] === $key;
        $tabs .= '<a href="' . arE(arUrl(['report' => $key, 'page' => null, 'sort' => null, 'dir' => null, 'status' => null, 'actor' => null, 'reason' => null, 'basis' => null, 'compare' => null, 'hide_empty' => null, 'doctor' => $key === 'services' ? null : (adminReportText($_GET, 'doctor') ?: null)])) . '"'
            . ($current ? ' aria-current="page"' : '') . '>' . arE($label) . '</a>';
    }
    $tabs .= '</nav>';
    $body = $f !== null ? arFilterForm($f, $lookups) : '';
    if ($error !== null) {
        $body .= '<p class="ar-error" role="alert">' . arE($error) . '</p>';
    } elseif ($f !== null) {
        $body .= arHeader($f) . '<div class="ar-report" aria-live="polite">' . $content . '</div>' . arDefinitions($f['report']);
    }
    ?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Operational Insights | Healthcare Clinic</title>
    <link rel="stylesheet" href="/assets/css/theme.css">
    <link rel="stylesheet" href="/assets/css/components.css">
    <link rel="stylesheet" href="/assets/css/layout.css">
    <link rel="stylesheet" href="/assets/css/admin_reports.css">
    <?= renderChartAssets('/assets') ?>
    <script defer src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js"></script>
    <script defer src="/assets/js/layout.js"></script>
    <script defer src="/assets/js/button.js"></script>
    <script defer src="/assets/js/table.js"></script>
</head>
<body>
<?= renderDashboardLayout([
    'role' => 'admin', 'activePage' => 'insights', 'pageTitle' => 'Admin Dashboard', 'headingTitle' => 'Operational Insights',
    'pageDescription' => 'Generate booking, cancellation, clinic activity and service trend reports, and export them as PDF.',
    'className' => 'admin-reports', 'user' => ['roleLabel' => 'System Admin', 'initials' => 'A'],
    'logoutAction' => ['url' => '/auth/logout.php', 'csrf' => AuthService::csrf()],
    'content' => '<div class="ar-page">' . $tabs . $body . '</div>',
]) ?>
<script>
    document.addEventListener("DOMContentLoaded", () => {
        window.lucide?.createIcons();
        const form = document.getElementById("ar-form");
        if (!form) return;
        const preset = form.elements["range"];
        const sync = () => form.querySelectorAll("[data-custom-date]").forEach((i) => { i.disabled = preset.value !== "custom"; });
        preset.addEventListener("change", sync);
        sync();
        form.addEventListener("submit", () => {
            const button = form.querySelector("button[type=submit]");
            if (button) { button.disabled = true; button.textContent = "Generating…"; }
            form.setAttribute("aria-busy", "true");
        });
    });
</script>
</body>
</html>
    <?php
}

renderAdminReportsPage();