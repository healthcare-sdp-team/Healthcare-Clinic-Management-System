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
header('Cache-Control: private, no-store');

$detailsUrl = '/patient/consultation-details.php';
$historyUrl = '/patient/consultations.php';
$previewStates = [
    'prescriptions' => 'Summary with prescriptions',
    'no-prescriptions' => 'Summary without prescriptions',
    'optional' => 'Optional fields missing',
    'unavailable' => 'Summary unavailable',
    'invalid' => 'Missing or invalid reference',
    'not-found' => 'Consultation not found',
    'error' => 'Load error',
];
$previewInput = $_GET['ui_preview'] ?? null;
$previewState = PHP_SAPI === 'cli-server'
    && ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET'
    && in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)
    && getenv('CLINIC_PATIENT_UI_PREVIEW') === '1'
    && is_string($previewInput)
    && isset($previewStates[$previewInput])
        ? $previewInput
        : null;

$consultation = null;
$summary = null;
$emptyTitle = 'Consultation unavailable';
$emptyMessage = 'This consultation could not be opened. Return to Consultation History.';
$loadError = false;

if ($previewState !== null) {
    // Preview references belong only to these fixtures. Live identifiers are never looked up here.
    $sample = match ($previewState) {
        'prescriptions' => ['SAMPLE-CON-003', '-3 days'],
        'no-prescriptions' => ['SAMPLE-CON-001', '-30 days'],
        'optional' => ['SAMPLE-CON-003', '-3 days'],
        'unavailable' => ['SAMPLE-CON-002', '-12 days'],
        default => null,
    };
    $referenceInput = $_GET['reference'] ?? ($sample[0] ?? '');
    $reference = is_string($referenceInput) ? trim($referenceInput) : '';

    if ($previewState === 'error') {
        http_response_code(503);
        $loadError = true;
        $emptyTitle = 'Consultation details unavailable';
        $emptyMessage = 'Unable to load consultation details. Please try again later.';
    } elseif ($previewState === 'invalid' || (array_key_exists('reference', $_GET)
        && !preg_match('/\ASAMPLE-CON-[0-9]{3}\z/', $reference))) {
        http_response_code(400);
        $emptyTitle = 'Invalid or missing consultation reference';
        $emptyMessage = 'Open the consultation from Consultation History.';
    } elseif ($sample === null || $reference !== $sample[0]) {
        http_response_code(404);
        $emptyTitle = 'Consultation unavailable';
        $emptyMessage = 'This consultation could not be opened. Return to Consultation History.';
    } else {
        $completedAt = (new DateTimeImmutable('today', new DateTimeZone('Asia/Colombo')))
            ->modify($sample[1])->setTime(10, 30);
        $consultation = ['consultation_code' => $reference, 'completed_at' => $completedAt];

        if ($previewState !== 'unavailable') {
            $optionalMissing = $previewState === 'optional';
            $prescriptions = $previewState === 'no-prescriptions' ? [] : [[
                'medicine_name' => 'Fictional Medication A',
                'dosage' => 'Sample dosage',
                'frequency' => 'Sample frequency',
                'duration' => $optionalMissing ? null : 'Sample duration',
                'instructions' => $optionalMissing ? null : 'Sample instructions for display only.',
            ]];
            $summary = [
                'version' => 1,
                'published_at' => $completedAt->modify('+1 hour'),
                'patient_summary' => $optionalMissing ? null : 'This fictional summary demonstrates where the clinic’s published summary appears.',
                'medical_advice' => $optionalMissing ? null : 'Sample advice text for layout testing only.',
                'follow_up_date' => $optionalMissing ? null : $completedAt->modify('+14 days'),
                'prescriptions' => $prescriptions,
            ];
        }
    }
} else {
    $id = $_GET['id'] ?? null;
    if (!is_string($id) || !PatientService::isConsultationId($id)) {
        http_response_code(400);
        $emptyTitle = 'Invalid or missing consultation reference';
        $emptyMessage = 'Open the consultation from Consultation History.';
    } else {
        try {
            $patientService = new PatientService($account);
            $patientService->prefetch(['profile', 'unread_count', 'consultation_history']);
            $published = $patientService->getPublishedConsultation($id);
            if ($published === null) {
                http_response_code(404);
            } else {
                $consultation = $published['consultation'];
                $summary = $published['summary'];
            }
        } catch (Exception $error) {
            error_log('[patient_consultations] Unable to load consultation details.');
            http_response_code(503);
            $loadError = true;
            $emptyTitle = 'Consultation details unavailable';
            $emptyMessage = 'Unable to load consultation details. Please try again later.';
        }
    }
}

$backUrl = $historyUrl . ($previewState === null ? '' : '?ui_preview=mixed');

ob_start();
?>
<div class="patient-dashboard">
    <div class="doctor-detail-navigation">
        <a href="<?= dashboardEscape($backUrl) ?>" class="doctor-back-link">
            <i data-lucide="arrow-left" aria-hidden="true"></i>
            Back to Consultations
        </a>
    </div>

    <?php if ($previewState !== null): ?>
        <section class="appointment-detail-action-panel" aria-labelledby="consultation-details-preview-title">
            <div>
                <h2 id="consultation-details-preview-title">Development preview</h2>
                <p>Fictional records for layout testing. The sample prescriptions are not medical advice.</p>
            </div>
            <nav class="appointment-detail-action-buttons" aria-label="Consultation details preview states">
                <?php foreach ($previewStates as $state => $label): ?>
                    <a href="<?= dashboardEscape($detailsUrl . '?ui_preview=' . rawurlencode($state)) ?>"
                       class="ui-btn ui-btn--<?= $state === $previewState ? 'primary' : 'outline' ?> ui-btn--small ui-btn--rounded-md"
                       <?= $state === $previewState ? 'aria-current="page"' : '' ?>><?= dashboardEscape($label) ?></a>
                <?php endforeach; ?>
                <a href="<?= dashboardEscape($detailsUrl) ?>" class="ui-btn ui-btn--outline ui-btn--small ui-btn--rounded-md">Exit preview</a>
            </nav>
        </section>
    <?php endif; ?>

    <?php if ($consultation === null): ?>
        <div class="appointment-empty" <?= $loadError ? 'role="alert"' : '' ?>>
            <i data-lucide="clipboard-list" aria-hidden="true"></i>
            <h2><?= dashboardEscape($emptyTitle) ?></h2>
            <p><?= dashboardEscape($emptyMessage) ?></p>
            <?php if ($previewState === 'error'): ?>
                <a href="<?= dashboardEscape($detailsUrl . '?ui_preview=error') ?>"
                   class="ui-btn ui-btn--outline ui-btn--medium ui-btn--rounded-md">Reload preview</a>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <section class="appointment-detail-hero">
            <div class="appointment-detail-identity">
                <div class="appointment-doctor-icon"><i data-lucide="clipboard-list" aria-hidden="true"></i></div>
                <div>
                    <p class="appointment-detail-label">Consultation Reference</p>
                    <h2><?= dashboardEscape($consultation['consultation_code']) ?></h2>
                </div>
            </div>
            <span class="appointment-status appointment-status--completed">Completed</span>
        </section>

        <section class="appointment-panel" aria-labelledby="consultation-dates-title">
            <div class="appointment-panel-header">
                <h2 id="consultation-dates-title">Consultation Dates</h2>
                <p>Times are shown in Asia/Colombo.</p>
            </div>
            <div class="appointment-detail-grid">
                <?php foreach ([
                    'Completed' => $consultation['completed_at'],
                    'Summary published' => $summary['published_at'] ?? null,
                ] as $label => $timestamp): ?>
                    <div class="appointment-detail">
                        <i data-lucide="calendar-clock" aria-hidden="true"></i>
                        <div>
                            <span><?= dashboardEscape($label) ?></span>
                            <strong><?php if ($timestamp === null): ?>Unavailable<?php else: ?>
                                <time datetime="<?= dashboardEscape($timestamp->format(DATE_ATOM)) ?>"><?= dashboardEscape($timestamp->format('d M Y, g:i A')) ?></time>
                            <?php endif; ?></strong>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="appointment-panel" aria-labelledby="published-summary-title">
            <div class="appointment-panel-header">
                <h2 id="published-summary-title">Published Consultation Summary</h2>
                <?php if ($summary !== null): ?><p>Published version <?= (int) $summary['version'] ?></p><?php endif; ?>
            </div>
            <?php if ($summary === null): ?>
                <div class="appointment-empty">
                    <h3>Published summary unavailable</h3>
                    <p>A published summary could not be displayed for this consultation.</p>
                </div>
            <?php else: ?>
                <?php foreach ([
                    'Consultation summary' => $summary['patient_summary'],
                    'Medical advice' => $summary['medical_advice'],
                    'Follow-up date' => $summary['follow_up_date']?->format('d M Y'),
                ] as $label => $value): ?>
                    <div class="appointment-reason-box">
                        <div>
                            <h3 class="type-card"><?= dashboardEscape($label) ?></h3>
                            <p><?= nl2br(dashboardEscape(trim($value ?? '') ?: 'Not provided.')) ?></p>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>

        <section class="appointment-panel" aria-labelledby="prescription-title">
            <div class="appointment-panel-header"><h2 id="prescription-title">Prescription Information</h2></div>
            <?php if (empty($summary['prescriptions'])): ?>
                <div class="appointment-empty">
                    <h3><?= $summary === null ? 'Prescription information unavailable' : 'No prescriptions listed' ?></h3>
                    <p><?= $summary === null ? 'Prescription information requires a published summary.' : 'This published summary does not list any medications.' ?></p>
                </div>
            <?php else: ?>
                <div class="appointment-list">
                    <?php foreach ($summary['prescriptions'] as $medication): ?>
                        <article class="appointment-card">
                            <h3 class="type-card"><?= dashboardEscape($medication['medicine_name']) ?></h3>
                            <div class="appointment-detail-grid">
                                <?php foreach ([
                                    'Dosage' => $medication['dosage'],
                                    'Frequency' => $medication['frequency'],
                                    'Duration' => $medication['duration'],
                                    'Administration instructions' => $medication['instructions'],
                                ] as $label => $value): ?>
                                    <div class="appointment-detail">
                                        <div>
                                            <span><?= dashboardEscape($label) ?></span>
                                            <strong><?= nl2br(dashboardEscape(trim($value ?? '') ?: 'Not provided.')) ?></strong>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</div>
<?php $content = ob_get_clean(); ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Consultation Details | Healthcare Clinic</title>
    <link rel="stylesheet" href="/assets/css/theme.css">
    <link rel="stylesheet" href="/assets/css/components.css">
    <link rel="stylesheet" href="/assets/css/layout.css">
    <link rel="stylesheet" href="/assets/css/patient.css">
    <script defer src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js"></script>
    <script defer src="/assets/js/layout.js"></script>
</head>
<body>
<?= renderPatientLayout($account, [
    'activePage' => 'consultations',
    'pageTitle' => 'Consultation Details',
    'pageDescription' => 'Published consultation summary and prescription information.',
    'breadcrumbs' => [
        ['label' => 'Patient Portal', 'url' => '/patient/index.php'],
        ['label' => 'Consultations', 'url' => $backUrl],
        ['label' => 'Consultation Details'],
    ],
    'content' => $content,
], null, $patientService ?? null) ?>
<script>
document.addEventListener('DOMContentLoaded', () => window.lucide?.createIcons());
</script>
</body>
</html>
