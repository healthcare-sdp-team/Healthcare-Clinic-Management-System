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

// Get search and filter values.
$search = is_string($_GET['search'] ?? null)
    ? trim($_GET['search']) : '';

$specialisation = is_string($_GET['specialisation'] ?? null)
    ? $_GET['specialisation'] : '';

$clinic = is_string($_GET['clinic'] ?? null)
    ? $_GET['clinic'] : '';

$specialisations = array_unique(
    array_column($doctors, 'specialisation')
);

$clinics = array_unique(
    array_column($doctors, 'clinic')
);

// Filter doctors.
$filteredDoctors = array_filter(
    $doctors,
    function ($doctor) use ($search, $specialisation, $clinic) {

        $matchesSearch = $search === ''
            || stripos($doctor['name'], $search) !== false;

        $matchesSpecialisation = $specialisation === ''
            || $doctor['specialisation'] === $specialisation;

        $matchesClinic = $clinic === ''
            || $doctor['clinic'] === $clinic;

        return $matchesSearch
            && $matchesSpecialisation
            && $matchesClinic;
    }
);

ob_start();
?>

<div class="patient-dashboard">

    <!-- Doctor search and filters -->

    <form method="get"
          action="/patient/doctors.php"
          class="doctor-filter">

        <div class="doctor-filter-field">

            <label for="search">Search Doctor</label>

            <input
                type="search"
                id="search"
                name="search"
                placeholder="Enter doctor name"
                value="<?= dashboardEscape($search) ?>"
            >

        </div>

        <div class="doctor-filter-field">

            <label for="specialisation">Specialisation</label>

            <select id="specialisation" name="specialisation">

                <option value="">All Specialisations</option>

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

            <label for="clinic">Clinic</label>

            <select id="clinic" name="clinic">

                <option value="">All Clinics</option>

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

            <a href="/patient/doctors.php">Reset</a>

        </div>

    </form>

    <!-- Doctor search results -->

    <div class="patient-section-header">

        <h2>Available Doctors</h2>

        <p>
            <?= count($filteredDoctors) ?> doctor(s) found
        </p>

    </div>

    <?php if (empty($filteredDoctors)): ?>

        <div class="doctor-empty">

            <i data-lucide="search"></i>

            <h3>No doctors found</h3>

            <p>Try another name or change your filters.</p>

        </div>

    <?php else: ?>

        <div class="doctor-grid">

            <?php foreach ($filteredDoctors as $doctor): ?>

                <?php ob_start(); ?>

                <div class="doctor-profile">

                    <div class="doctor-avatar">

                        <i data-lucide="stethoscope"></i>

                    </div>

                    <h3>
                        <?= dashboardEscape($doctor['name']) ?>
                    </h3>

                    <p class="doctor-specialisation">

                        <?= dashboardEscape(
                            $doctor['specialisation']
                        ) ?>

                    </p>

                    <p class="doctor-clinic">

                        <i data-lucide="map-pin"></i>

                        <?= dashboardEscape($doctor['clinic']) ?>

                    </p>

                    <div class="doctor-card-actions">

                        <!-- View doctor profile -->

                        <a
                            href="/patient/doctor-profile.php?id=<?= (int) $doctor['id'] ?>"
                            class="ui-btn ui-btn--outline ui-btn--medium ui-btn--rounded-md ui-btn--hover ui-btn--full"
                        >

                            <span class="ui-btn__text">
                                View Profile
                            </span>

                        </a>

                        <!-- Appointment booking will be added later -->

                        <a
                            href="/patient/book-appointment.php?id=<?= (int) $doctor['id'] ?>"
                            class="ui-btn ui-btn--primary ui-btn--medium ui-btn--rounded-md ui-btn--hover ui-btn--full"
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

            <?php endforeach; ?>

        </div>

    <?php endif; ?>

    <p class="patient-demo-note">
        Doctor information is displayed using sample data
        for development purposes.
    </p>

</div>

<?php $content = ob_get_clean(); ?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1">

    <title>Find Doctors | Healthcare Clinic</title>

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

    'pageTitle' => 'Find Doctors',

    'pageDescription' =>
        'Find the right doctor for your healthcare needs.',

    'breadcrumbs' => [
        ['label' => 'Patient Portal'],
        ['label' => 'Find Doctors'],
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