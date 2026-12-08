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
$consultation = null;
$summary = null;
$appointmentContext = null;
$emptyTitle = 'Consultation unavailable';
$emptyMessage = 'This consultation could not be opened. Return to Consultation History.';
$loadError = false;

$id = $_GET['id'] ?? null;
if (!is_string($id) || !PatientService::isConsultationId($id)) {
    http_response_code(400);
    $emptyTitle = 'Invalid or missing consultation reference';
    $emptyMessage = 'Open the consultation from Consultation History.';
} else {
    try {
        $patientService = new PatientService($account);
        $consultationBundle = $patientService->loadConsultationDetailBundle($id);
        $published = $consultationBundle['published'];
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

if ($consultation !== null) {
    try {
        $appointmentId = $consultation['appointment_id']
            ?? $patientService->findPublishedConsultationAppointmentId($consultation['consultation_id']);
        if ($appointmentId !== null) {
            $appointments = $patientService->loadAppointmentsBundle();
            foreach ($appointments['appointments'] as $appointment) {
                if (($appointment['id'] ?? null) === $appointmentId) {
                    $appointmentContext = $appointment;
                    break;
                }
            }
        }
    } catch (RuntimeException $error) {
        error_log('[patient_consultations] Unable to load owned appointment context.');
    }
}

$backUrl = $historyUrl;

ob_start();
?>
<div class="patient-dashboard">
    <div class="doctor-detail-navigation">
        <a href="<?= dashboardEscape($backUrl) ?>" class="doctor-back-link">
            <i data-lucide="arrow-left" aria-hidden="true"></i>
            Back to Consultations
        </a>
    </div>


    <?php if ($consultation === null): ?>
        <div class="appointment-empty" <?= $loadError ? 'role="alert"' : '' ?>>
            <i data-lucide="clipboard-list" aria-hidden="true"></i>
            <h2><?= dashboardEscape($emptyTitle) ?></h2>
            <p><?= dashboardEscape($emptyMessage) ?></p>
            <?php if ($loadError): ?>
                <a href="<?= dashboardEscape($detailsUrl . '?' . http_build_query(['id' => $id])) ?>"
                   class="ui-btn ui-btn--outline ui-btn--medium ui-btn--rounded-md">Try Again</a>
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

        <?php if ($appointmentContext !== null): ?>
            <section class="appointment-panel" aria-labelledby="consultation-appointment-title">
                <div class="appointment-panel-header"><h2 id="consultation-appointment-title">Appointment Information</h2></div>
                <div class="appointment-detail-grid">
                    <?php foreach ([
                        'appointment_code' => 'Appointment reference',
                        'doctor_name' => 'Doctor',
                        'clinic_name' => 'Clinic',
                        'service_name' => 'Healthcare service',
                    ] as $field => $label): ?>
                        <?php if (is_string($appointmentContext[$field] ?? null) && trim($appointmentContext[$field]) !== ''): ?>
                            <div class="appointment-detail"><div>
                                <span><?= dashboardEscape($label) ?></span>
                                <strong><?= dashboardEscape($appointmentContext[$field]) ?></strong>
                            </div></div>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
                <?php if (PatientService::isAppointmentReference($appointmentContext['appointment_code'] ?? '')): ?>
                    <a class="ui-btn ui-btn--outline ui-btn--medium ui-btn--rounded-md"
                       href="/patient/appointment-details.php?reference=<?= dashboardEscape(rawurlencode($appointmentContext['appointment_code'])) ?>">View Appointment Details</a>
                <?php endif; ?>
            </section>
        <?php endif; ?>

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
