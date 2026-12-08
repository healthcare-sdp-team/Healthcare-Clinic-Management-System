<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth-guard.php';
require_once __DIR__ . '/../../app/views/patient/shell.php';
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
$directory = ['availability_known' => false, 'services' => [], 'clinics' => [], 'offerings' => []];
$profile = null;
$typesByDoctor = [];
$typeOptions = [];

// Load doctors and directory availability from Supabase.
try {

    $patientService = new PatientService($account);
    $patientService->prefetch(['doctors', 'services_directory', 'profile_personal', 'unread_count']);

    $doctors = $patientService->getDoctors();
    $directory = $patientService->getServicesDirectory();
    $typesByDoctor = $patientService->getConsultationTypes();
    foreach ($typesByDoctor as $doctorTypes) {
        foreach ($doctorTypes as $offeringTypes) {
            $typeOptions += $offeringTypes;
        }
    }
    asort($typeOptions, SORT_NATURAL | SORT_FLAG_CASE);

} catch (Throwable $exception) {

    $directoryError = true;
    http_response_code(503);

    error_log(
        'Patient doctor directory could not be loaded.'
    );
}

if (!$directoryError) {
    try {
        $profile = $patientService->getProfile(includePersonalDetails: true);
        $patientName = trim($profile['full_name'] ?? '') ?: $patientName;
    } catch (RuntimeException) {
        error_log('[patient_doctors] Patient personalization unavailable.');
    }
}

$availabilityKnown = (bool) ($directory['availability_known'] ?? false);
$consultationType = is_string($_GET['consultation_type'] ?? null) && isset($typeOptions[$_GET['consultation_type']])
    ? $_GET['consultation_type'] : '';

// Get search and filter values.
$search = is_string($_GET['search'] ?? null)
    ? mb_substr(trim($_GET['search']), 0, 100, 'UTF-8') : '';

$specialisation = is_string($_GET['specialisation'] ?? null)
    ? trim($_GET['specialisation']) : '';

$clinicAddresses = isset($patientService) && $directory['offerings'] !== [] ? $patientService->getClinicAddresses() : [];

$clinicParam = is_string($_GET['clinic'] ?? null)
    ? trim($_GET['clinic']) : '';

$serviceParam = is_string($_GET['service'] ?? null)
    ? trim($_GET['service']) : '';

$availability = is_string($_GET['availability'] ?? null)
    ? trim($_GET['availability']) : '';
if (!in_array($availability, PatientService::DIRECTORY_AVAILABILITY_FILTERS, true)) {
    $availability = '';
}

// Prepare filter options from eligible doctors and directory catalog.
$specialisations = [];
$clinics = [];
$services = [];
$offeringsByDoctor = [];

foreach ($directory['offerings'] ?? [] as $off) {
    $dc = (string) ($off['doctor_code'] ?? '');
    if ($dc !== '') {
        $offeringsByDoctor[$dc][] = $off;
    }
}

foreach ($doctors as $doctor) {

    foreach ($doctor['specialisations'] ?? [] as $item) {

        $specialisations[] = $item;
    }

    foreach ($doctor['assignments'] ?? [] as $assignment) {

        if (!empty($assignment['clinic'])) {
            $cCode = (string) ($assignment['clinic_code'] ?? '');
            $cName = (string) $assignment['clinic'];
            $clinics[$cCode !== '' ? $cCode : $cName] = $cName;
        }
        if (!empty($assignment['service'])) {
            $sCode = (string) ($assignment['service_code'] ?? '');
            $sName = (string) $assignment['service'];
            $services[$sCode !== '' ? $sCode : $sName] = $sName;
        }
    }
}

$specialisations = array_values(array_unique($specialisations));
sort($specialisations);
asort($clinics, SORT_NATURAL | SORT_FLAG_CASE);
asort($services, SORT_NATURAL | SORT_FLAG_CASE);

// Normalize clinic & service params to canonical option keys when matching id/code/name
$clinic = '';
foreach ($directory['clinics'] ?? [] as $c) {
    $cCode = (string) ($c['clinic_code'] ?? '');
    $cName = (string) ($c['name'] ?? '');
    $cId = strtolower((string) ($c['id'] ?? ''));
    if ($clinicParam !== '' && ($clinicParam === $cCode || $clinicParam === $cName || strtolower($clinicParam) === $cId)) {
        $clinic = $cCode !== '' ? $cCode : $cName;
        break;
    }
}
if ($clinic === '' && $clinicParam !== '' && isset($clinics[$clinicParam])) {
    $clinic = $clinicParam;
}

$service = '';
foreach ($directory['services'] ?? [] as $s) {
    $sCode = (string) ($s['service_code'] ?? '');
    $sName = (string) ($s['name'] ?? '');
    $sId = strtolower((string) ($s['id'] ?? ''));
    if ($serviceParam !== '' && ($serviceParam === $sCode || $serviceParam === $sName || strtolower($serviceParam) === $sId)) {
        $service = $sCode !== '' ? $sCode : $sName;
        break;
    }
}
if ($service === '' && $serviceParam !== '' && isset($services[$serviceParam])) {
    $service = $serviceParam;
}

$resolvedPrefs = PatientService::resolveDirectoryPreferences($profile, $directory);
$prefClinicParam = ($resolvedPrefs['clinic']['code'] ?? '') !== ''
    ? $resolvedPrefs['clinic']['code']
    : ($resolvedPrefs['clinic']['name'] ?? '');
$prefServiceParam = ($resolvedPrefs['service']['code'] ?? '') !== ''
    ? $resolvedPrefs['service']['code']
    : ($resolvedPrefs['service']['name'] ?? '');
$hasApplicablePrefs = $prefClinicParam !== '' || $prefServiceParam !== '';
$applyPrefsUrl = '/patient/doctors.php' . ($hasApplicablePrefs ? '?' . http_build_query(array_filter([
    'clinic' => $prefClinicParam,
    'service' => $prefServiceParam,
], static fn(string $v): bool => $v !== '')) : '');

$doctorMatches = static function (array $doctor) use ($search, $specialisation, $clinic, $service, $availability, $availabilityKnown, $offeringsByDoctor, $consultationType, $typesByDoctor): bool {
    $doctorName = (string) ($doctor['full_name'] ?? '');
    $doctorSpecialisations = $doctor['specialisations'] ?? [];

    if ($search !== '' && stripos($doctorName, $search) === false) {
        return false;
    }
    if ($specialisation !== '' && !in_array($specialisation, $doctorSpecialisations, true)) {
        return false;
    }
    if ($clinic === '' && $service === '' && $availability === '' && $consultationType === '') {
        return true;
    }

    $dc = (string) ($doctor['doctor_code'] ?? '');
    $docOfferings = $offeringsByDoctor[$dc] ?? [];
    foreach ($docOfferings as $off) {
        if (($consultationType === '' || isset($typesByDoctor[$dc][$off['clinic_service_id'] ?? ''][$consultationType]))
            && PatientService::offeringMatchesFilters($off, $clinic, $service, $availability, $availabilityKnown)) {
            return true;
        }
    }
    return false;
};

// Filter doctors.
$filteredDoctors = array_filter($doctors, $doctorMatches);

$availabilityLabels = [
    '' => 'All Availability',
    'has_open_slots' => 'Has Open Slots',
    'today' => 'Available Today',
    'next_7_days' => 'Next 7 Days',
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

                <?php foreach ($clinics as $cKey => $cLabel): ?>

                    <option
                        value="<?= dashboardEscape($cKey) ?>"
                        <?= $clinic === (string) $cKey ? 'selected' : '' ?>
                    >

                        <?= dashboardEscape($cLabel) ?>

                    </option>

                <?php endforeach; ?>

            </select>

        </div>

        <div class="doctor-filter-field">

            <label for="service">
                Healthcare Service
            </label>

            <select id="service" name="service">

                <option value="">
                    All Services
                </option>

                <?php foreach ($services as $sKey => $sLabel): ?>

                    <option
                        value="<?= dashboardEscape($sKey) ?>"
                        <?= $service === (string) $sKey ? 'selected' : '' ?>
                    >

                        <?= dashboardEscape($sLabel) ?>

                    </option>

                <?php endforeach; ?>

            </select>

        </div>

        <div class="doctor-filter-field">

            <label for="availability">
                Availability
            </label>

            <select id="availability" name="availability" <?= !$availabilityKnown ? 'disabled aria-disabled="true"' : '' ?>>

                <?php foreach ($availabilityLabels as $aVal => $aLabel): ?>

                    <option
                        value="<?= dashboardEscape($aVal) ?>"
                        <?= $availability === $aVal ? 'selected' : '' ?>
                    >

                        <?= dashboardEscape($aLabel) ?>

                    </option>

                <?php endforeach; ?>

            </select>

        </div>

        <?php if ($typeOptions !== []): ?>
            <div class="doctor-filter-field">
                <label for="consultation-type">Consultation Type</label>
                <select id="consultation-type" name="consultation_type">
                    <option value="">All consultation types</option>
                    <?php foreach ($typeOptions as $id => $name): ?>
                        <option value="<?= dashboardEscape($id) ?>" <?= $id === $consultationType ? 'selected' : '' ?>>
                            <?= dashboardEscape($name) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php endif; ?>

        <div class="doctor-filter-actions">

            <?= renderButton([
                'text' => 'Search',
                'type' => 'submit',
                'variant' => 'primary',
            ]) ?>

            <?php if ($hasApplicablePrefs): ?>
                <a href="<?= dashboardEscape($applyPrefsUrl) ?>"
                   class="ui-btn ui-btn--outline ui-btn--small ui-btn--rounded-md"
                   id="apply-doctor-preferences-btn"
                   data-pref-clinic="<?= dashboardEscape($prefClinicParam) ?>"
                   data-pref-service="<?= dashboardEscape($prefServiceParam) ?>">Apply My Preferences</a>
            <?php endif; ?>

            <a href="/patient/doctors.php" class="ui-btn ui-btn--outline ui-btn--medium ui-btn--rounded-md">
                Clear Filters
            </a>

        </div>

    </form>

    <?php if (!$availabilityKnown && !$directoryError): ?>
        <p class="patient-directory-notice" role="status">
            Live slot availability filtering is temporarily unavailable. All matching doctors are shown.
        </p>
    <?php endif; ?>

    <?php if ($resolvedPrefs['clinic_unavailable'] || $resolvedPrefs['service_unavailable']): ?>
        <p class="patient-directory-notice" role="status">
            One or more saved appointment preferences are currently inactive and were not applied.
        </p>
    <?php endif; ?>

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

                $doctorCode = (string) (
                    $doctor['doctor_code'] ?? ''
                );

                $doctorNameValue = (string) ($doctor['full_name'] ?? '');
                $doctorSpecList = $doctor['specialisations'] ?? [];
                $doctorServices = array_unique(array_column($doctor['assignments'] ?? [], 'service'));
                $doctorClinicList = array_values(array_unique(array_column(
                    $doctor['assignments'] ?? [],
                    'clinic'
                )));
                $docOfferings = $offeringsByDoctor[$doctorCode] ?? [];
                $doctorAddresses = [];
                foreach ($docOfferings as $offering) {
                    $clinicId = strtolower((string) ($offering['clinic_id'] ?? ''));
                    if (isset($clinicAddresses[$clinicId])) {
                        $doctorAddresses[$clinicId] = ($offering['clinic_name'] ?? '') . ' · ' . $clinicAddresses[$clinicId];
                    }
                }
                $docOfferingsJson = array_map(static fn(array $o): array => [
                    'cId' => strtolower((string) ($o['clinic_id'] ?? '')),
                    'cCode' => (string) ($o['clinic_code'] ?? ''),
                    'cName' => (string) ($o['clinic_name'] ?? ''),
                    'sId' => strtolower((string) ($o['service_id'] ?? '')),
                    'sCode' => (string) ($o['service_code'] ?? ''),
                    'sName' => (string) ($o['service_name'] ?? ''),
                    'csId' => (string) ($o['clinic_service_id'] ?? ''),
                    'types' => array_keys($typesByDoctor[$doctor['doctor_code'] ?? ''][$o['clinic_service_id'] ?? ''] ?? []),
                    'open' => ($o['has_open_slots'] ?? false) === true,
                    'today' => ($o['available_today'] ?? false) === true,
                    'week' => ($o['available_next_7_days'] ?? false) === true,
                ], $docOfferings);
                $isInitialMatch = $doctorMatches($doctor);

                $matchingBookServiceId = null;
                $matchedForBook = array_values(array_filter(
                    $docOfferings,
                    static fn(array $o): bool => PatientService::offeringMatchesFilters($o, $clinic, $service, $availability, $availabilityKnown)
                ));
                if (count($matchedForBook) === 1 && !empty($matchedForBook[0]['clinic_service_id'])) {
                    $matchingBookServiceId = (string) $matchedForBook[0]['clinic_service_id'];
                }

                $doctorHasOpen = false;
                $doctorAvailToday = false;
                $doctorAvailWeek = false;
                foreach ($matchedForBook as $mo) {
                    if (($mo['has_open_slots'] ?? false) === true) { $doctorHasOpen = true; }
                    if (($mo['available_today'] ?? false) === true) { $doctorAvailToday = true; }
                    if (($mo['available_next_7_days'] ?? false) === true) { $doctorAvailWeek = true; }
                }

                $doctorSpecialisations = implode(
                    ', ',
                    $doctorSpecList
                );

                $doctorClinics = $doctorClinicList;

                ?>

                <div class="doctor-profile"
                     data-doctor-name="<?= dashboardEscape(strtolower($doctorNameValue)) ?>"
                     data-doctor-specialisations="<?= dashboardEscape((string) json_encode(array_values($doctorSpecList))) ?>"
                     data-doctor-offerings="<?= dashboardEscape((string) json_encode($docOfferingsJson)) ?>"
                     data-initial-match="<?= $isInitialMatch ? '1' : '0' ?>"<?= $isInitialMatch ? '' : ' style="display: none"' ?>>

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
                    <?php if ($doctorAddresses !== []): ?>
                        <p><?= dashboardEscape(implode(' · ', $doctorAddresses)) ?></p>
                    <?php endif; ?>

                    <?php if ($doctorServices !== []): ?>
                        <p><?= dashboardEscape(implode(', ', $doctorServices)) ?></p>
                    <?php endif; ?>
                    <p class="doctor-availability-meta">
                        <?php if (!$availabilityKnown): ?>
                            <span class="patient-status patient-status-pending">Availability unavailable</span>
                        <?php elseif ($doctorAvailToday): ?>
                            <span class="patient-status patient-status-confirmed">Available today</span>
                        <?php elseif ($doctorAvailWeek): ?>
                            <span class="patient-status patient-status-confirmed">Available this week</span>
                        <?php elseif ($doctorHasOpen): ?>
                            <span class="patient-status patient-status-confirmed">Open slots</span>
                        <?php else: ?>
                            <span class="patient-status patient-status-cancelled">No open slots</span>
                        <?php endif; ?>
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
                                href="/patient/book-appointment.php?<?= dashboardEscape(http_build_query(array_filter([
                                    'code' => $doctorCode,
                                    'clinic_service' => $matchingBookServiceId ?? '',
                                ], static fn(string $v): bool => $v !== ''))) ?>"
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
        const serviceSelect = document.getElementById('service');
        const typeSelect = document.getElementById('consultation-type');
        const availSelect = document.getElementById('availability');
        const applyPrefsBtn = document.getElementById('apply-doctor-preferences-btn');
        const grid = document.getElementById('doctor-grid');
        const emptyState = document.getElementById('doctors-empty-state');
        const countEl = document.getElementById('doctor-result-count');
        const resetLink = form ? form.querySelector('a[href="/patient/doctors.php"]') : null;
        if (!form || !searchInput || !specSelect || !clinicSelect || !serviceSelect || !availSelect || !grid) {
            return;
        }
        const availabilityKnown = <?= $availabilityKnown ? 'true' : 'false' ?>;
        const items = Array.from(grid.querySelectorAll('.doctor-profile')).map((profile) => {
            let specs = [];
            let offerings = [];
            try { specs = JSON.parse(profile.dataset.doctorSpecialisations || '[]'); } catch (_) {}
            try { offerings = JSON.parse(profile.dataset.doctorOfferings || '[]'); } catch (_) {}
            const card = profile;
            if (profile.dataset.initialMatch === '0' && card) {
                card.style.display = 'none';
            }
            const bookLink = card ? card.querySelector('a[href^="/patient/book-appointment.php"]') : null;
            let doctorCode = '';
            if (bookLink) {
                try {
                    doctorCode = new URL(bookLink.getAttribute('href'), window.location.origin).searchParams.get('code') || '';
                } catch (_) {}
            }
            return {
                card,
                bookLink,
                doctorCode,
                name: profile.dataset.doctorName || '',
                specs: Array.isArray(specs) ? specs : [],
                offerings: Array.isArray(offerings) ? offerings : [],
            };
        });

        function matchesOffering(off, clinicVal, serviceVal, availVal) {
            if (clinicVal && off.cCode !== clinicVal && off.cName !== clinicVal && off.cId !== clinicVal.toLowerCase()) {
                return false;
            }
            if (serviceVal && off.sCode !== serviceVal && off.sName !== serviceVal && off.sId !== serviceVal.toLowerCase()) {
                return false;
            }
            if (availVal && availabilityKnown) {
                if (availVal === 'has_open_slots' && !off.open) return false;
                if (availVal === 'today' && !off.today) return false;
                if (availVal === 'next_7_days' && !off.week) return false;
            }
            return true;
        }

        function applyFilters(syncUrl) {
            const q = searchInput.value.trim().toLowerCase();
            const spec = specSelect.value;
            const clinicVal = clinicSelect.value;
            const serviceVal = serviceSelect.value;
            const typeVal = typeSelect?.value || '';
            const availVal = availSelect.disabled ? '' : availSelect.value;
            let visible = 0;
            for (let i = 0; i < items.length; i += 1) {
                const item = items[i];
                const basicMatch = (!q || item.name.includes(q)) && (!spec || item.specs.includes(spec));
                const matchedOfferings = item.offerings.filter((o) => (!typeVal || o.types.includes(typeVal))
                    && matchesOffering(o, clinicVal, serviceVal, availVal));
                const offeringMatch = (!clinicVal && !serviceVal && !availVal && !typeVal)
                    || matchedOfferings.length > 0;
                const match = basicMatch && offeringMatch;
                if (item.bookLink && item.doctorCode) {
                    const bookParams = new URLSearchParams();
                    bookParams.set('code', item.doctorCode);
                    if (typeVal) bookParams.set('consultation_type', typeVal);
                    if (matchedOfferings.length === 1 && matchedOfferings[0].csId) {
                        bookParams.set('clinic_service', matchedOfferings[0].csId);
                    }
                    item.bookLink.setAttribute('href', '/patient/book-appointment.php?' + bookParams.toString());
                }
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
                if (clinicVal) params.set('clinic', clinicVal);
                if (serviceVal) params.set('service', serviceVal);
                if (typeVal) params.set('consultation_type', typeVal);
                if (availVal) params.set('availability', availVal);
                const nextUrl = '/patient/doctors.php' + (params.toString() ? '?' + params.toString() : '');
                window.history.replaceState({}, '', nextUrl);
            }
        }

        searchInput.addEventListener('input', () => applyFilters(true));
        specSelect.addEventListener('change', () => applyFilters(true));
        clinicSelect.addEventListener('change', () => applyFilters(true));
        serviceSelect.addEventListener('change', () => applyFilters(true));
        typeSelect?.addEventListener('change', () => applyFilters(true));
        availSelect.addEventListener('change', () => applyFilters(true));
        form.addEventListener('submit', (e) => {
            e.preventDefault();
            applyFilters(true);
        });
        if (applyPrefsBtn) {
            applyPrefsBtn.addEventListener('click', (e) => {
                e.preventDefault();
                const prefC = applyPrefsBtn.dataset.prefClinic || '';
                const prefS = applyPrefsBtn.dataset.prefService || '';
                if (prefC) clinicSelect.value = prefC;
                if (prefS) serviceSelect.value = prefS;
                applyFilters(true);
            });
        }
        if (resetLink) {
            resetLink.addEventListener('click', (e) => {
                e.preventDefault();
                searchInput.value = '';
                specSelect.value = '';
                clinicSelect.value = '';
                serviceSelect.value = '';
                if (typeSelect) typeSelect.value = '';
                availSelect.value = '';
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
