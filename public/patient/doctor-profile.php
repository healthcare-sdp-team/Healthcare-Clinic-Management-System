<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth-guard.php';
require_once __DIR__ . '/../../app/components/layout/dashboard-layout.php';
require_once __DIR__ . '/../../app/components/ui/card.php';
require_once __DIR__ . '/../../app/components/ui/button.php';
require_once __DIR__ . '/../../app/services/patient-service.php';

// Allow only authenticated patients.
$account = requireAccount('patient');

// Default page values.
$patientName = 'Patient';
$selectedDoctor = null;
$profileError = false;

// Get the doctor code from the URL.
$doctorCode = is_string($_GET['code'] ?? null)
    ? trim($_GET['code'])
    : '';

// Load the selected doctor from Supabase.
if ($doctorCode !== '' && strlen($doctorCode) <= 100) {

    try {

        $patientService = new PatientService($account);

        $selectedDoctor = $patientService->getDoctorByCode(
            $doctorCode
        );

    } catch (Throwable $exception) {

        $profileError = true;

        error_log(
            'Doctor profile could not be loaded.'
        );
    }
}

// Load the authenticated patient's name.
if (isset($patientService)) {

    try {

        $profile = $patientService->getProfile();

        if (!empty($profile['full_name'])) {

            $patientName = $profile['full_name'];
        }

    } catch (Throwable $exception) {

        error_log(
            'Patient profile could not be loaded.'
        );
    }
}

// Set page information.
$pageTitle = 'Doctor Profile';

$pageDescription =
    'View doctor information and assigned clinics.';

if ($profileError) {

    http_response_code(503);

    $pageTitle = 'Doctor Profile Unavailable';

    $pageDescription =
        'Doctor information could not be loaded.';

} elseif ($selectedDoctor === null) {

    http_response_code(404);

    $pageTitle = 'Doctor Not Found';

    $pageDescription =
        'The requested doctor profile is unavailable.';
}

// Prepare doctor information.
$doctorName = '';
$designation = '';
$specialisations = '';
$clinicNames = [];
$assignments = [];

if ($selectedDoctor !== null) {

    $doctorName = $selectedDoctor['full_name']
        ?? 'Doctor';

    $designation = $selectedDoctor['designation']
        ?: 'Not specified';

    $specialisations = implode(
        ', ',
        $selectedDoctor['specialisations'] ?? []
    );

    $assignments = $selectedDoctor['assignments']
        ?? [];

    $clinicNames = array_unique(
        array_filter(
            array_column($assignments, 'clinic')
        )
    );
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

    <?php if ($profileError): ?>

        <!-- Database error -->

        <div class="doctor-empty">

            <i data-lucide="alert-circle"></i>

            <h3>Unable to load doctor profile</h3>

            <p>
                Please try again later.
            </p>

            <a
                href="/patient/doctor-profile.php?code=<?= dashboardEscape(rawurlencode($doctorCode)) ?>"
                class="ui-btn ui-btn--primary ui-btn--medium ui-btn--rounded-md"
            >

                <span class="ui-btn__text">
                    Try Again
                </span>

            </a>

        </div>

    <?php elseif ($selectedDoctor === null): ?>

        <!-- Invalid doctor code -->

        <div class="doctor-empty">

            <i data-lucide="user-round-x"></i>

            <h3>Doctor not found</h3>

            <p>

                The requested doctor profile is
                unavailable in the doctor directory.

            </p>

            <a
                href="/patient/doctors.php"
                class="ui-btn ui-btn--primary ui-btn--medium ui-btn--rounded-md"
            >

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

                        <?= dashboardEscape($doctorName) ?>

                    </h2>

                    <p class="doctor-specialisation">

                        <?= dashboardEscape(
                            $specialisations
                            ?: 'Not specified'
                        ) ?>

                    </p>

                    <p>

                        <?= dashboardEscape($designation) ?>

                    </p>

                    <p class="doctor-clinic">

                        <i data-lucide="map-pin"></i>

                        <?= dashboardEscape(
                            implode(', ', $clinicNames)
                            ?: 'Clinic not specified'
                        ) ?>

                    </p>

                </div>

            </div>

            <div class="doctor-detail-header-actions">

                <button
                    type="button"
                    disabled
                    class="ui-btn ui-btn--primary ui-btn--medium ui-btn--rounded-md"
                >

                    <span class="ui-btn__text">
                        Book Appointment
                    </span>

                </button>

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

                        <i data-lucide="id-card"></i>

                    </div>

                    <div>

                        <span>Doctor Code</span>

                        <strong>

                            <?= dashboardEscape(
                                $doctorCode
                            ) ?>

                        </strong>

                    </div>

                </div>

                <div class="doctor-info-item">

                    <div class="patient-list-icon">

                        <i data-lucide="briefcase-medical"></i>

                    </div>

                    <div>

                        <span>Designation</span>

                        <strong>

                            <?= dashboardEscape(
                                $designation
                            ) ?>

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
                                $specialisations
                                ?: 'Not specified'
                            ) ?>

                        </strong>

                    </div>

                </div>

                <div class="doctor-info-item">

                    <div class="patient-list-icon">

                        <i data-lucide="building-2"></i>

                    </div>

                    <div>

                        <span>Assigned Clinics</span>

                        <strong>

                            <?= count($clinicNames) ?>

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

            <!-- Assigned clinics -->

            <?php ob_start(); ?>

            <div class="patient-section-header">

                <h2>Assigned Clinics</h2>

            </div>

            <p class="doctor-session-description">

                Clinics associated with this doctor.

            </p>

            <div class="doctor-session-list">

                <?php if (empty($clinicNames)): ?>

                    <p>

                        No clinic information is available.

                    </p>

                <?php endif; ?>

                <?php foreach ($clinicNames as $clinicName): ?>

                    <div class="doctor-session-item">

                        <div class="patient-list-icon">

                            <i data-lucide="building-2"></i>

                        </div>

                        <div class="doctor-session-details">

                            <strong>

                                <?= dashboardEscape(
                                    $clinicName
                                ) ?>

                            </strong>

                            <span>

                                Assigned Clinic

                            </span>

                        </div>

                    </div>

                <?php endforeach; ?>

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

        </div>

        <!-- Consultation availability -->

        <?php ob_start(); ?>

        <div class="patient-section-header">

            <h2>Consultation Availability</h2>

        </div>

        <p class="doctor-session-description">

            Consultation sessions and available booking
            times will be displayed once appointment
            booking integration is completed.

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

                    Appointment booking with this doctor
                    will be available soon.

                </p>

            </div>

            <div class="patient-action-buttons">

                <button
                    type="button"
                    disabled
                    class="ui-btn ui-btn--primary ui-btn--medium ui-btn--rounded-md"
                >

                    <span class="ui-btn__text">
                        Book Appointment
                    </span>

                </button>

            </div>

        </section>

        <p class="patient-demo-note">

            Doctor information is loaded from the
            clinic's doctor directory. Consultation
            availability and appointment booking
            integration are currently in progress.

        </p>

    <?php endif; ?>

</div>

<?php $content = ob_get_clean(); ?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1"
    >

    <title>

        <?= dashboardEscape($pageTitle) ?> | Healthcare Clinic

    </title>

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

    'activePage' => 'doctors',

    'pageTitle' => $pageTitle,

    'pageDescription' => $pageDescription,

    'breadcrumbs' => [
        ['label' => 'Patient Portal'],
        ['label' => 'Find Doctors'],
        ['label' => 'Doctor Profile'],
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