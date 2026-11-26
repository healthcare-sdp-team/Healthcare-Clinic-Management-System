<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth-guard.php';
require_once __DIR__ . '/../../app/components/layout/dashboard-layout.php';
require_once __DIR__ . '/../../app/components/ui/stat-card.php';
require_once __DIR__ . '/../../app/components/ui/card.php';
require_once __DIR__ . '/../../app/components/ui/button.php';

// Allow only authenticated patients.
$account = requireAccount('patient');

// Temporary patient name until profile integration.
$patientName = 'Patient';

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
        ],
    ],
];

// Temporary dashboard summary data.
$upcomingAppointments = 2;
$completedAppointments = 5;
$unreadNotifications = 3;

// Temporary upcoming appointments.
$upcoming = [
    [
        'reference' => 'APT-001',
        'doctor' => 'Sample Doctor A',
        'specialisation' => 'General Medicine',
        'clinic' => 'Central Clinic',
        'date' => '28 Nov 2026',
        'time' => '10:00 AM',
        'status' => 'Confirmed',
    ],
    [
        'reference' => 'APT-002',
        'doctor' => 'Sample Doctor B',
        'specialisation' => 'Cardiology',
        'clinic' => 'City Clinic',
        'date' => '30 Nov 2026',
        'time' => '11:30 AM',
        'status' => 'Pending',
    ],
];

// Temporary previous appointments.
$previous = [
    [
        'reference' => 'APT-003',
        'doctor' => 'Sample Doctor C',
        'specialisation' => 'Dermatology',
        'clinic' => 'Central Clinic',
        'date' => '20 Nov 2026',
        'time' => '09:00 AM',
        'status' => 'Completed',
    ],
    [
        'reference' => 'APT-004',
        'doctor' => 'Sample Doctor A',
        'specialisation' => 'General Medicine',
        'clinic' => 'Central Clinic',
        'date' => '18 Nov 2026',
        'time' => '02:00 PM',
        'status' => 'Completed',
    ],
];

// Temporary notifications.
$notifications = [
    [
        'title' => 'Appointment Confirmed',
        'description' => 'Your appointment has been confirmed.',
        'icon' => 'calendar-check',
    ],
    [
        'title' => 'Appointment Reminder',
        'description' => 'You have an upcoming appointment.',
        'icon' => 'bell',
    ],
    [
        'title' => 'Welcome to Healthcare Clinic',
        'description' => 'Welcome to your patient portal.',
        'icon' => 'heart-pulse',
    ],
];

// Temporary healthcare services.
$services = [
    [
        'title' => 'General Consultation',
        'description' => 'General healthcare and medical advice.',
        'icon' => 'stethoscope',
    ],
    [
        'title' => 'Cardiology',
        'description' => 'Heart health and specialist consultation.',
        'icon' => 'heart-pulse',
    ],
    [
        'title' => 'Dermatology',
        'description' => 'Skin health and treatment services.',
        'icon' => 'shield-plus',
    ],
];

ob_start();
?>

<div class="patient-dashboard">

    <!-- Dashboard summary cards -->
    <div class="dashboard-grid">

        <?= renderStatCard([
            'label' => 'Upcoming Appointments',
            'value' => $upcomingAppointments,
            'icon' => 'calendar',
        ]) ?>

        <?= renderStatCard([
            'label' => 'Completed Appointments',
            'value' => $completedAppointments,
            'icon' => 'calendar-check',
        ]) ?>

        <?= renderStatCard([
            'label' => 'Unread Notifications',
            'value' => $unreadNotifications,
            'icon' => 'bell',
        ]) ?>

    </div>

    <!-- Quick actions -->
    <section class="patient-quick-actions">

        <div>

            <h2>Need a medical consultation?</h2>

            <p>
                Find a doctor and book your next appointment.
            </p>

        </div>

        <div class="patient-action-buttons">

            <a
                href="/patient/doctors.php"
                class="ui-btn ui-btn--outline ui-btn--medium ui-btn--rounded-md ui-btn--hover"
            >
                <span class="ui-btn__text">
                    Find Doctors
                </span>
            </a>

            <a
                href="/patient/doctors.php"
                class="ui-btn ui-btn--primary ui-btn--medium ui-btn--rounded-md ui-btn--hover"
            >

                <span class="ui-btn__text">
                    Book Appointment
                </span>

            </a>

        </div>

    </section>

    <!-- Upcoming appointments -->
    <?php ob_start(); ?>

    <div class="patient-section-header">

        <h2>Upcoming Appointments</h2>

    </div>

    <div class="patient-table-wrapper">

        <table class="patient-table">

            <thead>

                <tr>
                    <th>Reference</th>
                    <th>Doctor</th>
                    <th>Specialisation</th>
                    <th>Clinic</th>
                    <th>Date</th>
                    <th>Time</th>
                    <th>Status</th>
                </tr>

            </thead>

            <tbody>

                <?php foreach ($upcoming as $appointment): ?>

                    <tr>

                        <td>
                            <?= dashboardEscape($appointment['reference']) ?>
                        </td>

                        <td>
                            <?= dashboardEscape($appointment['doctor']) ?>
                        </td>

                        <td>
                            <?= dashboardEscape($appointment['specialisation']) ?>
                        </td>

                        <td>
                            <?= dashboardEscape($appointment['clinic']) ?>
                        </td>

                        <td>
                            <?= dashboardEscape($appointment['date']) ?>
                        </td>

                        <td>
                            <?= dashboardEscape($appointment['time']) ?>
                        </td>

                        <td>

                            <span class="patient-status patient-status-<?= dashboardEscape(strtolower($appointment['status'])) ?>">

                                <?= dashboardEscape($appointment['status']) ?>

                            </span>

                        </td>

                    </tr>

                <?php endforeach; ?>

            </tbody>

        </table>

    </div>

    <?php
    echo renderCard([
        'content' => ob_get_clean(),
        'padding' => 'medium',
        'rounded' => 'xl',
        'shadow' => 'md',
        'glow' => false,
        'hover' => false,
    ]);
    ?>

    <!-- Previous appointments -->
    <?php ob_start(); ?>

    <div class="patient-section-header">

        <h2>Previous Appointments</h2>

    </div>

    <div class="patient-table-wrapper">

        <table class="patient-table">

            <thead>

                <tr>
                    <th>Reference</th>
                    <th>Doctor</th>
                    <th>Specialisation</th>
                    <th>Clinic</th>
                    <th>Date</th>
                    <th>Time</th>
                    <th>Status</th>
                </tr>

            </thead>

            <tbody>

                <?php foreach ($previous as $appointment): ?>

                    <tr>

                        <td>
                            <?= dashboardEscape($appointment['reference']) ?>
                        </td>

                        <td>
                            <?= dashboardEscape($appointment['doctor']) ?>
                        </td>

                        <td>
                            <?= dashboardEscape($appointment['specialisation']) ?>
                        </td>

                        <td>
                            <?= dashboardEscape($appointment['clinic']) ?>
                        </td>

                        <td>
                            <?= dashboardEscape($appointment['date']) ?>
                        </td>

                        <td>
                            <?= dashboardEscape($appointment['time']) ?>
                        </td>

                        <td>

                            <span class="patient-status patient-status-completed">

                                <?= dashboardEscape($appointment['status']) ?>

                            </span>

                        </td>

                    </tr>

                <?php endforeach; ?>

            </tbody>

        </table>

    </div>

    <?php
    echo renderCard([
        'content' => ob_get_clean(),
        'padding' => 'medium',
        'rounded' => 'xl',
        'shadow' => 'md',
        'glow' => false,
        'hover' => false,
    ]);
    ?>

    <div class="patient-bottom-grid">

        <!-- Recent notifications -->
        <?php ob_start(); ?>

        <div class="patient-section-header">

            <h2>Recent Notifications</h2>

        </div>

        <?php foreach ($notifications as $notification): ?>

            <div class="patient-list-item">

                <div class="patient-list-icon">

                    <i data-lucide="<?= dashboardEscape($notification['icon']) ?>"></i>

                </div>

                <div>

                    <h3>
                        <?= dashboardEscape($notification['title']) ?>
                    </h3>

                    <p>
                        <?= dashboardEscape($notification['description']) ?>
                    </p>

                </div>

            </div>

        <?php endforeach; ?>

        <?php
        echo renderCard([
            'content' => ob_get_clean(),
            'padding' => 'medium',
            'rounded' => 'xl',
            'shadow' => 'md',
            'glow' => false,
            'hover' => false,
        ]);
        ?>

        <!-- Healthcare services -->
        <?php ob_start(); ?>

        <div class="patient-section-header">

            <h2>Healthcare Services</h2>

        </div>

        <?php foreach ($services as $service): ?>

            <div class="patient-list-item">

                <div class="patient-list-icon">

                    <i data-lucide="<?= dashboardEscape($service['icon']) ?>"></i>

                </div>

                <div>

                    <h3>
                        <?= dashboardEscape($service['title']) ?>
                    </h3>

                    <p>
                        <?= dashboardEscape($service['description']) ?>
                    </p>

                </div>

            </div>

        <?php endforeach; ?>

        <?php
        echo renderCard([
            'content' => ob_get_clean(),
            'padding' => 'medium',
            'rounded' => 'xl',
            'shadow' => 'md',
            'glow' => false,
            'hover' => false,
        ]);
        ?>

    </div>

    <p class="patient-demo-note">

        Dashboard information is currently displayed using
        sample data for development purposes.

    </p>

    <!-- Secure logout -->
    <div class="patient-logout">

        <form action="/auth/logout.php" method="post">

            <input
                type="hidden"
                name="csrf"
                value="<?= dashboardEscape(AuthService::csrf()) ?>"
            >

            <?= renderButton([
                'text' => 'Log out',
                'type' => 'submit',
                'variant' => 'outline',
            ]) ?>

        </form>

    </div>

</div>

<?php
$content = ob_get_clean();
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1"
    >

    <title>Patient Dashboard | Healthcare Clinic</title>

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

    'activePage' => 'dashboard',

    'pageTitle' => 'Patient Dashboard',

    'pageDescription' =>
        'Welcome back, ' . $patientName .
        '! Manage your healthcare appointments.',

    'breadcrumbs' => [
        ['label' => 'Patient Portal'],
        ['label' => 'Dashboard'],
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