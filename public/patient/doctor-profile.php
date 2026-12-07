<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth-guard.php';
require_once __DIR__ . '/../../app/views/patient/shell.php';
require_once __DIR__ . '/../../app/components/ui/card.php';
require_once __DIR__ . '/../../app/components/ui/button.php';
require_once __DIR__ . '/../../app/services/patient-service.php';

// Allow only authenticated patients.
$account = requireAccount('patient');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && session_status() === PHP_SESSION_ACTIVE && empty($_SESSION['patient_ui_flash'])) {
    AuthService::csrf();
    session_write_close();
}

// Default page values.
$patientName = 'Patient';
$selectedDoctor = null;
$consultationTypeNames = [];
$profileError = false;

// Get the doctor code from the URL.
$doctorCode = is_string($_GET['code'] ?? null)
    ? trim($_GET['code'])
    : '';

// Load the selected doctor from Supabase.
if ($doctorCode !== '' && strlen($doctorCode) <= 100) {

    try {

        $patientService = new PatientService($account);
        $patientService->prefetch(['doctors', 'profile', 'unread_count']);

        $selectedDoctor = $patientService->getDoctorByCode(
            $doctorCode
        );
        if ($selectedDoctor !== null) {
            foreach ($patientService->getConsultationTypes()[$selectedDoctor['doctor_code']] ?? [] as $offeringTypes) {
                $consultationTypeNames += $offeringTypes;
            }
            asort($consultationTypeNames, SORT_NATURAL | SORT_FLAG_CASE);
        }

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
$servicesByClinic = [];
$biography = '';
$qualifications = [];
$languages = [];
$bookingUrl = '';
$doctorAddresses = [];

if ($selectedDoctor !== null) {

    $bookingUrl = '/patient/book-appointment.php?code='
        . rawurlencode($selectedDoctor['doctor_code']);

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

    foreach ($assignments as $assignment) {
        if (!empty($assignment['clinic']) && !empty($assignment['service'])) {
            $servicesByClinic[$assignment['clinic']][$assignment['service']] = true;
        }
    }
    $biography = trim($selectedDoctor['biography'] ?? '');
    $qualifications = $selectedDoctor['qualifications'] ?? [];
    $languages = $selectedDoctor['languages'] ?? [];
    $clinicNames = array_unique(
        array_filter(
            array_column($assignments, 'clinic')
        )
    );

    $clinicAddresses = $patientService->getClinicAddresses();
    if ($clinicAddresses !== []) {
        try {
            foreach ($patientService->getServicesDirectory()['offerings'] ?? [] as $offering) {
                $clinicId = strtolower((string) ($offering['clinic_id'] ?? ''));
                if (($offering['doctor_code'] ?? null) === $doctorCode && isset($clinicAddresses[$clinicId])) {
                    $doctorAddresses[$clinicId] = ($offering['clinic_name'] ?? '') . ' · ' . $clinicAddresses[$clinicId];
                }
            }
        } catch (SupabaseException) {
            // The published clinic names remain available from the doctor profile.
        }
    }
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

                <a
                    href="<?= dashboardEscape($bookingUrl) ?>"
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

            <?php if ($biography !== ''): ?>
                <p><?= nl2br(dashboardEscape($biography)) ?></p>
            <?php endif; ?>
            <div class="doctor-info-list">
                <?php foreach ($qualifications as $qualification): ?>
                    <?php if (!empty($qualification['title'])): ?>
                        <div class="doctor-info-item">
                            <div class="patient-list-icon"><i data-lucide="graduation-cap"></i></div>
                            <div>
                                <span><?= dashboardEscape($qualification['institution'] ?? 'Qualification') ?></span>
                                <strong><?= dashboardEscape($qualification['title']) ?></strong>
                            </div>
                        </div>
                    <?php endif; ?>
                <?php endforeach; ?>
                <?php if ($languages !== []): ?>
                    <div class="doctor-info-item">
                        <div class="patient-list-icon"><i data-lucide="languages"></i></div>
                        <div>
                            <span>Languages</span>
                            <strong><?= dashboardEscape(implode(', ', $languages)) ?></strong>
                        </div>
                    </div>
                <?php endif; ?>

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

                <?php if ($consultationTypeNames !== []): ?>
                    <div class="doctor-info-item">
                        <div class="patient-list-icon"><i data-lucide="clipboard-list"></i></div>
                        <div>
                            <span>Consultation Types</span>
                            <strong><?= dashboardEscape(implode(', ', $consultationTypeNames)) ?></strong>
                        </div>
                    </div>
                <?php endif; ?>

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

                <?php foreach ($doctorAddresses as $clinicAddress): ?>
                    <p><?= dashboardEscape($clinicAddress) ?></p>
                <?php endforeach; ?>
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

                                <?= dashboardEscape(implode(', ', array_keys($servicesByClinic[$clinicName] ?? [])) ?: 'Assigned Clinic') ?>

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

            Select Book Appointment and choose a clinic service
            to check available dates and time slots for this doctor.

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

                    Choose a clinic service to start booking with this doctor.

                </p>

            </div>

            <div class="patient-action-buttons">

                <a
                    href="<?= dashboardEscape($bookingUrl) ?>"
                    class="ui-btn ui-btn--primary ui-btn--medium ui-btn--rounded-md ui-btn--hover"
                >

                    <span class="ui-btn__text">
                        Book Appointment
                    </span>

                </a>

            </div>

        </section>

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

<?= renderPatientLayout($account, [

    'activePage' => 'doctors',

    'pageTitle' => $pageTitle,

    'pageDescription' => $pageDescription,

    'breadcrumbs' => [
        ['label' => 'Patient Portal', 'url' => '/patient/index.php'],
        ['label' => 'Find Doctors', 'url' => '/patient/doctors.php'],
        ['label' => 'Doctor Profile'],
    ],

    'content' => $content,

], isset($patientService) ? $patientName : null, $patientService ?? null) ?>

<script>

    document.addEventListener('DOMContentLoaded', () => {

        window.lucide?.createIcons();

    });

</script>

</body>

</html>
