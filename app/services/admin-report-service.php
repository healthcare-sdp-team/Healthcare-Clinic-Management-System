<?php

declare(strict_types=1);

// Operational Insights: validation, data access and definitions shared by the HTML view and the PDF export.
// Database access reuses the existing Supabase helpers (user session token + RLS); aggregation is done by
// the admin_report_* database functions.

require_once __DIR__ . '/../views/availability-shared.php';

const ADMIN_REPORT_TZ = 'Asia/Colombo';
const ADMIN_REPORT_MAX_DAYS = 366;
const ADMIN_REPORT_PAGE_SIZE = 15;
const ADMIN_REPORT_EXPORT_MAX_ROWS = 5000;
const ADMIN_REPORT_STATUS = [
    'pending' => 'Pending', 'confirmed' => 'Confirmed', 'in_progress' => 'In progress',
    'completed' => 'Completed', 'cancelled' => 'Cancelled', 'no_show' => 'No-show',
];
const ADMIN_REPORT_ACTORS = ['patient' => 'Patient', 'doctor' => 'Doctor', 'receptionist' => 'Receptionist', 'admin' => 'Administrator', 'unknown' => 'Not recorded'];
const ADMIN_REPORTS = [
    'bookings' => 'Appointment bookings',
    'cancellations' => 'Cancellations',
    'clinics' => 'Clinic activity',
    'services' => 'Service trends',
];
const ADMIN_REPORT_RANGES = ['today' => 'Today', '7d' => 'Last 7 days', '30d' => 'Last 30 days', 'month' => 'This month', 'last_month' => 'Last month', 'custom' => 'Custom range'];

function adminReportNow(): DateTimeImmutable
{
    return new DateTimeImmutable('now', new DateTimeZone(ADMIN_REPORT_TZ));
}

function adminReportText(array $input, string $key, string $default = ''): string
{
    return is_string($input[$key] ?? null) ? trim($input[$key]) : $default;
}

function adminReportDate(string $value): ?DateTimeImmutable
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone(ADMIN_REPORT_TZ));
    return $date && $date->format('Y-m-d') === $value ? $date : null;
}

/** Clinics, doctors and services the admin may filter by (id => name). Read through RLS. */
function adminReportLookups(): array
{
    static $cache = null;
    if ($cache === null) {
        $names = static fn(string $table, string $name): array => array_column(
            availabilityRows($table, ['select' => 'id,' . $name, 'order' => $name . ',id']), $name, 'id');
        $cache = [
            'clinics' => $names('clinics', 'name'),
            'doctors' => $names('doctor_profiles', 'full_name'),
            'services' => $names('healthcare_services', 'name'),
        ];
    }
    return $cache;
}

/** @throws InvalidArgumentException on any invalid or unauthorised filter value */
function adminReportFilters(array $input): array
{
    $report = adminReportText($input, 'report', 'bookings');
    if (!isset(ADMIN_REPORTS[$report])) {
        throw new InvalidArgumentException('Unknown report type.');
    }
    $today = adminReportNow()->setTime(0, 0);
    $range = adminReportText($input, 'range', 'month');
    $from = $today->modify('first day of this month');
    $to = $today->modify('last day of this month');
    switch ($range) {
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
        case 'month':
            break;
        case 'custom':
            $from = adminReportDate(adminReportText($input, 'from'));
            $to = adminReportDate(adminReportText($input, 'to'));
            if (!$from || !$to) {
                throw new InvalidArgumentException('Enter a valid start and end date (YYYY-MM-DD).');
            }
            if ($from > $to) {
                throw new InvalidArgumentException('The start date must be on or before the end date.');
            }
            break;
        default:
            throw new InvalidArgumentException('Unknown date preset.');
    }
    if ($from->diff($to)->days + 1 > ADMIN_REPORT_MAX_DAYS) {
        throw new InvalidArgumentException('Choose a period of 12 months (366 days) or less.');
    }

    $lookups = adminReportLookups();
    $id = static function (string $key, string $set) use ($input, $lookups): ?string {
        $value = strtolower(adminReportText($input, $key));
        if ($value === '') {
            return null;
        }
        if (!isset($lookups[$set][$value])) {
            throw new InvalidArgumentException('The selected ' . rtrim($set, 's') . ' is not valid.');
        }
        return $value;
    };
    $days = $from->diff($to)->days + 1;
    $auto = $days <= 31 ? 'day' : ($days <= 120 ? 'week' : 'month');
    $group = adminReportText($input, 'group', '');
    $group = in_array($group, ['day', 'week', 'month'], true) ? $group : $auto;

    $status = adminReportText($input, 'status');
    $actor = adminReportText($input, 'actor');
    $basis = adminReportText($input, 'basis', 'created');
    if ($status !== '' && !isset(ADMIN_REPORT_STATUS[$status])) {
        throw new InvalidArgumentException('The selected status is not valid.');
    }
    if ($actor !== '' && !isset(ADMIN_REPORT_ACTORS[$actor])) {
        throw new InvalidArgumentException('The selected cancellation actor is not valid.');
    }
    $sorts = ['created_at', 'scheduled', 'code', 'status', 'doctor', 'clinic', 'service', 'cancelled_at', 'actor_role', 'reason'];
    $sort = adminReportText($input, 'sort', $report === 'cancellations' ? 'cancelled_at' : 'created_at');

    return [
        'report' => $report, 'range' => $range, 'from' => $from, 'to' => $to,
        'basis' => $basis === 'scheduled' ? 'scheduled' : 'created',
        'clinic' => $id('clinic', 'clinics'), 'doctor' => $id('doctor', 'doctors'), 'service' => $id('service', 'services'),
        'status' => $status !== '' ? $status : null, 'actor' => $actor !== '' ? $actor : null,
        'reason' => mb_substr(adminReportText($input, 'reason'), 0, 100) ?: null,
        'group' => $group, 'compare' => adminReportText($input, 'compare') === '1',
        'hide_empty' => adminReportText($input, 'hide_empty') === '1',
        'page' => max(1, (int) adminReportText($input, 'page', '1')),
        'sort' => in_array($sort, $sorts, true) ? $sort : 'created_at',
        'dir' => adminReportText($input, 'dir') === 'asc' ? 'asc' : 'desc',
    ];
}

/** Calls the matching report function. $limit/$offset page the detail rows only. */
function adminReportData(array $f, int $limit = ADMIN_REPORT_PAGE_SIZE, int $offset = 0): array
{
    $common = ['p_from' => $f['from']->format('Y-m-d'), 'p_to' => $f['to']->format('Y-m-d'), 'p_clinic' => $f['clinic']];
    $data = match ($f['report']) {
        'bookings' => availabilityRpc('admin_report_bookings', $common + [
            'p_basis' => $f['basis'], 'p_doctor' => $f['doctor'], 'p_service' => $f['service'], 'p_status' => $f['status'],
            'p_group' => $f['group'], 'p_sort' => $f['sort'], 'p_dir' => $f['dir'], 'p_limit' => $limit, 'p_offset' => $offset]),
        'cancellations' => availabilityRpc('admin_report_cancellations', $common + [
            'p_doctor' => $f['doctor'], 'p_service' => $f['service'], 'p_actor' => $f['actor'], 'p_reason' => $f['reason'],
            'p_group' => $f['group'], 'p_limit' => $limit, 'p_offset' => $offset]),
        'clinics' => availabilityRpc('admin_report_clinics', $common + [
            'p_doctor' => $f['doctor'], 'p_service' => $f['service'], 'p_group' => $f['group'],
            'p_hide_empty' => $f['hide_empty'], 'p_limit' => $limit, 'p_offset' => $offset]),
        default => availabilityRpc('admin_report_services', $common + [
            'p_service' => $f['service'], 'p_group' => $f['group'], 'p_compare' => $f['compare']]),
    };
    if (!is_array($data)) {
        throw new RuntimeException('The report returned an unexpected response.');
    }
    return $data;
}

/** All detail rows for exports. Throws when the selection is too large instead of truncating. */
function adminReportAllRows(array $f): array
{
    $rows = [];
    $first = adminReportData($f, 500, 0);
    $total = (int) ($first['row_total'] ?? $first['total'] ?? 0);
    if ($total > ADMIN_REPORT_EXPORT_MAX_ROWS) {
        throw new LengthException('This export has ' . number_format($total) . ' rows. Narrow the period or filters to ' . number_format(ADMIN_REPORT_EXPORT_MAX_ROWS) . ' rows or fewer.');
    }
    $rows = (array) ($first['rows'] ?? []);
    for ($offset = 500; $offset < $total; $offset += 500) {
        $rows = array_merge($rows, (array) (adminReportData($f, 500, $offset)['rows'] ?? []));
    }
    return [$first, $rows];
}

function adminReportPercent(int|float $part, int|float $whole): ?float
{
    return $whole > 0 ? round($part * 100 / $whole, 1) : null;
}

function adminReportPercentText(?float $value): string
{
    return $value === null ? 'N/A' : number_format($value, 1) . '%';
}

/** Change vs previous period as text: percentage, "New activity" or "No activity". */
function adminReportChangeText(int $current, int $previous): string
{
    if ($previous === 0) {
        return $current > 0 ? 'New activity' : 'No activity';
    }
    return sprintf('%+.1f%%', ($current - $previous) * 100 / $previous);
}

function adminReportPeriodLabel(string $period, string $group): string
{
    $date = DateTimeImmutable::createFromFormat('Y-m-d', $period);
    if (!$date) {
        return $period;
    }
    return match ($group) {
        'month' => $date->format('M Y'),
        'week' => 'Wk ' . $date->format('j M'),
        default => $date->format('j M'),
    };
}

function adminReportDateBasis(array $f): string
{
    return match ($f['report']) {
        'bookings' => $f['basis'] === 'scheduled' ? 'Scheduled appointment date (when the consultation is due)' : 'Booking creation date (when the appointment was booked)',
        'cancellations' => 'Cancellation date (when the appointment was cancelled)',
        default => 'Scheduled appointment date (when the consultation is due)',
    };
}

/** Applied filters as [label, value] pairs for display and PDF. */
function adminReportAppliedFilters(array $f): array
{
    $lookups = adminReportLookups();
    $rows = [
        ['Period', $f['from']->format('j M Y') . ' to ' . $f['to']->format('j M Y') . ' (' . (ADMIN_REPORT_RANGES[$f['range']] ?? 'Custom range') . ')'],
        ['Date basis', adminReportDateBasis($f)],
        ['Clinic', $f['clinic'] ? $lookups['clinics'][$f['clinic']] : 'All clinics'],
    ];
    if ($f['report'] !== 'services') {
        $rows[] = ['Doctor', $f['doctor'] ? $lookups['doctors'][$f['doctor']] : 'All doctors'];
    }
    $rows[] = ['Service', $f['service'] ? $lookups['services'][$f['service']] : 'All services'];
    if ($f['report'] === 'bookings') {
        $rows[] = ['Status', $f['status'] ? ADMIN_REPORT_STATUS[$f['status']] : 'All statuses'];
    }
    if ($f['report'] === 'cancellations') {
        $rows[] = ['Cancelled by', $f['actor'] ? ADMIN_REPORT_ACTORS[$f['actor']] : 'Anyone'];
        $rows[] = ['Reason contains', $f['reason'] ?? 'Any'];
    }
    $rows[] = ['Grouping', ucfirst($f['group'])];
    if ($f['report'] === 'services') {
        $rows[] = ['Previous-period comparison', $f['compare'] ? 'On' : 'Off'];
    }
    if ($f['report'] === 'clinics') {
        $rows[] = ['Clinics with no appointments', $f['hide_empty'] ? 'Hidden' : 'Included'];
    }
    return $rows;
}

/** Metric definitions and data limitations, shown on screen and in the PDF. */
function adminReportDefinitions(string $report): array
{
    $common = ['All dates and groupings use Asia/Colombo. The end date is inclusive (the range ends at the start of the following day).',
        'Counts are appointments (one appointment is counted once). Patients appear only as operational codes; no clinical data is included.'];
    return match ($report) {
        'bookings' => array_merge($common, [
            'Bookings are selected by the chosen date basis: booking creation date, or scheduled appointment date.',
            'Status counts are the CURRENT status of each appointment, not its status at the end of the period. When a status filter is applied, every figure describes only that filtered selection.',
            'Distinct patients counts each patient once within the selection.',
            'Consultation type is not recorded in the database and is therefore not reported.']),
        'cancellations' => array_merge($common, [
            'A cancellation is a cancelled appointment, selected by its recorded cancellation date. Cancelled is a final status, so each appointment is counted once; no-shows are excluded.',
            'Cancelled by comes from the recorded cancellation event (the user who performed it). It shows "Not recorded" when no such event exists. It is never inferred from the appointment owner.',
            'Reasons are the free text entered at cancellation; there are no reason categories. Similar wording is grouped ignoring capitalisation.',
            'A cancellation rate is not shown here because cancellations in a period and bookings created in that period are different groups. See Clinic activity for rates.']),
        'clinics' => array_merge($common, [
            'Appointments are selected by scheduled appointment date. Status counts are current statuses.',
            'Completion, cancellation and no-show rates = count / total appointments x 100 for the same clinic and period. Overall rates use overall counts, not an average of clinic rates. Rates show N/A when there are no appointments.',
            'Appointments scheduled in the future cannot be completed yet, so completion rates for an unfinished period are lower.',
            'Distinct patients overall is calculated across all clinics, so it is not the sum of the clinic figures.',
            'Slot capacity and utilisation are not reported: historical slot capacity cannot be reconstructed reliably from current slot states.']),
        default => array_merge($common, [
            'Appointments are selected by scheduled appointment date and grouped by their service. This counts observed service usage; it does not measure unmet demand.',
            'Share = service appointments / all appointments in the selection. The top five services are ranked once over the whole period and keep the same series throughout.',
            'Change = current - previous. Percentage change = change / previous x 100. "New activity" means previous was zero; "No activity" means both periods were zero.',
            'The previous period is the immediately preceding period of equal length.',
            'Revenue is not reported.']),
    };
}

function adminReportFileName(array $f): string
{
    return str_replace('_', '-', $f['report']) . '_' . $f['from']->format('Y-m-d') . '_to_' . $f['to']->format('Y-m-d') . '.pdf';
}

/** Build a chart matrix: labels + datasets from rows with [$labelKey, $seriesKey, count]. */
function adminReportMatrix(array $rows, string $labelKey, string $seriesKey): array
{
    $palette = ['#2563eb', '#16a34a', '#f59e0b', '#dc2626', '#7c3aed', '#0891b2'];
    $labels = array_values(array_unique(array_column($rows, $labelKey)));
    $series = [];
    foreach ($rows as $row) {
        $series[$row[$seriesKey]][$row[$labelKey]] = (int) $row['count'];
    }
    $datasets = [];
    foreach ($series as $name => $values) {
        $datasets[] = ['label' => (string) $name, 'color' => $palette[count($datasets) % count($palette)],
            'data' => array_map(static fn($label) => $values[$label] ?? 0, $labels)];
    }
    return [$labels, $datasets];
}
