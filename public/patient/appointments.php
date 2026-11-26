<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth-guard.php';
require_once __DIR__ . '/../../app/components/layout/dashboard-layout.php';
require_once __DIR__ . '/../../app/components/ui/stat-card.php';
require_once __DIR__ . '/../../app/components/ui/button.php';

// Allow only authenticated patients.
$account = requireAccount('patient');

// Load temporary appointment information.
$appointments = require __DIR__ . '/../../app/data/patient-appointments.php';

// Calculate appointment summary.
$totalAppointments = count($appointments);

$upcomingAppointments = 0;
$completedAppointments = 0;
$cancelledAppointments = 0;

foreach ($appointments as $appointment) {

    if (
        $appointment['status'] === 'Confirmed' ||
        $appointment['status'] === 'Pending'
    ) {
        $upcomingAppointments++;
    }

    if ($appointment['status'] === 'Completed') {
        $completedAppointments++;
    }

    if ($appointment['status'] === 'Cancelled') {
        $cancelledAppointments++;
    }
}

// Get search and filter values.
$search = trim(
    (string) (filter_input(INPUT_GET, 'search') ?? '')
);

$status = (string) (
    filter_input(INPUT_GET, 'status') ?? 'All'
);

$allowedStatuses = [
    'All',
    'Confirmed',
    'Pending',
    'Completed',
    'Cancelled',
];

if (!in_array($status, $allowedStatuses, true)) {
    $status = 'All';
}

// Filter appointments.
$filteredAppointments = [];

foreach ($appointments as $appointment) {

    $searchText = implode(' ', [
        $appointment['reference'],
        $appointment['doctor'],
        $appointment['specialisation'],
        $appointment['clinic'],
        $appointment['date'],
    ]);

    $matchesSearch =
        $search === '' ||
        stripos($searchText, $search) !== false;

    $matchesStatus =
        $status === 'All' ||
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

                    <?php foreach ($allowedStatuses as $option): ?>

                        <option
                            value="<?= dashboardEscape($option) ?>"
                            <?= $status === $option ? 'selected' : '' ?>
                        >

                            <?= dashboardEscape(
                                $option === 'All'
                                    ? 'All Statuses'
                                    : $option
                            ) ?>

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
                                            $appointment['specialisation']
                                        ) ?>
                                    </p>

                                    <span class="appointment-reference">

                                        <?= dashboardEscape(
                                            $appointment['reference']
                                        ) ?>

                                    </span>

                                </div>

                            </div>

                            <span class="appointment-status appointment-status--<?= dashboardEscape(strtolower($appointment['status'])) ?>">

                                <?= dashboardEscape(
                                    $appointment['status']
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

                            <div class="appointment-detail">

                                <i data-lucide="wallet"></i>

                                <div>

                                    <span>Consultation Fee</span>

                                    <strong>
                                        Rs. <?= number_format(
                                            $appointment['fee'],
                                            2
                                        ) ?>
                                    </strong>

                                </div>

                            </div>

                        </div>

                        <!-- Appointment actions -->

                        <div class="appointment-card-actions">

                            <a href="/patient/doctor-profile.php?id=<?= (int) $appointment['doctor_id'] ?>"
                               class="ui-btn ui-btn--outline ui-btn--medium ui-btn--rounded-md ui-btn--hover">

                                <span class="ui-btn__text">
                                    View Doctor
                                </span>

                            </a>

                            <a href="/patient/appointment-details.php?reference=<?= dashboardEscape(rawurlencode($appointment['reference'])) ?>"
                               class="ui-btn ui-btn--primary ui-btn--medium ui-btn--rounded-md ui-btn--hover">

                                <i data-lucide="eye"></i>

                                <span class="ui-btn__text">
                                    View Details
                                </span>

                            </a>

                        </div>

                    </article>

                <?php endforeach; ?>

            </div>

        <?php endif; ?>

    </section>

    <p class="patient-demo-note">

        Appointment information is displayed using sample data
        for development purposes.

    </p>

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
        'name' => 'Patient',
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
