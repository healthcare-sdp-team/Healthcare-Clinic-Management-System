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

// Get search and filter values.
$search = trim(
    (string) (filter_input(INPUT_GET, 'search') ?? '')
);

$status = strtolower((string) (filter_input(INPUT_GET, 'status') ?? 'all'));
if (!isset($statusLabels[$status])) {
    $status = 'all';
}

// Filter appointments.
$filteredAppointments = [];

foreach ($appointments as $appointment) {

    $searchText = implode(' ', [
        $appointment['reference'],
        $appointment['doctor'],
        $appointment['service'],
        $appointment['clinic'],
        $appointment['date'],
    ]);

    $matchesSearch =
        $search === '' ||
        mb_stripos($searchText, $search, 0, 'UTF-8') !== false;

    $matchesStatus =
        $status === 'all' ||
        $appointment['status'] === $status;

    if ($matchesSearch && $matchesStatus) {
        $filteredAppointments[] = $appointment;
    }
}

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

            <div class="appointment-filter-actions">

                <?= renderButton([
                    'text' => 'Search',
                    'type' => 'submit',
                    'variant' => 'primary',
                ]) ?>

                <a href="<?= dashboardEscape($resetUrl) ?>"
                   class="ui-btn ui-btn--outline ui-btn--medium ui-btn--rounded-md">

                    <span class="ui-btn__text">
                        Reset
                    </span>

                </a>

            </div>

        </form>

        <p class="appointment-result-count">

            Showing <span id="appointment-result-count"><?= count($filteredAppointments) ?></span>
            of <?= $totalAppointments ?> appointments

        </p>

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

            <?php foreach ($appointments as $appointment): ?>

                <?php
                $appointmentSearchText = implode(' ', [
                    $appointment['reference'],
                    $appointment['doctor'],
                    $appointment['service'],
                    $appointment['clinic'],
                    $appointment['date'],
                ]);
                $isInitialMatch =
                    ($search === '' || mb_stripos($appointmentSearchText, $search, 0, 'UTF-8') !== false) &&
                    ($status === 'all' || $appointment['status'] === $status);
                ?>

                <article class="appointment-card"
                         data-search="<?= dashboardEscape(strtolower($appointmentSearchText)) ?>"
                         data-status="<?= dashboardEscape((string) $appointment['status']) ?>"<?= $isInitialMatch ? '' : ' style="display:none"' ?>>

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

        <?php endif; ?>

    </section>

</div>

<script>
    (function () {
        const form = document.querySelector('form.appointment-filter-form');
        const searchInput = document.getElementById('appointment-search');
        const statusSelect = document.getElementById('appointment-status');
        const listEl = document.getElementById('appointment-list');
        const emptyEl = document.getElementById('appointment-empty-state');
        const countEl = document.getElementById('appointment-result-count');
        const resetBtn = form ? form.querySelector('a.ui-btn') : null;
        const emptyResetBtn = document.getElementById('appointment-empty-reset');
        if (!form || !searchInput || !statusSelect || !listEl) {
            return;
        }
        const cards = Array.from(listEl.querySelectorAll('article.appointment-card'));

        function applyFilters(syncUrl) {
            const q = searchInput.value.trim().toLowerCase();
            const status = statusSelect.value || 'all';
            let visible = 0;
            for (let i = 0; i < cards.length; i += 1) {
                const card = cards[i];
                const haystack = card.dataset.search || '';
                const cardStatus = card.dataset.status || '';
                const match = (!q || haystack.includes(q)) && (status === 'all' || cardStatus === status);
                card.style.display = match ? '' : 'none';
                if (match) {
                    visible += 1;
                }
            }
            if (countEl) {
                countEl.textContent = String(visible);
            }
            listEl.hidden = visible === 0;
            if (emptyEl) {
                emptyEl.hidden = visible > 0;
            }
            if (syncUrl && window.history && typeof window.history.replaceState === 'function') {
                const params = new URLSearchParams(window.location.search);
                if (searchInput.value.trim()) params.set('search', searchInput.value.trim());
                else params.delete('search');
                if (status && status !== 'all') params.set('status', status);
                else params.delete('status');
                const nextUrl = '/patient/appointments.php' + (params.toString() ? '?' + params.toString() : '');
                window.history.replaceState({}, '', nextUrl);
            }
        }

        function resetFilters(e) {
            e.preventDefault();
            searchInput.value = '';
            statusSelect.value = 'all';
            applyFilters(true);
        }

        searchInput.addEventListener('input', () => applyFilters(true));
        statusSelect.addEventListener('change', () => applyFilters(true));
        form.addEventListener('submit', (e) => {
            e.preventDefault();
            applyFilters(true);
        });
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