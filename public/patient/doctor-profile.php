<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth-guard.php';
require_once __DIR__ . '/../../app/components/layout/dashboard-layout.php';
require_once __DIR__ . '/../../app/components/ui/card.php';
require_once __DIR__ . '/../../app/components/ui/button.php';

// Allow only authenticated patients.
$account = requireAccount('patient');

// Load temporary doctor information.
$doctors = require __DIR__ . '/../../app/data/patient-doctors.php';

// Validate the doctor ID.
$doctorId = filter_input(
    INPUT_GET,
    'id',
    FILTER_VALIDATE_INT,
    [
        'options' => [
            'min_range' => 1,
        ],
    ]
);

$selectedDoctor = null;

// Find the selected doctor.
if ($doctorId !== false && $doctorId !== null) {

    foreach ($doctors as $doctor) {

        if ($doctor['id'] === $doctorId) {

            $selectedDoctor = $doctor;

            break;
        }
    }
}

// Set page information.
$pageTitle = 'Doctor Profile';

$pageDescription =
    'View doctor information and consultation sessions.';

if ($selectedDoctor === null) {

    http_response_code(404);

    $pageTitle = 'Doctor Not Found';

    $pageDescription =
        'The requested doctor profile is unavailable.';
}

ob_start();
?>

<div class="patient-dashboard">

    <!-- Back navigation -->

    <div class="doctor-detail-navigation">

        <a href="/patient/doctors.php"
           class="doctor-back-link">

            <i data-lucide="arrow-left"></i>

            Back to Doctors

        </a>

    </div>

    <?php if ($selectedDoctor === null): ?>

        <!-- Invalid doctor ID -->

        <div class="doctor-empty">

            <i data-lucide="user-round-x"></i>

            <h3>Doctor not found</h3>

            <p>
                The requested doctor profile does not exist.
            </p>

            <a href="/patient/doctors.php"
               class="ui-btn ui-btn--primary ui-btn--medium ui-btn--rounded-md">

                <span class="ui-btn__text">
                    Find Doctors
                </span>

            </a>

        </div>

    <?php else: ?>

        <!-- Doctor profile header -->

        <?php ob_start(); ?>

        <div class="doctor-detail-header">

            <div class="doctor-detail-identity">

                <div class="doctor-avatar doctor-avatar-large">

                    <i data-lucide="stethoscope"></i>

                </div>

                <div class="doctor-detail-name">

                    <h2>
                        <?= dashboardEscape(
                            $selectedDoctor['name']
                        ) ?>
                    </h2>

                    <p class="doctor-specialisation">

                        <?= dashboardEscape(
                            $selectedDoctor['specialisation']
                        ) ?>

                    </p>

                    <p class="doctor-clinic">

                        <i data-lucide="map-pin"></i>

                        <?= dashboardEscape(
                            $selectedDoctor['clinic']
                        ) ?>

                    </p>

                </div>

            </div>

            <div class="doctor-detail-header-actions">

                <a
                    href="/patient/book-appointment.php?id=<?= (int) $selectedDoctor['id'] ?>"
                    class="ui-btn ui-btn--primary ui-btn--medium ui-btn--rounded-md ui-btn--hover"
                >

                    <span class="ui-btn__text">
                        Book Appointment
                    </span>

                </a>

            </div>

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

        <div class="doctor-detail-grid">

            <!-- Professional information -->

            <?php ob_start(); ?>

            <div class="patient-section-header">

                <h2>Professional Information</h2>

            </div>

            <div class="doctor-info-list">

                <div class="doctor-info-item">

                    <div class="patient-list-icon">

                        <i data-lucide="graduation-cap"></i>

                    </div>

                    <div>

                        <span>Qualification</span>

                        <strong>
                            <?= dashboardEscape(
                                $selectedDoctor['qualification']
                            ) ?>
                        </strong>

                    </div>

                </div>

                <div class="doctor-info-item">

                    <div class="patient-list-icon">

                        <i data-lucide="briefcase-medical"></i>

                    </div>

                    <div>

                        <span>Experience</span>

                        <strong>
                            <?= (int) $selectedDoctor['experience'] ?>
                            Years
                        </strong>

                    </div>

                </div>

                <div class="doctor-info-item">

                    <div class="patient-list-icon">

                        <i data-lucide="stethoscope"></i>

                    </div>

                    <div>

                        <span>Specialisation</span>

                        <strong>
                            <?= dashboardEscape(
                                $selectedDoctor['specialisation']
                            ) ?>
                        </strong>

                    </div>

                </div>

                <div class="doctor-info-item">

                    <div class="patient-list-icon">

                        <i data-lucide="building-2"></i>

                    </div>

                    <div>

                        <span>Clinic</span>

                        <strong>
                            <?= dashboardEscape(
                                $selectedDoctor['clinic']
                            ) ?>
                        </strong>

                    </div>

                </div>

                <div class="doctor-info-item">

                    <div class="patient-list-icon">

                        <i data-lucide="wallet"></i>

                    </div>

                    <div>

                        <span>Consultation Fee</span>

                        <strong>
                            Rs. <?= number_format(
                                $selectedDoctor['fee'],
                                2
                            ) ?>
                        </strong>

                    </div>

                </div>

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

            <!-- Consultation sessions -->

            <?php ob_start(); ?>

            <div class="patient-section-header">

                <h2>Consultation Sessions</h2>

            </div>

            <p class="doctor-session-description">
                View the doctor's regular consultation schedule.
            </p>

            <div class="doctor-session-list">

                <?php foreach ($selectedDoctor['sessions'] as $session): ?>

                    <div class="doctor-session-item">

                        <div class="patient-list-icon">

                            <i data-lucide="calendar-days"></i>

                        </div>

                        <div class="doctor-session-details">

                            <strong>

                                <?= dashboardEscape(
                                    $session['day']
                                ) ?>

                            </strong>

                            <span>

                                <?= dashboardEscape(
                                    $session['time']
                                ) ?>

                            </span>

                        </div>

                    </div>

                <?php endforeach; ?>

            </div>

            <p class="doctor-session-note">
                Session times are sample information.
                Actual availability will be added later.
            </p>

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

        <!-- About the doctor -->

        <?php ob_start(); ?>

        <div class="patient-section-header">

            <h2>About the Doctor</h2>

        </div>

        <p class="doctor-about-text">

            <?= dashboardEscape(
                $selectedDoctor['about']
            ) ?>

        </p>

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

        <!-- Appointment action -->

        <section class="patient-quick-actions">

            <div>

                <h2>Need a consultation?</h2>

                <p>
                    Book an appointment with this doctor.
                </p>

            </div>

            <div class="patient-action-buttons">

                <a
                    href="/patient/book-appointment.php?id=<?= (int) $selectedDoctor['id'] ?>"
                    class="ui-btn ui-btn--primary ui-btn--medium ui-btn--rounded-md ui-btn--hover"
                >

                    <span class="ui-btn__text">
                        Book Appointment
                    </span>

                </a>

            </div>

        </section>

        <p class="patient-demo-note">
            Doctor profile information is displayed using
            sample data for development purposes.
        </p>

    <?php endif; ?>

</div>

<?php $content = ob_get_clean(); ?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1">

    <title>
        <?= dashboardEscape($pageTitle) ?> | Healthcare Clinic
    </title>

    <link rel="stylesheet" href="/assets/css/theme.css">
    <link rel="stylesheet" href="/assets/css/components.css">
    <link rel="stylesheet" href="/assets/css/layout.css">
    <link rel="stylesheet" href="/assets/css/patient.css">

    <script defer
        src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js">
    </script>

    <script defer src="/assets/js/layout.js"></script>

</head>

<body>

<?= renderDashboardLayout([

    'role' => 'patient',

    'navigation' => [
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
    ],

    'activePage' => 'doctors',

    'pageTitle' => $pageTitle,

    'pageDescription' => $pageDescription,

    'breadcrumbs' => [
        ['label' => 'Patient Portal'],
        ['label' => 'Find Doctors'],
        ['label' => 'Doctor Profile'],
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