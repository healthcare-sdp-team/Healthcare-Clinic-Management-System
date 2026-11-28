<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth-guard.php';
require_once __DIR__ . '/../../app/components/layout/dashboard-layout.php';
require_once __DIR__ . '/../../app/components/ui/card.php';
require_once __DIR__ . '/../../app/components/ui/button.php';
require_once __DIR__ . '/../../app/services/patient-service.php';

// Allow only authenticated patients.
$account = requireAccount('patient');

$doctors = [];
$patientName = 'Patient';
$directoryError = false;

// Load doctors from Supabase.
try {

    $patientService = new PatientService($account);

    $doctors = $patientService->getDoctors();

} catch (Throwable $exception) {

    $directoryError = true;

    error_log(
        'Patient doctor directory could not be loaded.'
    );
}

// Load the patient's name separately.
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

// Get search and filter values.
$search = is_string($_GET['search'] ?? null)
    ? trim($_GET['search']) : '';

$specialisation = is_string($_GET['specialisation'] ?? null)
    ? $_GET['specialisation'] : '';

$clinic = is_string($_GET['clinic'] ?? null)
    ? $_GET['clinic'] : '';

// Prepare filter options.
$specialisations = [];
$clinics = [];

foreach ($doctors as $doctor) {

    foreach ($doctor['specialisations'] ?? [] as $item) {

        $specialisations[] = $item;
    }

    foreach ($doctor['assignments'] ?? [] as $assignment) {

        if (!empty($assignment['clinic'])) {

            $clinics[] = $assignment['clinic'];
        }
    }
}

$specialisations = array_unique($specialisations);
$clinics = array_unique($clinics);

sort($specialisations);
sort($clinics);

// Filter doctors.
$filteredDoctors = array_filter(
    $doctors,
    function ($doctor) use (
        $search,
        $specialisation,
        $clinic
    ) {

        $doctorName = $doctor['full_name'] ?? '';

        $doctorSpecialisations =
            $doctor['specialisations'] ?? [];

        $doctorClinics = array_column(
            $doctor['assignments'] ?? [],
            'clinic'
        );

        $matchesSearch = $search === ''
            || stripos($doctorName, $search) !== false;

        $matchesSpecialisation = $specialisation === ''
            || in_array(
                $specialisation,
                $doctorSpecialisations,
                true
            );

        $matchesClinic = $clinic === ''
            || in_array(
                $clinic,
                $doctorClinics,
                true
            );

        return $matchesSearch
            && $matchesSpecialisation
            && $matchesClinic;
    }
);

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

    <!-- Doctor search and filters -->

    <form method="get"
          action="/patient/doctors.php"
          class="doctor-filter">

        <div class="doctor-filter-field">

            <label for="search">
                Search Doctor
            </label>

            <input
                type="search"
                id="search"
                name="search"
                placeholder="Enter doctor name"
                value="<?= dashboardEscape($search) ?>"
            >

        </div>

        <div class="doctor-filter-field">

            <label for="specialisation">
                Specialisation
            </label>

            <select id="specialisation"
                    name="specialisation">

                <option value="">
                    All Specialisations
                </option>

                <?php foreach ($specialisations as $item): ?>

                    <option
                        value="<?= dashboardEscape($item) ?>"
                        <?= $specialisation === $item
                            ? 'selected' : '' ?>
                    >

                        <?= dashboardEscape($item) ?>

                    </option>

                <?php endforeach; ?>

            </select>

        </div>

        <div class="doctor-filter-field">

            <label for="clinic">
                Clinic
            </label>

            <select id="clinic" name="clinic">

                <option value="">
                    All Clinics
                </option>

                <?php foreach ($clinics as $item): ?>

                    <option
                        value="<?= dashboardEscape($item) ?>"
                        <?= $clinic === $item
                            ? 'selected' : '' ?>
                    >

                        <?= dashboardEscape($item) ?>

                    </option>

                <?php endforeach; ?>

            </select>

        </div>

        <div class="doctor-filter-actions">

            <?= renderButton([
                'text' => 'Search',
                'type' => 'submit',
                'variant' => 'primary',
            ]) ?>

            <a href="/patient/doctors.php">
                Reset
            </a>

        </div>

    </form>

    <!-- Doctor search results -->

    <div class="patient-section-header">

        <h2>Available Doctors</h2>

        <?php if (!$directoryError): ?>

            <p>
                <?= count($filteredDoctors) ?>
                doctor(s) found
            </p>

        <?php endif; ?>

    </div>

    <?php if ($directoryError): ?>

        <div class="doctor-empty">

            <i data-lucide="alert-circle"></i>

            <h3>Unable to load doctors</h3>

            <p>
                Please try again later.
            </p>

            <a href="/patient/doctors.php">
                Try Again
            </a>

        </div>

    <?php elseif (empty($filteredDoctors)): ?>

        <div class="doctor-empty">

            <i data-lucide="search"></i>

            <h3>No doctors found</h3>

            <p>
                Try another name or change your filters.
            </p>

        </div>

    <?php else: ?>

        <div class="doctor-grid">

            <?php foreach ($filteredDoctors as $doctor): ?>

                <?php

                $doctorCode = (string) (
                    $doctor['doctor_code'] ?? ''
                );

                $doctorSpecialisations = implode(
                    ', ',
                    $doctor['specialisations'] ?? []
                );

                $doctorClinics = array_unique(
                    array_column(
                        $doctor['assignments'] ?? [],
                        'clinic'
                    )
                );

                ob_start();

                ?>

                <div class="doctor-profile">

                    <div class="doctor-avatar">

                        <i data-lucide="stethoscope"></i>

                    </div>

                    <h3>

                        <?= dashboardEscape(
                            $doctor['full_name'] ?? 'Doctor'
                        ) ?>

                    </h3>

                    <p class="doctor-specialisation">

                        <?= dashboardEscape(
                            $doctorSpecialisations
                            ?: 'Not specified'
                        ) ?>

                    </p>

                    <?php if (!empty($doctor['designation'])): ?>

                        <p>

                            <?= dashboardEscape(
                                $doctor['designation']
                            ) ?>

                        </p>

                    <?php endif; ?>

                    <p class="doctor-clinic">

                        <i data-lucide="map-pin"></i>

                        <?= dashboardEscape(
                            implode(', ', $doctorClinics)
                            ?: 'Clinic not specified'
                        ) ?>

                    </p>

                    <div class="doctor-card-actions">

                        <!-- View doctor profile -->

                        <?php if ($doctorCode !== ''): ?>

                            <a
                                href="/patient/doctor-profile.php?code=<?= dashboardEscape(rawurlencode($doctorCode)) ?>"
                                class="ui-btn ui-btn--outline ui-btn--medium ui-btn--rounded-md ui-btn--hover ui-btn--full"
                            >

                                <span class="ui-btn__text">
                                    View Profile
                                </span>

                            </a>

                        <?php else: ?>

                            <button
                                type="button"
                                disabled
                                class="ui-btn ui-btn--outline ui-btn--medium ui-btn--rounded-md ui-btn--full"
                            >

                                <span class="ui-btn__text">
                                    Profile Unavailable
                                </span>

                            </button>

                        <?php endif; ?>

                        <!-- Appointment booking -->

                        <?php if ($doctorCode !== '' && strlen($doctorCode) <= 100): ?>
                            <a
                                href="/patient/book-appointment.php?code=<?= dashboardEscape(rawurlencode($doctorCode)) ?>"
                                class="ui-btn ui-btn--primary ui-btn--medium ui-btn--rounded-md ui-btn--hover ui-btn--full"
                            >
                                <span class="ui-btn__text">Book Appointment</span>
                            </a>
                        <?php else: ?>
                            <button type="button" disabled
                                    class="ui-btn ui-btn--primary ui-btn--medium ui-btn--rounded-md ui-btn--full">
                                <span class="ui-btn__text">Book Appointment</span>
                            </button>
                        <?php endif; ?>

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

            <?php endforeach; ?>

        </div>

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

    <title>Find Doctors | Healthcare Clinic</title>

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

    'pageTitle' => 'Find Doctors',

    'pageDescription' =>
        'Find the right doctor for your healthcare needs.',

    'breadcrumbs' => [
        ['label' => 'Patient Portal'],
        ['label' => 'Find Doctors'],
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
