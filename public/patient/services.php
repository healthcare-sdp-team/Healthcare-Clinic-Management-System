<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth-guard.php';
require_once __DIR__ . '/../../app/views/patient/shell.php';
require_once __DIR__ . '/../../app/components/ui/button.php';
require_once __DIR__ . '/../../app/services/patient-service.php';

$account = requireAccount('patient');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && session_status() === PHP_SESSION_ACTIVE && empty($_SESSION['patient_ui_flash'])) {
    AuthService::csrf();
    session_write_close();
}

$patientName = 'Patient';
$directory = ['availability_known' => false, 'services' => [], 'clinics' => [], 'offerings' => []];
$profile = null;
$directoryError = false;
$typesByDoctor = [];

try {
    $patientService = new PatientService($account);
    $patientService->prefetch(['services_directory', 'profile_personal', 'unread_count']);
    $directory = $patientService->getServicesDirectory();
    $typesByDoctor = $patientService->getConsultationTypes();
} catch (Throwable $exception) {
    $directoryError = true;
    http_response_code(503);
    error_log('Patient healthcare services directory could not be loaded.');
}

if (!$directoryError) {
    try {
        $profile = $patientService->getProfile(includePersonalDetails: true);
        $patientName = trim($profile['full_name'] ?? '') ?: $patientName;
    } catch (RuntimeException) {
        error_log('[patient_services] Patient personalization unavailable.');
    }
}

$search = is_string($_GET['search'] ?? null) ? mb_substr(trim($_GET['search']), 0, 100, 'UTF-8') : '';
$clinicParam = is_string($_GET['clinic'] ?? null) ? trim($_GET['clinic']) : '';
$availability = is_string($_GET['availability'] ?? null) ? trim($_GET['availability']) : '';
if (!in_array($availability, PatientService::DIRECTORY_AVAILABILITY_FILTERS, true)) {
    $availability = '';
}

$availabilityKnown = (bool) ($directory['availability_known'] ?? false);
$clinicsList = $directory['clinics'] ?? [];
$servicesList = $directory['services'] ?? [];
$offerings = $directory['offerings'] ?? [];

// Normalize clinic filter to canonical clinic_code when available, else clinic_name
$clinicFilter = '';
foreach ($clinicsList as $c) {
    $cCode = (string) ($c['clinic_code'] ?? '');
    $cName = (string) ($c['name'] ?? '');
    $cId = strtolower((string) ($c['id'] ?? ''));
    if ($clinicParam !== '' && ($clinicParam === $cCode || $clinicParam === $cName || strtolower($clinicParam) === $cId)) {
        $clinicFilter = $cCode !== '' ? $cCode : $cName;
        break;
    }
}

$resolvedPrefs = PatientService::resolveDirectoryPreferences($profile, $directory);
$prefClinicCode = $resolvedPrefs['clinic']['code'] ?? '';
$prefClinicName = $resolvedPrefs['clinic']['name'] ?? '';
$prefClinicParam = $prefClinicCode !== '' ? $prefClinicCode : $prefClinicName;
$prefServiceName = $resolvedPrefs['service']['name'] ?? '';
$hasApplicablePrefs = $prefClinicParam !== '' || $prefServiceName !== '';
$applyPrefsUrl = '/patient/services.php' . ($hasApplicablePrefs ? '?' . http_build_query(array_filter([
    'search' => $prefServiceName,
    'clinic' => $prefClinicParam,
], static fn(string $v): bool => $v !== '')) : '');

$clinicAddresses = isset($patientService) && $directory['offerings'] !== [] ? $patientService->getClinicAddresses() : [];

// Group offerings per service (and filter by clinic + availability)
$serviceCards = [];
foreach ($servicesList as $svc) {
    $sName = (string) ($svc['name'] ?? '');
    $sCode = (string) ($svc['service_code'] ?? '');
    $sDesc = is_string($svc['description'] ?? null) ? trim($svc['description']) : '';

    $matchesSearch = $search === ''
        || stripos($sName, $search) !== false
        || ($sDesc !== '' && stripos($sDesc, $search) !== false)
        || ($sCode !== '' && stripos($sCode, $search) !== false);

    $matchingOfferings = [];
    $allServiceOfferings = [];
    foreach ($offerings as $off) {
        if ((string) ($off['service_name'] ?? '') !== $sName) {
            continue;
        }
        $allServiceOfferings[] = $off;
        if (PatientService::offeringMatchesFilters($off, $clinicFilter, '', $availability, $availabilityKnown)) {
            $matchingOfferings[] = $off;
        }
    }

    if ($allServiceOfferings === []) {
        continue;
    }

    $isVisible = $matchesSearch && $matchingOfferings !== [];
    $activeOfferings = $matchingOfferings !== [] ? $matchingOfferings : $allServiceOfferings;
    $offeringTypes = [];
    foreach ($activeOfferings as $offering) {
        $offeringTypes += $typesByDoctor[$offering['doctor_code'] ?? ''][$offering['clinic_service_id'] ?? ''] ?? [];
    }
    asort($offeringTypes, SORT_NATURAL | SORT_FLAG_CASE);
    $clinicNames = array_values(array_unique(array_map(static function (array $offering) use ($clinicAddresses): string {
        $name = (string) ($offering['clinic_name'] ?? '');
        $address = $clinicAddresses[strtolower((string) ($offering['clinic_id'] ?? ''))] ?? '';
        return $address === '' ? $name : $name . ' (' . $address . ')';
    }, $activeOfferings)));
    $doctorCodes = array_values(array_unique(array_map(static fn(array $o): string => (string) ($o['doctor_code'] ?? ''), $activeOfferings)));

    $hasOpen = false;
    $availToday = false;
    $availWeek = false;
    $nextAt = null;
    $nextTz = 'Asia/Colombo';
    if ($availabilityKnown) {
        foreach ($activeOfferings as $o) {
            if (($o['has_open_slots'] ?? false) === true) {
                $hasOpen = true;
            }
            if (($o['available_today'] ?? false) === true) {
                $availToday = true;
            }
            if (($o['available_next_7_days'] ?? false) === true) {
                $availWeek = true;
            }
            $cand = $o['next_available_at'] ?? null;
            if (is_string($cand) && $cand !== '' && ($nextAt === null || strcmp($cand, $nextAt) < 0)) {
                $nextAt = $cand;
                $nextTz = (string) ($o['clinic_timezone'] ?? 'Asia/Colombo');
            }
        }
    }

    $nextLabel = null;
    if ($nextAt !== null) {
        try {
            $dt = (new DateTimeImmutable($nextAt))->setTimezone(new DateTimeZone($nextTz));
            $nextLabel = $dt->format('D, d M Y · g:i A');
        } catch (Throwable) {
            $nextLabel = null;
        }
    }

    $directBookUrl = null;
    if (count($activeOfferings) === 1 && !empty($activeOfferings[0]['doctor_code']) && !empty($activeOfferings[0]['clinic_service_id'])) {
        $directBookUrl = '/patient/book-appointment.php?' . http_build_query([
            'code' => (string) $activeOfferings[0]['doctor_code'],
            'clinic_service' => (string) $activeOfferings[0]['clinic_service_id'],
        ]);
    }

    $findDoctorsUrl = '/patient/doctors.php?' . http_build_query(array_filter([
        'service' => $sCode !== '' ? $sCode : $sName,
        'clinic' => $clinicFilter,
        'availability' => $availability,
    ], static fn(string $v): bool => $v !== ''));

    $serviceCards[] = [
        'service_code' => $sCode,
        'name' => $sName,
        'description' => $sDesc,
        'consultation_types' => $offeringTypes,
        'clinics' => $clinicNames,
        'doctor_count' => count($doctorCodes),
        'has_open_slots' => $hasOpen,
        'available_today' => $availToday,
        'available_next_7_days' => $availWeek,
        'next_label' => $nextLabel,
        'direct_book_url' => $directBookUrl,
        'find_doctors_url' => $findDoctorsUrl,
        'visible' => $isVisible,
    ];
}

$visibleServices = array_values(array_filter($serviceCards, static fn(array $c): bool => $c['visible']));
$availabilityLabels = [
    '' => 'All Availability',
    'has_open_slots' => 'Has Open Slots',
    'today' => 'Available Today',
    'next_7_days' => 'Next 7 Days',
];

ob_start();
?>
<div class="patient-dashboard">
    <form class="doctor-filters" method="get" action="/patient/services.php" id="services-filter-form">
        <div class="doctor-filter-field">
            <label for="service-search">Search Services</label>
            <input type="text"
                   id="service-search"
                   name="search"
                   maxlength="100"
                   placeholder="Search by service name or description"
                   value="<?= dashboardEscape($search) ?>">
        </div>

        <div class="doctor-filter-field">
            <label for="service-clinic">Clinic</label>
            <select id="service-clinic" name="clinic">
                <option value="">All Clinics</option>
                <?php foreach ($clinicsList as $c): ?>
                    <?php
                    $cCode = (string) ($c['clinic_code'] ?? '');
                    $cName = (string) ($c['name'] ?? '');
                    $cVal = $cCode !== '' ? $cCode : $cName;
                    ?>
                    <option value="<?= dashboardEscape($cVal) ?>" <?= $clinicFilter === $cVal ? 'selected' : '' ?>>
                        <?= dashboardEscape($cName) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="doctor-filter-field">
            <label for="service-availability">Availability</label>
            <select id="service-availability" name="availability" <?= !$availabilityKnown ? 'disabled aria-disabled="true"' : '' ?>>
                <?php foreach ($availabilityLabels as $val => $label): ?>
                    <option value="<?= dashboardEscape($val) ?>" <?= $availability === $val ? 'selected' : '' ?>>
                        <?= dashboardEscape($label) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="doctor-filter-actions">
            <?= renderButton([
                'text' => 'Search',
                'type' => 'submit',
                'variant' => 'primary',
                'size' => 'medium',
            ]) ?>
            <?php if ($hasApplicablePrefs): ?>
                <a href="<?= dashboardEscape($applyPrefsUrl) ?>"
                   class="ui-btn ui-btn--outline ui-btn--medium ui-btn--rounded-md"
                   id="apply-service-preferences-btn">Apply My Preferences</a>
            <?php endif; ?>
            <a href="/patient/services.php" class="ui-btn ui-btn--outline ui-btn--medium ui-btn--rounded-md">Clear Filters</a>
        </div>
    </form>

    <?php if (!$availabilityKnown && !$directoryError): ?>
        <p class="patient-directory-notice" role="status">
            Live slot availability filtering is temporarily unavailable. All eligible healthcare services are shown.
        </p>
    <?php endif; ?>

    <?php if ($resolvedPrefs['clinic_unavailable'] || $resolvedPrefs['service_unavailable']): ?>
        <p class="patient-directory-notice" role="status">
            One or more saved appointment preferences are currently inactive and were not applied.
        </p>
    <?php endif; ?>

    <div class="patient-section-header">
        <h2>Eligible Healthcare Services</h2>
        <?php if (!$directoryError): ?>
            <p id="service-result-count-text">
                <span id="service-result-count"><?= count($visibleServices) ?></span>
                service(s) found
            </p>
        <?php endif; ?>
    </div>

    <?php if ($directoryError): ?>
        <div class="doctor-empty" role="alert">
            <i data-lucide="alert-circle" aria-hidden="true"></i>
            <h3>Unable to load healthcare services</h3>
            <p>Please try again later.</p>
            <a href="/patient/services.php" class="ui-btn ui-btn--outline ui-btn--medium ui-btn--rounded-md">Try Again</a>
        </div>
    <?php elseif ($visibleServices === []): ?>
        <div class="doctor-empty">
            <i data-lucide="search" aria-hidden="true"></i>
            <h3>No healthcare services found</h3>
            <p>Try another keyword or clear your active filters.</p>
            <a href="/patient/services.php" class="ui-btn ui-btn--outline ui-btn--medium ui-btn--rounded-md">Clear Filters</a>
        </div>
    <?php else: ?>
        <div class="doctor-grid" id="services-grid">
            <?php foreach ($visibleServices as $card): ?>
                <article class="patient-service-card">
                    <div class="patient-service-card__header">
                        <div>
                            <h3><?= dashboardEscape($card['name']) ?></h3>
                            <?php if ($card['service_code'] !== ''): ?>
                                <p class="patient-service-card__code"><?= dashboardEscape($card['service_code']) ?></p>
                            <?php endif; ?>
                        </div>
                        <?php if (!$availabilityKnown): ?>
                            <span class="patient-status patient-status-pending">Availability unavailable</span>
                        <?php elseif ($card['available_today']): ?>
                            <span class="patient-status patient-status-confirmed">Available today</span>
                        <?php elseif ($card['available_next_7_days']): ?>
                            <span class="patient-status patient-status-confirmed">Available this week</span>
                        <?php elseif ($card['has_open_slots']): ?>
                            <span class="patient-status patient-status-confirmed">Open slots</span>
                        <?php else: ?>
                            <span class="patient-status patient-status-cancelled">No open slots</span>
                        <?php endif; ?>
                    </div>

                    <?php if ($card['description'] !== ''): ?>
                        <p class="patient-service-card__desc"><?= dashboardEscape($card['description']) ?></p>
                    <?php endif; ?>

                    <dl class="patient-service-card__meta">
                        <?php if ($card['consultation_types'] !== []): ?>
                            <div>
                                <dt>Consultation Types</dt>
                                <dd><?= dashboardEscape(implode(', ', $card['consultation_types'])) ?></dd>
                            </div>
                        <?php endif; ?>
                        <div>
                            <dt>Clinics</dt>
                            <dd><?= dashboardEscape(implode(', ', $card['clinics'])) ?></dd>
                        </div>
                        <div>
                            <dt>Eligible Doctors</dt>
                            <dd><?= (int) $card['doctor_count'] ?> doctor<?= $card['doctor_count'] === 1 ? '' : 's' ?></dd>
                        </div>
                        <?php if ($card['next_label'] !== null): ?>
                            <div>
                                <dt>Next Available</dt>
                                <dd><?= dashboardEscape($card['next_label']) ?></dd>
                            </div>
                        <?php endif; ?>
                    </dl>

                    <div class="doctor-actions">
                        <a href="<?= dashboardEscape($card['find_doctors_url']) ?>"
                           class="ui-btn ui-btn--primary ui-btn--small ui-btn--rounded-md">
                            <?= $card['direct_book_url'] !== null ? 'Find Doctors' : 'Select Doctor & Book' ?>
                        </a>
                        <?php if ($card['direct_book_url'] !== null): ?>
                            <a href="<?= dashboardEscape($card['direct_book_url']) ?>"
                               class="ui-btn ui-btn--outline ui-btn--small ui-btn--rounded-md">Book Now</a>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
<?php $content = ob_get_clean(); ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Healthcare Services | Healthcare Clinic</title>
    <link rel="stylesheet" href="/assets/css/theme.css">
    <link rel="stylesheet" href="/assets/css/components.css">
    <link rel="stylesheet" href="/assets/css/layout.css">
    <link rel="stylesheet" href="/assets/css/patient.css">
    <script defer src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js"></script>
    <script defer src="/assets/js/layout.js"></script>
</head>
<body>
<?= renderPatientLayout($account, [
    'activePage' => 'services',
    'pageTitle' => 'Healthcare Services',
    'pageDescription' => 'Explore eligible healthcare services across our clinics and find matching doctors.',
    'breadcrumbs' => [
        ['label' => 'Patient Portal', 'url' => '/patient/index.php'],
        ['label' => 'Healthcare Services'],
    ],
    'content' => $content,
], isset($patientService) ? $patientName : null, $patientService ?? null) ?>
<script>
document.addEventListener('DOMContentLoaded', () => window.lucide?.createIcons());
</script>
</body>
</html>
