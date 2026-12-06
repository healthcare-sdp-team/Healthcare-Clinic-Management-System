<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth-guard.php';
require_once __DIR__ . '/../../app/services/patient-service.php';
require_once __DIR__ . '/../../app/views/patient/shell.php';
require_once __DIR__ . '/../../app/components/ui/stat-card.php';
require_once __DIR__ . '/../../app/components/ui/button.php';

// Allow only authenticated patients.
$account = requireAccount('patient');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && session_status() === PHP_SESSION_ACTIVE && empty($_SESSION['patient_ui_flash'])) {
    AuthService::csrf();
    session_write_close();
}

$patientName = 'Patient';
$appointments = [];
$loadError = '';
$timezone = new DateTimeZone('Asia/Colombo');
$now = new DateTimeImmutable('now', $timezone);
$statusLabels = [
    'all' => 'All Statuses',
    'pending' => 'Pending',
    'confirmed' => 'Confirmed',
    'in_progress' => 'In Progress',
    'completed' => 'Completed',
    'cancelled' => 'Cancelled',
    'no_show' => 'No Show',
];

$appointmentsUrl = '/patient/appointments.php';
$previewStates = [
    'history' => 'Sample history',
    'empty' => 'Empty history',
    'error' => 'Load error',
];
$previewInput = $_GET['ui_preview'] ?? null;
$previewState = PHP_SAPI === 'cli-server'
    && ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET'
    && in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)
    && getenv('CLINIC_PATIENT_UI_PREVIEW') === '1'
    && is_string($previewInput)
    && isset($previewStates[$previewInput])
        ? $previewInput
        : null;
$previewQuery = $previewState !== null ? ['ui_preview' => $previewState] : [];
$resetUrl = $appointmentsUrl . ($previewQuery !== [] ? '?' . http_build_query($previewQuery) : '');

try {
    if ($previewState === 'history') {
        foreach ([
            ['pending', '25 Jun 2030'],
            ['confirmed', '18 Jun 2030'],
            ['in_progress', '-1 day'],
            ['completed', '-3 days'],
            ['cancelled', '-7 days'],
            ['no_show', '-14 days'],
        ] as $index => [$sampleStatus, $offset]) {
            $start = $now->modify($offset)->setTime(9, 0);
            $appointments[] = [
                'reference' => sprintf('PREVIEW-%02d', $index + 1),
                'doctor' => 'Sample Doctor ' . ($index + 1),
                'service' => 'Sample Consultation',
                'clinic' => 'Sample Clinic',
                'date' => $start->format('d M Y'),
                'time' => '9:00 AM – 9:30 AM',
                'start' => $start,
                'date_ymd' => $start->format('Y-m-d'),
                'start_ts' => $start->getTimestamp(),
                'status' => $sampleStatus,
                'preview_proposal' => $sampleStatus === 'confirmed',
            ];
        }
    } elseif ($previewState === 'error') {
        $loadError = 'Unable to load your appointments. Please try again.';
    } elseif ($previewState === null) {
        $patientService = new PatientService($account);
        $appointmentsBundle = $patientService->loadAppointmentsBundle(100);
        $profile = $appointmentsBundle['profile'];

        if ($profile === null) {
            $loadError = 'Your account has no linked patient profile. Please contact the clinic.';
        } else {
            $patientName = trim($profile['full_name']) ?: $patientName;

            foreach ($appointmentsBundle['appointments'] as $record) {
                $start = (new DateTimeImmutable($record['appointment_start']))->setTimezone($timezone);
                $end = (new DateTimeImmutable($record['appointment_end']))->setTimezone($timezone);
                $appointments[] = [
                    'id' => $record['id'],
                    'reference' => $record['appointment_code'],
                    'doctor' => $record['doctor_name'] ?? 'Doctor unavailable',
                    'service' => $record['service_name'] ?? 'Service unavailable',
                    'clinic' => $record['clinic_name'] ?? 'Clinic unavailable',
                    'date' => $start->format('d M Y'),
                    'date_ymd' => $start->format('Y-m-d'),
                    'start_ts' => $start->getTimestamp(),
                    'time' => $start->format('g:i A') . ' – '
                        . $end->format($start->format('Y-m-d') === $end->format('Y-m-d') ? 'g:i A' : 'd M Y, g:i A'),
                    'start' => $start,
                    'status' => $record['status'],
                ];
            }
        }
    }
} catch (Exception $error) {
    error_log('[patient_appointments] Unable to load appointment history.');
    http_response_code(503);
    $appointments = [];
    $loadError = 'We couldn’t load your appointments. Please try again.';
}

// Calculate appointment summary.
$totalAppointments = count($appointments);

$upcomingAppointments = 0;
$completedAppointments = 0;
$cancelledAppointments = 0;

foreach ($appointments as $appointment) {

    if (
        in_array($appointment['status'], ['confirmed', 'pending'], true)
        && $appointment['start'] > $now
    ) {
        $upcomingAppointments++;
    }

    if ($appointment['status'] === 'completed') {
        $completedAppointments++;
    }

    if ($appointment['status'] === 'cancelled') {
        $cancelledAppointments++;
    }
}

// Build filter option lists from loaded appointments.
$doctorOptions = [];
$clinicOptions = [];
$serviceOptions = [];
foreach ($appointments as $appointment) {
    $dVal = (string) ($appointment['doctor'] ?? '');
    $cVal = (string) ($appointment['clinic'] ?? '');
    $sVal = (string) ($appointment['service'] ?? '');
    if ($dVal !== '') $doctorOptions[$dVal] = $dVal;
    if ($cVal !== '') $clinicOptions[$cVal] = $cVal;
    if ($sVal !== '') $serviceOptions[$sVal] = $sVal;
}
natcasesort($doctorOptions);
natcasesort($clinicOptions);
natcasesort($serviceOptions);

$timeframeLabels = [
    'all' => 'All Timeframes',
    'upcoming' => 'Upcoming',
    'past' => 'Past',
];
$sortLabels = [
    'date_desc' => 'Newest First',
    'date_asc' => 'Oldest First',
];

// Get search and filter values.
$search = trim((string) (filter_input(INPUT_GET, 'search') ?? ''));
$status = strtolower((string) (filter_input(INPUT_GET, 'status') ?? 'all'));
if (!isset($statusLabels[$status])) {
    $status = 'all';
}
$timeframe = strtolower((string) (filter_input(INPUT_GET, 'timeframe') ?? 'all'));
if (!isset($timeframeLabels[$timeframe])) {
    $timeframe = 'all';
}
$validateYmd = static function (string $val) use ($timezone): string {
    $val = trim($val);
    if ($val === '') return '';
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $val, $timezone);
    return ($dt !== false && $dt->format('Y-m-d') === $val) ? $val : '';
};
$dateFrom = $validateYmd((string) (filter_input(INPUT_GET, 'date_from') ?? ''));
$dateTo = $validateYmd((string) (filter_input(INPUT_GET, 'date_to') ?? ''));
if ($dateFrom !== '' && $dateTo !== '' && $dateFrom > $dateTo) {
    [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
}
$doctorFilter = trim((string) (filter_input(INPUT_GET, 'doctor') ?? ''));
if ($doctorFilter !== '' && !isset($doctorOptions[$doctorFilter])) {
    $doctorFilter = '';
}
$clinicFilter = trim((string) (filter_input(INPUT_GET, 'clinic') ?? ''));
if ($clinicFilter !== '' && !isset($clinicOptions[$clinicFilter])) {
    $clinicFilter = '';
}
$serviceFilter = trim((string) (filter_input(INPUT_GET, 'service') ?? ''));
if ($serviceFilter !== '' && !isset($serviceOptions[$serviceFilter])) {
    $serviceFilter = '';
}
$sort = strtolower((string) (filter_input(INPUT_GET, 'sort') ?? 'date_desc'));
if (!isset($sortLabels[$sort])) {
    $sort = 'date_desc';
}
$perPage = 10;
$nowTs = $now->getTimestamp();

// Filter and sort appointments over the complete dataset before pagination.
$sortedAppointments = $appointments;
usort($sortedAppointments, static function (array $a, array $b) use ($sort): int {
    $cmp = $sort === 'date_asc'
        ? ($a['start_ts'] <=> $b['start_ts'])
        : ($b['start_ts'] <=> $a['start_ts']);
    return $cmp !== 0 ? $cmp : strcmp((string) $a['reference'], (string) $b['reference']);
});

$filteredAppointments = [];
$matchingRefs = [];
foreach ($sortedAppointments as $appointment) {
    $searchText = implode(' ', [
        $appointment['reference'],
        $appointment['doctor'],
        $appointment['service'],
        $appointment['clinic'],
        $appointment['date'],
    ]);
    $matchesSearch = $search === '' || mb_stripos($searchText, $search, 0, 'UTF-8') !== false;
    $matchesStatus = $status === 'all' || $appointment['status'] === $status;
    $matchesTimeframe = $timeframe === 'all'
        || ($timeframe === 'upcoming' && $appointment['start_ts'] > $nowTs)
        || ($timeframe === 'past' && $appointment['start_ts'] <= $nowTs);
    $ymd = (string) ($appointment['date_ymd'] ?? '');
    $matchesFrom = $dateFrom === '' || ($ymd !== '' && $ymd >= $dateFrom);
    $matchesTo = $dateTo === '' || ($ymd !== '' && $ymd <= $dateTo);
    $matchesDoctor = $doctorFilter === '' || $appointment['doctor'] === $doctorFilter;
    $matchesClinic = $clinicFilter === '' || $appointment['clinic'] === $clinicFilter;
    $matchesService = $serviceFilter === '' || $appointment['service'] === $serviceFilter;

    if ($matchesSearch && $matchesStatus && $matchesTimeframe && $matchesFrom && $matchesTo && $matchesDoctor && $matchesClinic && $matchesService) {
        $filteredAppointments[] = $appointment;
        $matchingRefs[(string) $appointment['reference']] = count($filteredAppointments) - 1;
    }
}

$filteredCount = count($filteredAppointments);
$totalPages = max(1, (int) ceil($filteredCount / $perPage));
$rawPage = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT);
$currentPage = ($rawPage !== false && $rawPage !== null) ? max(1, min($totalPages, (int) $rawPage)) : 1;
$pageStartIndex = ($currentPage - 1) * $perPage;
$pageEndIndex = $pageStartIndex + $perPage - 1;

$activeFilterCount = ($search !== '' ? 1 : 0)
    + ($status !== 'all' ? 1 : 0)
    + ($timeframe !== 'all' ? 1 : 0)
    + ($dateFrom !== '' ? 1 : 0)
    + ($dateTo !== '' ? 1 : 0)
    + ($doctorFilter !== '' ? 1 : 0)
    + ($clinicFilter !== '' ? 1 : 0)
    + ($serviceFilter !== '' ? 1 : 0);

$buildPageUrl = static function (int $targetPage) use ($appointmentsUrl, $previewQuery, $search, $status, $timeframe, $dateFrom, $dateTo, $doctorFilter, $clinicFilter, $serviceFilter, $sort): string {
    $params = $previewQuery + array_filter([
        'search' => $search,
        'status' => $status !== 'all' ? $status : '',
        'timeframe' => $timeframe !== 'all' ? $timeframe : '',
        'date_from' => $dateFrom,
        'date_to' => $dateTo,
        'doctor' => $doctorFilter,
        'clinic' => $clinicFilter,
        'service' => $serviceFilter,
        'sort' => $sort !== 'date_desc' ? $sort : '',
        'page' => $targetPage > 1 ? (string) $targetPage : '',
    ], static fn(string $v): bool => $v !== '');
    return $appointmentsUrl . ($params !== [] ? '?' . http_build_query($params) : '');
};

$doctorCodes = $previewState === null && $appointments !== []
    ? ($appointmentsBundle['doctor_codes'] ?? $patientService->resolveAppointmentDoctorCodes(array_column($appointments, 'id')))
    : [];

ob_start();
?>

<div class="patient-dashboard">

    <?php if ($previewState !== null): ?>
        <section class="appointment-detail-action-panel" aria-labelledby="appointment-preview-title">
            <div>
                <h2 id="appointment-preview-title">Development preview</h2>
                <p>Sample appointment states for layout testing. Your live appointments are not shown here.</p>
            </div>
            <nav class="appointment-detail-action-buttons" aria-label="Appointment preview states">
                <?php foreach ($previewStates as $state => $label): ?>
                    <a href="<?= dashboardEscape($appointmentsUrl . '?ui_preview=' . rawurlencode($state)) ?>"
                       class="ui-btn ui-btn--<?= $state === $previewState ? 'primary' : 'outline' ?> ui-btn--small ui-btn--rounded-md"
                       <?= $state === $previewState ? 'aria-current="page"' : '' ?>>
                        <?= dashboardEscape($label) ?>
                    </a>
                <?php endforeach; ?>
                <a href="<?= dashboardEscape($appointmentsUrl) ?>" class="ui-btn ui-btn--outline ui-btn--small ui-btn--rounded-md">
                    Back to live appointments
                </a>
            </nav>
        </section>
    <?php endif; ?>

    <!-- Appointment summary cards -->

    <?php if ($loadError === ''): ?>
    <div class="appointment-summary-grid">

        <?= renderStatCard([
            'label' => 'Total Appointments',
            'value' => $totalAppointments,
            'icon' => 'calendar-days',
        ]) ?>

        <?= renderStatCard([
            'label' => 'Upcoming Appointments',
            'value' => $upcomingAppointments,
            'icon' => 'calendar-clock',
        ]) ?>

        <?= renderStatCard([
            'label' => 'Completed Appointments',
            'value' => $completedAppointments,
            'icon' => 'calendar-check',
        ]) ?>

        <?= renderStatCard([
            'label' => 'Cancelled Appointments',
            'value' => $cancelledAppointments,
            'icon' => 'calendar-x',
        ]) ?>

    </div>
    <?php endif; ?>

    <!-- Quick booking action -->

    <section class="patient-quick-actions">

        <div>

            <h2>Need a new appointment?</h2>

            <p>
                Find a doctor and select a consultation session.
            </p>

        </div>

        <div class="patient-action-buttons">

            <a href="/patient/doctors.php"
               class="ui-btn ui-btn--primary ui-btn--medium ui-btn--rounded-md ui-btn--hover">

                <i data-lucide="calendar-plus"></i>

                <span class="ui-btn__text">
                    Book Appointment
                </span>

            </a>

        </div>

    </section>

    <!-- Appointment history -->

    <section class="appointment-panel">

        <div class="appointment-panel-header">

            <div>

                <h2>Appointment History</h2>

                <p>
                    View your upcoming and previous appointments.
                </p>

            </div>

        </div>

        <?php if ($loadError !== ''): ?>
            <div class="appointment-empty" role="alert">
                <i data-lucide="alert-circle"></i>
                <h3>Appointments unavailable</h3>
                <p><?= dashboardEscape($loadError) ?></p>
                <a href="<?= dashboardEscape($appointmentsUrl . '?' . http_build_query($previewQuery + [
                    'search' => $search,
                    'status' => $status,
                ])) ?>" class="ui-btn ui-btn--outline ui-btn--medium ui-btn--rounded-md">
                    <span class="ui-btn__text"><?= $previewState === 'error' ? 'Reload preview' : 'Try Again' ?></span>
                </a>
            </div>
        <?php elseif ($totalAppointments === 0): ?>
            <div class="appointment-empty">
                <i data-lucide="calendar-x"></i>
                <h3>No appointments yet</h3>
                <p>Your appointments will appear here after you book.</p>
            </div>
        <?php else: ?>

        <!-- Search and filter form -->

        <form action="/patient/appointments.php"
              method="get"
              class="appointment-filter-form">

            <?php if ($previewState !== null): ?>
                <input type="hidden" name="ui_preview" value="<?= dashboardEscape($previewState) ?>">
            <?php endif; ?>

            <div class="appointment-filter-field">

                <label for="appointment-search">
                    Search Appointments
                </label>

                <input
                    type="search"
                    id="appointment-search"
                    name="search"
                    placeholder="Reference, doctor, service or clinic"
                    value="<?= dashboardEscape($search) ?>"
                >

            </div>

            <div class="appointment-filter-field">

                <label for="appointment-status">
                    Appointment Status
                </label>

                <select
                    id="appointment-status"
                    name="status"
                >

                    <?php foreach ($statusLabels as $option => $label): ?>

                        <option
                            value="<?= dashboardEscape($option) ?>"
                            <?= $status === $option ? 'selected' : '' ?>
                        >

                            <?= dashboardEscape($label) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <div class="appointment-filter-field">
                <label for="appointment-timeframe">Timeframe</label>
                <select id="appointment-timeframe" name="timeframe">
                    <?php foreach ($timeframeLabels as $opt => $label): ?>
                        <option value="<?= dashboardEscape($opt) ?>" <?= $timeframe === $opt ? 'selected' : '' ?>>
                            <?= dashboardEscape($label) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="appointment-filter-field">
                <label for="appointment-doctor">Doctor</label>
                <select id="appointment-doctor" name="doctor">
                    <option value="">All Doctors</option>
                    <?php foreach ($doctorOptions as $dOpt): ?>
                        <option value="<?= dashboardEscape($dOpt) ?>" <?= $doctorFilter === $dOpt ? 'selected' : '' ?>>
                            <?= dashboardEscape($dOpt) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="appointment-filter-field">
                <label for="appointment-clinic">Clinic</label>
                <select id="appointment-clinic" name="clinic">
                    <option value="">All Clinics</option>
                    <?php foreach ($clinicOptions as $cOpt): ?>
                        <option value="<?= dashboardEscape($cOpt) ?>" <?= $clinicFilter === $cOpt ? 'selected' : '' ?>>
                            <?= dashboardEscape($cOpt) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="appointment-filter-field">
                <label for="appointment-service">Healthcare Service</label>
                <select id="appointment-service" name="service">
                    <option value="">All Services</option>
                    <?php foreach ($serviceOptions as $sOpt): ?>
                        <option value="<?= dashboardEscape($sOpt) ?>" <?= $serviceFilter === $sOpt ? 'selected' : '' ?>>
                            <?= dashboardEscape($sOpt) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="appointment-filter-field">
                <label for="appointment-date-from">Date From</label>
                <input type="date" id="appointment-date-from" name="date_from" value="<?= dashboardEscape($dateFrom) ?>">
            </div>

            <div class="appointment-filter-field">
                <label for="appointment-date-to">Date To</label>
                <input type="date" id="appointment-date-to" name="date_to" value="<?= dashboardEscape($dateTo) ?>">
            </div>

            <div class="appointment-filter-field">
                <label for="appointment-sort">Sort Order</label>
                <select id="appointment-sort" name="sort">
                    <?php foreach ($sortLabels as $opt => $label): ?>
                        <option value="<?= dashboardEscape($opt) ?>" <?= $sort === $opt ? 'selected' : '' ?>>
                            <?= dashboardEscape($label) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="appointment-filter-actions">

                <?= renderButton([
                    'text' => 'Apply Filters',
                    'type' => 'submit',
                    'variant' => 'primary',
                ]) ?>

                <a href="<?= dashboardEscape($resetUrl) ?>"
                   class="ui-btn ui-btn--outline ui-btn--medium ui-btn--rounded-md">

                    <span class="ui-btn__text">
                        Clear Filters
                    </span>

                </a>

            </div>

        </form>

        <div class="appointment-result-meta">
            <p class="appointment-result-count">
                Showing <span id="appointment-result-count"><?= $filteredCount ?></span>
                of <?= $totalAppointments ?> appointments
                (<span id="appointment-page-summary">Page <?= $currentPage ?> of <?= $totalPages ?></span>)
            </p>
            <p class="appointment-active-filters" id="appointment-active-filters"<?= $activeFilterCount === 0 ? ' hidden' : '' ?>>
                <span id="appointment-active-filter-count"><?= $activeFilterCount ?></span> active filter(s)
            </p>
        </div>

        <!-- Empty state -->

        <div class="appointment-empty" id="appointment-empty-state"<?= empty($filteredAppointments) ? '' : ' hidden' ?>>

            <i data-lucide="calendar-x"></i>

            <h3>No matching appointments</h3>

            <p>
                Try changing your search or appointment status.
            </p>

            <a href="<?= dashboardEscape($resetUrl) ?>"
               id="appointment-empty-reset"
               class="ui-btn ui-btn--outline ui-btn--medium ui-btn--rounded-md">

                <span class="ui-btn__text">
                    Clear Filters
                </span>

            </a>

        </div>

        <div class="appointment-list" id="appointment-list"<?= empty($filteredAppointments) ? ' hidden' : '' ?>>

            <?php foreach ($sortedAppointments as $appointment): ?>

                <?php
                $appointmentSearchText = implode(' ', [
                    $appointment['reference'],
                    $appointment['doctor'],
                    $appointment['service'],
                    $appointment['clinic'],
                    $appointment['date'],
                ]);
                $matchIdx = $matchingRefs[(string) $appointment['reference']] ?? null;
                $isInitialMatch = $matchIdx !== null && $matchIdx >= $pageStartIndex && $matchIdx <= $pageEndIndex;
                ?>

                <article class="appointment-card"
                         data-search="<?= dashboardEscape(strtolower($appointmentSearchText)) ?>"
                         data-status="<?= dashboardEscape((string) $appointment['status']) ?>"
                         data-doctor="<?= dashboardEscape((string) $appointment['doctor']) ?>"
                         data-clinic="<?= dashboardEscape((string) $appointment['clinic']) ?>"
                         data-service="<?= dashboardEscape((string) $appointment['service']) ?>"
                         data-date="<?= dashboardEscape((string) ($appointment['date_ymd'] ?? '')) ?>"
                         data-start-ts="<?= dashboardEscape((string) ($appointment['start_ts'] ?? 0)) ?>"
                         data-ref="<?= dashboardEscape((string) $appointment['reference']) ?>"<?= $isInitialMatch ? '' : ' style="display:none"' ?>>

                        <div class="appointment-card-header">

                            <div class="appointment-doctor">

                                <div class="appointment-doctor-icon">

                                    <i data-lucide="stethoscope"></i>

                                </div>

                                <div>

                                    <h3>
                                        <?= dashboardEscape(
                                            $appointment['doctor']
                                        ) ?>
                                    </h3>

                                    <p>
                                        <?= dashboardEscape(
                                            $appointment['service']
                                        ) ?>
                                    </p>

                                    <span class="appointment-reference">

                                        <?= dashboardEscape(
                                            $appointment['reference']
                                        ) ?>

                                    </span>

                                </div>

                            </div>

                            <span class="appointment-status appointment-status--<?= dashboardEscape($appointment['status']) ?>">

                                <?= dashboardEscape(
                                    $statusLabels[$appointment['status']] ?? 'Status unavailable'
                                ) ?>

                            </span>

                        </div>

                        <div class="appointment-card-details">

                            <div class="appointment-detail">

                                <i data-lucide="calendar"></i>

                                <div>

                                    <span>Appointment Date</span>

                                    <strong>
                                        <?= dashboardEscape(
                                            $appointment['date']
                                        ) ?>
                                    </strong>

                                </div>

                            </div>

                            <div class="appointment-detail">

                                <i data-lucide="clock"></i>

                                <div>

                                    <span>Appointment Time</span>

                                    <strong>
                                        <?= dashboardEscape(
                                            $appointment['time']
                                        ) ?>
                                    </strong>

                                </div>

                            </div>

                            <div class="appointment-detail">

                                <i data-lucide="map-pin"></i>

                                <div>

                                    <span>Clinic</span>

                                    <strong>
                                        <?= dashboardEscape(
                                            $appointment['clinic']
                                        ) ?>
                                    </strong>

                                </div>

                            </div>

                        </div>

                        <?php if (!empty($appointment['preview_proposal'])): ?>
                            <div class="appointment-proposal-notice">
                                <i data-lucide="calendar-clock" aria-hidden="true"></i>
                                <div>
                                    <strong>Reschedule proposed</strong>
                                    <p>Review the proposed time and expiry in Appointment Details.</p>
                                </div>
                            </div>
                        <?php endif; ?>

                        <div class="appointment-card-actions">

                            <?php $doctorCode = $doctorCodes[$appointment['id'] ?? ''] ?? null; ?>
                            <?php if ($doctorCode !== null): ?>
                                <a href="/patient/doctor-profile.php?code=<?= dashboardEscape(rawurlencode($doctorCode)) ?>"
                                   class="ui-btn ui-btn--outline ui-btn--medium ui-btn--rounded-md ui-btn--hover">
                                    View Doctor
                                </a>
                            <?php else: ?>
                                <p class="appointment-doctor-link-note">Doctor profile link unavailable for this appointment.</p>
                                <?= renderButton([
                                    'text' => 'View Doctor',
                                    'variant' => 'outline',
                                    'disabled' => true,
                                ]) ?>
                            <?php endif; ?>

                            <?php if ($previewState === null): ?>
                                <a href="/patient/appointment-details.php?reference=<?= dashboardEscape(rawurlencode($appointment['reference'])) ?>"
                                   class="ui-btn ui-btn--primary ui-btn--medium ui-btn--rounded-md ui-btn--hover">
                                    <i data-lucide="eye"></i>
                                    <span class="ui-btn__text">View Details</span>
                                </a>
                            <?php elseif (!empty($appointment['preview_proposal'])): ?>
                                <a href="/patient/appointment-details.php?ui_preview=pending"
                                   class="ui-btn ui-btn--primary ui-btn--medium ui-btn--rounded-md ui-btn--hover">
                                    <i data-lucide="eye"></i>
                                    <span class="ui-btn__text">Preview Appointment Details</span>
                                </a>
                            <?php else: ?>
                                <?= renderButton(['text' => 'View Details', 'variant' => 'primary', 'disabled' => true]) ?>
                            <?php endif; ?>

                        </div>

                    </article>

                <?php endforeach; ?>

            </div>

            <nav class="appointment-pagination" id="appointment-pagination" aria-label="Appointments pagination"<?= $totalPages <= 1 ? ' hidden' : '' ?>>
                <a href="<?= dashboardEscape($buildPageUrl(max(1, $currentPage - 1))) ?>"
                   class="ui-btn ui-btn--outline ui-btn--small ui-btn--rounded-md"
                   data-page-nav="prev"<?= $currentPage <= 1 ? ' aria-disabled="true"' : '' ?>>Previous</a>
                <span class="appointment-pagination__info" id="appointment-pagination-info">
                    Page <?= $currentPage ?> of <?= $totalPages ?>
                </span>
                <a href="<?= dashboardEscape($buildPageUrl(min($totalPages, $currentPage + 1))) ?>"
                   class="ui-btn ui-btn--outline ui-btn--small ui-btn--rounded-md"
                   data-page-nav="next"<?= $currentPage >= $totalPages ? ' aria-disabled="true"' : '' ?>>Next</a>
            </nav>

        <?php endif; ?>

    </section>

</div>

<script>
    (function () {
        const form = document.querySelector('form.appointment-filter-form');
        const searchInput = document.getElementById('appointment-search');
        const statusSelect = document.getElementById('appointment-status');
        const timeframeSelect = document.getElementById('appointment-timeframe');
        const dateFromInput = document.getElementById('appointment-date-from');
        const dateToInput = document.getElementById('appointment-date-to');
        const doctorSelect = document.getElementById('appointment-doctor');
        const clinicSelect = document.getElementById('appointment-clinic');
        const serviceSelect = document.getElementById('appointment-service');
        const sortSelect = document.getElementById('appointment-sort');
        const listEl = document.getElementById('appointment-list');
        const emptyEl = document.getElementById('appointment-empty-state');
        const countEl = document.getElementById('appointment-result-count');
        const pageSummaryEl = document.getElementById('appointment-page-summary');
        const activeFiltersEl = document.getElementById('appointment-active-filters');
        const activeFilterCountEl = document.getElementById('appointment-active-filter-count');
        const paginationEl = document.getElementById('appointment-pagination');
        const paginationInfoEl = document.getElementById('appointment-pagination-info');
        const prevBtn = paginationEl ? paginationEl.querySelector('[data-page-nav="prev"]') : null;
        const nextBtn = paginationEl ? paginationEl.querySelector('[data-page-nav="next"]') : null;
        const resetBtn = form ? form.querySelector('a.ui-btn') : null;
        const emptyResetBtn = document.getElementById('appointment-empty-reset');
        if (!form || !searchInput || !statusSelect || !listEl) {
            return;
        }
        const perPage = 10;
        let currentPage = <?= (int) $currentPage ?>;
        const cards = Array.from(listEl.querySelectorAll('article.appointment-card'));

        function applyFilters(syncUrl, resetPage) {
            if (resetPage) {
                currentPage = 1;
            }
            const q = searchInput.value.trim().toLowerCase();
            const status = statusSelect.value || 'all';
            const timeframe = timeframeSelect ? timeframeSelect.value : 'all';
            let dateFrom = dateFromInput ? dateFromInput.value : '';
            let dateTo = dateToInput ? dateToInput.value : '';
            if (dateFrom && dateTo && dateFrom > dateTo) {
                const tmp = dateFrom;
                dateFrom = dateTo;
                dateTo = tmp;
            }
            const doctor = doctorSelect ? doctorSelect.value : '';
            const clinic = clinicSelect ? clinicSelect.value : '';
            const service = serviceSelect ? serviceSelect.value : '';
            const sort = sortSelect ? sortSelect.value : 'date_desc';
            const nowSec = Math.floor(Date.now() / 1000);

            const sorted = cards.slice().sort((a, b) => {
                const ta = Number(a.dataset.startTs || 0);
                const tb = Number(b.dataset.startTs || 0);
                const cmp = sort === 'date_asc' ? (ta - tb) : (tb - ta);
                if (cmp !== 0) return cmp;
                return (a.dataset.ref || '').localeCompare(b.dataset.ref || '');
            });

            const matching = [];
            for (const card of sorted) {
                listEl.appendChild(card);
                const haystack = card.dataset.search || '';
                const cardStatus = card.dataset.status || '';
                const cardTs = Number(card.dataset.startTs || 0);
                const cardDate = card.dataset.date || '';
                const matchSearch = !q || haystack.includes(q);
                const matchStatus = status === 'all' || cardStatus === status;
                const matchTime = timeframe === 'all'
                    || (timeframe === 'upcoming' && cardTs > nowSec)
                    || (timeframe === 'past' && cardTs <= nowSec);
                const matchFrom = !dateFrom || (cardDate !== '' && cardDate >= dateFrom);
                const matchTo = !dateTo || (cardDate !== '' && cardDate <= dateTo);
                const matchDoc = !doctor || (card.dataset.doctor || '') === doctor;
                const matchClinic = !clinic || (card.dataset.clinic || '') === clinic;
                const matchSvc = !service || (card.dataset.service || '') === service;

                if (matchSearch && matchStatus && matchTime && matchFrom && matchTo && matchDoc && matchClinic && matchSvc) {
                    matching.push(card);
                } else {
                    card.style.display = 'none';
                }
            }

            const totalFiltered = matching.length;
            const totalPages = Math.max(1, Math.ceil(totalFiltered / perPage));
            if (currentPage > totalPages) currentPage = totalPages;
            if (currentPage < 1) currentPage = 1;
            const startIdx = (currentPage - 1) * perPage;
            const endIdx = startIdx + perPage;

            for (let i = 0; i < matching.length; i += 1) {
                matching[i].style.display = (i >= startIdx && i < endIdx) ? '' : 'none';
            }

            if (countEl) countEl.textContent = String(totalFiltered);
            if (pageSummaryEl) pageSummaryEl.textContent = `Page ${currentPage} of ${totalPages}`;
            const activeCount = (q ? 1 : 0) + (status !== 'all' ? 1 : 0) + (timeframe !== 'all' ? 1 : 0)
                + (dateFrom ? 1 : 0) + (dateTo ? 1 : 0) + (doctor ? 1 : 0) + (clinic ? 1 : 0) + (service ? 1 : 0);
            if (activeFilterCountEl) activeFilterCountEl.textContent = String(activeCount);
            if (activeFiltersEl) activeFiltersEl.hidden = activeCount === 0;

            listEl.hidden = totalFiltered === 0;
            if (emptyEl) emptyEl.hidden = totalFiltered > 0;

            if (paginationEl) {
                paginationEl.hidden = totalPages <= 1;
                if (paginationInfoEl) paginationInfoEl.textContent = `Page ${currentPage} of ${totalPages}`;
                if (prevBtn) prevBtn.setAttribute('aria-disabled', currentPage <= 1 ? 'true' : 'false');
                if (nextBtn) nextBtn.setAttribute('aria-disabled', currentPage >= totalPages ? 'true' : 'false');
            }

            if (syncUrl && window.history && typeof window.history.replaceState === 'function') {
                const params = new URLSearchParams(window.location.search);
                if (searchInput.value.trim()) params.set('search', searchInput.value.trim()); else params.delete('search');
                if (status && status !== 'all') params.set('status', status); else params.delete('status');
                if (timeframe && timeframe !== 'all') params.set('timeframe', timeframe); else params.delete('timeframe');
                if (dateFrom) params.set('date_from', dateFrom); else params.delete('date_from');
                if (dateTo) params.set('date_to', dateTo); else params.delete('date_to');
                if (doctor) params.set('doctor', doctor); else params.delete('doctor');
                if (clinic) params.set('clinic', clinic); else params.delete('clinic');
                if (service) params.set('service', service); else params.delete('service');
                if (sort && sort !== 'date_desc') params.set('sort', sort); else params.delete('sort');
                if (currentPage > 1) params.set('page', String(currentPage)); else params.delete('page');
                const nextUrl = '/patient/appointments.php' + (params.toString() ? '?' + params.toString() : '');
                window.history.replaceState({}, '', nextUrl);
            }
        }

        function resetFilters(e) {
            e.preventDefault();
            searchInput.value = '';
            statusSelect.value = 'all';
            if (timeframeSelect) timeframeSelect.value = 'all';
            if (dateFromInput) dateFromInput.value = '';
            if (dateToInput) dateToInput.value = '';
            if (doctorSelect) doctorSelect.value = '';
            if (clinicSelect) clinicSelect.value = '';
            if (serviceSelect) serviceSelect.value = '';
            if (sortSelect) sortSelect.value = 'date_desc';
            applyFilters(true, true);
        }

        searchInput.addEventListener('input', () => applyFilters(true, true));
        [statusSelect, timeframeSelect, dateFromInput, dateToInput, doctorSelect, clinicSelect, serviceSelect, sortSelect]
            .filter(Boolean)
            .forEach((el) => el.addEventListener('change', () => applyFilters(true, true)));
        form.addEventListener('submit', (e) => {
            e.preventDefault();
            applyFilters(true, true);
        });
        if (prevBtn) {
            prevBtn.addEventListener('click', (e) => {
                e.preventDefault();
                if (currentPage > 1) { currentPage -= 1; applyFilters(true, false); }
            });
        }
        if (nextBtn) {
            nextBtn.addEventListener('click', (e) => {
                e.preventDefault();
                currentPage += 1;
                applyFilters(true, false);
            });
        }
        if (resetBtn) resetBtn.addEventListener('click', resetFilters);
        if (emptyResetBtn) emptyResetBtn.addEventListener('click', resetFilters);
    })();
</script>

<?php
$content = ob_get_clean();
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1">

    <title>My Appointments | Healthcare Clinic</title>

    <link rel="stylesheet" href="/assets/css/theme.css">
    <link rel="stylesheet" href="/assets/css/components.css">
    <link rel="stylesheet" href="/assets/css/layout.css">
    <link rel="stylesheet" href="/assets/css/patient.css">

    <script
        defer
        src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js">
    </script>

    <script defer src="/assets/js/layout.js"></script>

</head>

<body>

<?= renderPatientLayout($account, [

    'activePage' => 'appointments',

    'pageTitle' => 'My Appointments',

    'pageDescription' =>
        'View and manage your healthcare appointments.',

    'breadcrumbs' => [
        ['label' => 'Patient Portal', 'url' => '/patient/index.php'],
        ['label' => 'My Appointments'],
    ],

    'content' => $content,

], $previewState === null ? $patientName : null, $patientService ?? null) ?>

<script>

    document.addEventListener('DOMContentLoaded', () => {

        window.lucide?.createIcons();

    });

</script>

</body>

</html>
