<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth-guard.php';
require_once __DIR__ . '/../../app/services/patient-service.php';
require_once __DIR__ . '/../../app/components/layout/dashboard-layout.php';
require_once __DIR__ . '/../../app/components/ui/stat-card.php';
require_once __DIR__ . '/../../app/components/ui/button.php';

// Allow only authenticated patients.
$account = requireAccount('patient');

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

try {
    $patientService = new PatientService($account);
    $profile = $patientService->getProfile();

    if ($profile === null) {
        $loadError = 'Your account has no linked patient profile. Please contact the clinic.';
    } else {
        $patientName = trim($profile['full_name']) ?: $patientName;

        foreach ($patientService->getAppointmentHistory() as $record) {
            $start = (new DateTimeImmutable($record['appointment_start']))->setTimezone($timezone);
            $end = (new DateTimeImmutable($record['appointment_end']))->setTimezone($timezone);
            $appointments[] = [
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

// Patient sidebar navigation.
$navigation = [
    [
        'label' => 'Patient Portal',
        'children' => [
            [
                'id' => 'dashboard',
                'label' => 'Dashboard',
                'icon' => 'layout-dashboard',
                'url' => '/patient/index.php',
            ],
            [
                'id' => 'doctors',
                'label' => 'Find Doctors',
                'icon' => 'stethoscope',
                'url' => '/patient/doctors.php',
            ],
            [
                'id' => 'appointments',
                'label' => 'My Appointments',
                'icon' => 'calendar-days',
                'url' => '/patient/appointments.php',
            ],
        ],
    ],
];

ob_start();
?>

<div class="patient-dashboard">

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
                <a href="/patient/appointments.php?<?= dashboardEscape(http_build_query([
                    'search' => $search,
                    'status' => $status,
                ])) ?>" class="ui-btn ui-btn--outline ui-btn--medium ui-btn--rounded-md">
                    <span class="ui-btn__text">Try Again</span>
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

            <div class="appointment-filter-field">

                <label for="appointment-search">
                    Search Appointments
                </label>

                <input
                    type="search"
                    id="appointment-search"
                    name="search"
                    placeholder="Doctor, reference or clinic..."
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

                <a href="/patient/appointments.php"
                   class="ui-btn ui-btn--outline ui-btn--medium ui-btn--rounded-md">

                    <span class="ui-btn__text">
                        Reset
                    </span>

                </a>

            </div>

        </form>

        <p class="appointment-result-count">

            Showing <?= count($filteredAppointments) ?>
            of <?= $totalAppointments ?> appointments

        </p>

        <?php if (empty($filteredAppointments)): ?>

            <!-- Empty state -->

            <div class="appointment-empty">

                <i data-lucide="calendar-x"></i>

                <h3>No appointments found</h3>

                <p>
                    Try changing your search or appointment status.
                </p>

                <a href="/patient/appointments.php"
                   class="ui-btn ui-btn--outline ui-btn--medium ui-btn--rounded-md">

                    <span class="ui-btn__text">
                        Clear Filters
                    </span>

                </a>

            </div>

        <?php else: ?>

            <div class="appointment-list">

                <?php foreach ($filteredAppointments as $appointment): ?>

                    <article class="appointment-card">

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

                        <!-- Appointment actions -->

                        <div class="appointment-card-actions">

                            <?= renderButton([
                                'text' => 'View Doctor',
                                'type' => 'button',
                                'variant' => 'outline',
                                'disabled' => true,
                            ]) ?>

                            <a href="/patient/appointment-details.php?reference=<?= dashboardEscape(rawurlencode($appointment['reference'])) ?>"
                               class="ui-btn ui-btn--primary ui-btn--medium ui-btn--rounded-md ui-btn--hover">
                                <i data-lucide="eye"></i>
                                <span class="ui-btn__text">View Details</span>
                            </a>

                        </div>

                    </article>

                <?php endforeach; ?>

            </div>

        <?php endif; ?>
        <?php endif; ?>

    </section>

</div>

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

<?= renderDashboardLayout([

    'role' => 'patient',

    'navigation' => $navigation,

    'activePage' => 'appointments',

    'pageTitle' => 'My Appointments',

    'pageDescription' =>
        'View and manage your healthcare appointments.',

    'breadcrumbs' => [
        ['label' => 'Patient Portal'],
        ['label' => 'My Appointments'],
    ],

    'user' => [
        'name' => $patientName,
        'roleLabel' => 'Patient',
    ],

    'showSidebarUser' => true,

    'notifications' => true,

    'content' => $content,

]) ?>

<script>

    document.addEventListener('DOMContentLoaded', () => {

        window.lucide?.createIcons();

    });

</script>

</body>

</html>
