<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth-guard.php';
require_once __DIR__ . '/../../app/services/patient-service.php';
require_once __DIR__ . '/../../app/components/layout/dashboard-layout.php';
require_once __DIR__ . '/../../app/components/ui/stat-card.php';
require_once __DIR__ . '/../../app/components/ui/card.php';
require_once __DIR__ . '/../../app/components/ui/button.php';

// Allow only authenticated patients.
$account = requireAccount('patient');

// Default patient information.
$patientName = 'Patient';
$patientProfile = null;
$profileError = '';

// Load the authenticated patient's profile from Supabase.
try {
    $patientService = new PatientService($account);

    $patientProfile = $patientService->getProfile();

    if ($patientProfile !== null) {
        $fullName = trim(
            (string) ($patientProfile['full_name'] ?? '')
        );

        if ($fullName !== '') {
            $patientName = $fullName;
        }
    } else {
        $profileError =
            'No patient profile is linked to your account. '
            . 'Please contact the clinic administration.';
    }
} catch (RuntimeException $error) {
    error_log(
        '[patient_dashboard] Unable to load patient profile.'
    );

    $profileError =
        'Unable to load your patient profile. '
        . 'Please try again later.';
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
                'icon' => 'calendar',
                'url' => '/patient/appointments.php',
            ],
        ],
    ],
];

// Load shared sample appointment information.
$appointments = require __DIR__
    . '/../../app/data/patient-appointments.php';

// Filter upcoming appointments.
$upcoming = array_values(array_filter(
    $appointments,
    static function (array $appointment): bool {
        return in_array(
            $appointment['status'],
            ['Confirmed', 'Pending'],
            true
        );
    }
));

// Filter completed appointments.
$previous = array_values(array_filter(
    $appointments,
    static function (array $appointment): bool {
        return $appointment['status'] === 'Completed';
    }
));

// Calculate dashboard summary values.
$upcomingAppointments = count($upcoming);
$completedAppointments = count($previous);

// Temporary notification count.
$unreadNotifications = 3;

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

    <!-- Patient profile error message -->
    <?php if ($profileError !== ''): ?>

        <?php ob_start(); ?>

        <div role="alert">

            <h3>Patient Profile Notice</h3>

            <p>
                <?= dashboardEscape($profileError) ?>
            </p>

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

    <?php endif; ?>

    <p class="patient-demo-note">
        Development preview: Appointment counts,
        appointment records, notifications and healthcare
        services below are sample data, not your actual
        medical information.
    </p>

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

                <?php if (empty($upcoming)): ?>

                    <tr>
                        <td colspan="7">
                            No upcoming appointments found.
                        </td>
                    </tr>

                <?php endif; ?>

                <?php foreach ($upcoming as $appointment): ?>

                    <tr>

                        <td>
                            <?= dashboardEscape(
                                $appointment['reference']
                            ) ?>
                        </td>

                        <td>
                            <?= dashboardEscape(
                                $appointment['doctor']
                            ) ?>
                        </td>

                        <td>
                            <?= dashboardEscape(
                                $appointment['specialisation']
                            ) ?>
                        </td>

                        <td>
                            <?= dashboardEscape(
                                $appointment['clinic']
                            ) ?>
                        </td>

                        <td>
                            <?= dashboardEscape(
                                $appointment['date']
                            ) ?>
                        </td>

                        <td>
                            <?= dashboardEscape(
                                $appointment['time']
                            ) ?>
                        </td>

                        <td>

                            <span class="patient-status patient-status-<?= dashboardEscape(strtolower($appointment['status'])) ?>">

                                <?= dashboardEscape(
                                    $appointment['status']
                                ) ?>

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

                <?php if (empty($previous)): ?>

                    <tr>
                        <td colspan="7">
                            No previous appointments found.
                        </td>
                    </tr>

                <?php endif; ?>

                <?php foreach ($previous as $appointment): ?>

                    <tr>

                        <td>
                            <?= dashboardEscape(
                                $appointment['reference']
                            ) ?>
                        </td>

                        <td>
                            <?= dashboardEscape(
                                $appointment['doctor']
                            ) ?>
                        </td>

                        <td>
                            <?= dashboardEscape(
                                $appointment['specialisation']
                            ) ?>
                        </td>

                        <td>
                            <?= dashboardEscape(
                                $appointment['clinic']
                            ) ?>
                        </td>

                        <td>
                            <?= dashboardEscape(
                                $appointment['date']
                            ) ?>
                        </td>

                        <td>
                            <?= dashboardEscape(
                                $appointment['time']
                            ) ?>
                        </td>

                        <td>

                            <span class="patient-status patient-status-completed">

                                <?= dashboardEscape(
                                    $appointment['status']
                                ) ?>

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
                        <?= dashboardEscape(
                            $notification['title']
                        ) ?>
                    </h3>

                    <p>
                        <?= dashboardEscape(
                            $notification['description']
                        ) ?>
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
                        <?= dashboardEscape(
                            $service['title']
                        ) ?>
                    </h3>

                    <p>
                        <?= dashboardEscape(
                            $service['description']
                        ) ?>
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