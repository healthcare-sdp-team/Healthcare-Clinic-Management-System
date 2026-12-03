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

$doctors = [];
$patientName = 'Patient';
$directoryError = false;

// Load doctors from Supabase.
try {

    $patientService = new PatientService($account);
    $patientService->prefetch(['doctors', 'profile', 'unread_count']);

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

            <p id="doctor-result-count-text">
                <span id="doctor-result-count"><?= count($filteredDoctors) ?></span>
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

    <?php elseif (empty($doctors)): ?>

        <div class="doctor-empty">

            <i data-lucide="search"></i>

            <h3>No doctors found</h3>

            <p>
                Try another name or change your filters.
            </p>

        </div>

    <?php else: ?>

        <div class="doctor-empty" id="doctors-empty-state"<?= empty($filteredDoctors) ? '' : ' hidden' ?>>

            <i data-lucide="search"></i>

            <h3>No doctors found</h3>

            <p>
                Try another name or change your filters.
            </p>

        </div>

        <div class="doctor-grid" id="doctor-grid"<?= empty($filteredDoctors) ? ' hidden' : '' ?>>

            <?php foreach ($doctors as $doctor): ?>

                <?php

                $doctorNameValue = (string) ($doctor['full_name'] ?? '');
                $doctorSpecList = $doctor['specialisations'] ?? [];
                $doctorClinicList = array_values(array_unique(array_column(
                    $doctor['assignments'] ?? [],
                    'clinic'
                )));
                $isInitialMatch = ($search === '' || stripos($doctorNameValue, $search) !== false)
                    && ($specialisation === '' || in_array($specialisation, $doctorSpecList, true))
                    && ($clinic === '' || in_array($clinic, $doctorClinicList, true));

                $doctorCode = (string) (
                    $doctor['doctor_code'] ?? ''
                );

                $doctorSpecialisations = implode(
                    ', ',
                    $doctorSpecList
                );

                $doctorClinics = $doctorClinicList;

                ob_start();

                ?>

                <div class="doctor-profile"
                     data-doctor-name="<?= dashboardEscape(strtolower($doctorNameValue)) ?>"
                     data-doctor-specialisations="<?= dashboardEscape((string) json_encode(array_values($doctorSpecList))) ?>"
                     data-doctor-clinics="<?= dashboardEscape((string) json_encode($doctorClinicList)) ?>"
                     data-initial-match="<?= $isInitialMatch ? '1' : '0' ?>">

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

<script>
    (function () {
        const form = document.querySelector('form.doctor-filter');
        const searchInput = document.getElementById('search');
        const specSelect = document.getElementById('specialisation');
        const clinicSelect = document.getElementById('clinic');
        const grid = document.getElementById('doctor-grid');
        const emptyState = document.getElementById('doctors-empty-state');
        const countEl = document.getElementById('doctor-result-count');
        const resetLink = form ? form.querySelector('a[href="/patient/doctors.php"]') : null;
        if (!form || !searchInput || !specSelect || !clinicSelect || !grid) {
            return;
        }
        const items = Array.from(grid.querySelectorAll('.doctor-profile')).map((profile) => {
            let specs = [];
            let clinics = [];
            try { specs = JSON.parse(profile.dataset.doctorSpecialisations || '[]'); } catch (_) {}
            try { clinics = JSON.parse(profile.dataset.doctorClinics || '[]'); } catch (_) {}
            const card = profile.closest('.ui-card') || profile.parentElement;
            if (profile.dataset.initialMatch === '0' && card) {
                card.style.display = 'none';
            }
            return {
                card,
                name: profile.dataset.doctorName || '',
                specs: Array.isArray(specs) ? specs : [],
                clinics: Array.isArray(clinics) ? clinics : [],
            };
        });

        function applyFilters(syncUrl) {
            const q = searchInput.value.trim().toLowerCase();
            const spec = specSelect.value;
            const clinic = clinicSelect.value;
            let visible = 0;
            for (let i = 0; i < items.length; i += 1) {
                const item = items[i];
                const match = (!q || item.name.includes(q))
                    && (!spec || item.specs.includes(spec))
                    && (!clinic || item.clinics.includes(clinic));
                if (item.card) {
                    item.card.style.display = match ? '' : 'none';
                }
                if (match) {
                    visible += 1;
                }
            }
            if (countEl) {
                countEl.textContent = String(visible);
            }
            grid.hidden = visible === 0;
            if (emptyState) {
                emptyState.hidden = visible > 0;
            }
            if (syncUrl && window.history && typeof window.history.replaceState === 'function') {
                const params = new URLSearchParams();
                if (searchInput.value.trim()) params.set('search', searchInput.value.trim());
                if (spec) params.set('specialisation', spec);
                if (clinic) params.set('clinic', clinic);
                const nextUrl = '/patient/doctors.php' + (params.toString() ? '?' + params.toString() : '');
                window.history.replaceState({}, '', nextUrl);
            }
        }

        searchInput.addEventListener('input', () => applyFilters(true));
        specSelect.addEventListener('change', () => applyFilters(true));
        clinicSelect.addEventListener('change', () => applyFilters(true));
        form.addEventListener('submit', (e) => {
            e.preventDefault();
            applyFilters(true);
        });
        if (resetLink) {
            resetLink.addEventListener('click', (e) => {
                e.preventDefault();
                searchInput.value = '';
                specSelect.value = '';
                clinicSelect.value = '';
                applyFilters(true);
            });
        }
    })();
</script>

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

<?= renderPatientLayout($account, [

    'activePage' => 'doctors',

    'pageTitle' => 'Find Doctors',

    'pageDescription' =>
        'Find the right doctor for your healthcare needs.',

    'breadcrumbs' => [
        ['label' => 'Patient Portal', 'url' => '/patient/index.php'],
        ['label' => 'Find Doctors'],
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
