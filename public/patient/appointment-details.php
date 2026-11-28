<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth-guard.php';
require_once __DIR__ . '/../../app/services/patient-service.php';
require_once __DIR__ . '/../../app/components/layout/dashboard-layout.php';
require_once __DIR__ . '/../../app/components/ui/card.php';
require_once __DIR__ . '/../../app/components/ui/button.php';

$account = requireAccount('patient');

$input = $_GET['reference'] ?? null;
$reference = is_string($input) ? trim($input) : '';
$appointment = null;
$patientName = 'Patient';
$pageTitle = 'Appointment Details';
$pageDescription = 'View your appointment information and consultation details.';

$previewStates = [
    'none' => 'No proposal',
    'pending' => 'Pending proposal',
    'expired' => 'Expired proposal',
    'unavailable' => 'Unavailable proposal',
    'accepted' => 'Accepted',
    'declined' => 'Declined',
    'error' => 'Response error',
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

if ($previewState !== null) {
    $pageTitle = 'Appointment Details UI Preview';
    $pageDescription = 'Development preview with sample scheduling data. Responses cannot be submitted.';
} elseif ($input === null || (is_string($input) && $reference === '')) {
    http_response_code(400);
    $pageTitle = 'Appointment reference required';
    $pageDescription = 'Open an appointment from My Appointments to view its details.';
} elseif (!PatientService::isAppointmentReference($reference)) {
    http_response_code(400);
    $pageTitle = 'Invalid appointment reference';
    $pageDescription = 'Select an appointment from My Appointments and try again.';
} else {
    try {
        $appointment = (new PatientService($account))->getAppointmentDetails($reference);

        if ($appointment === null) {
            http_response_code(404);
            $pageTitle = 'Appointment not found';
            $pageDescription = 'The requested appointment is unavailable.';
        } else {
            $timezone = new DateTimeZone('Asia/Colombo');
            $start = (new DateTimeImmutable($appointment['appointment_start']))->setTimezone($timezone);
            $end = (new DateTimeImmutable($appointment['appointment_end']))->setTimezone($timezone);
            $bookedAt = (new DateTimeImmutable($appointment['created_at']))->setTimezone($timezone);

            $patientName = $appointment['patient_name'];
            $status = $appointment['status'];
            $statusLabel = match ($status) {
                'pending' => 'Pending',
                'confirmed' => 'Confirmed',
                'in_progress' => 'In Progress',
                'completed' => 'Completed',
                'cancelled' => 'Cancelled',
                'no_show' => 'No Show',
                default => 'Status unavailable',
            };
            $visitReason = trim($appointment['booking_reason'] ?? '');

            $informationCards = [
                'Doctor Information' => [
                    ['stethoscope', 'Doctor Name', $appointment['doctor_name'] ?? 'Unavailable'],
                    ['map-pin', 'Clinic', $appointment['clinic_name'] ?? 'Unavailable'],
                    ['heart-pulse', 'Healthcare Service', $appointment['service_name'] ?? 'Unavailable'],
                ],
                'Appointment Information' => [
                    ['user-round', 'Patient Name', $patientName],
                    ['calendar-days', 'Appointment Date', $start->format('d M Y')],
                    ['clock', 'Start Time', $start->format('g:i A')],
                    ['clock', 'End Time', $end->format(
                        $start->format('Y-m-d') === $end->format('Y-m-d') ? 'g:i A' : 'd M Y, g:i A'
                    )],
                    ['calendar-plus', 'Booked On', $bookedAt->format('d M Y, g:i A')],
                ],
            ];
        }
    } catch (Exception $error) {
        error_log('[patient_appointment_details] Unable to load appointment details.');
        http_response_code(503);
        $appointment = null;
        $pageTitle = 'Appointment details unavailable';
        $pageDescription = 'Unable to load your appointment details. Please try again.';
    }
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
                'icon' => 'calendar-days',
                'url' => '/patient/appointments.php',
            ],
        ],
    ],
];


ob_start();
?>

<div class="patient-dashboard">

    <div class="doctor-detail-navigation">
        <a href="/patient/appointments.php" class="doctor-back-link">
            <i data-lucide="arrow-left"></i>
            Back to My Appointments
        </a>
    </div>

    <?php if ($previewState !== null): ?>

        <section class="appointment-detail-action-panel" aria-labelledby="reschedule-preview-title">
            <div>
                <h2 id="reschedule-preview-title">Development preview</h2>
                <p>Sample appointments and outcomes for layout testing. Nothing is saved to an appointment.</p>
            </div>

            <nav class="appointment-detail-action-buttons" aria-label="Preview states">
                <?php foreach ($previewStates as $state => $label): ?>
                    <a href="?ui_preview=<?= dashboardEscape(rawurlencode($state)) ?>"
                       class="ui-btn ui-btn--<?= $state === $previewState ? 'primary' : 'outline' ?> ui-btn--small ui-btn--rounded-md"
                       <?= $state === $previewState ? 'aria-current="page"' : '' ?>>
                        <?= dashboardEscape($label) ?>
                    </a>
                <?php endforeach; ?>
            </nav>
        </section>

        <section class="appointment-detail-action-panel" aria-labelledby="reschedule-title">
            <div>
                <h2 id="reschedule-title">Doctor-proposed reschedule</h2>
                <?php if ($previewState === 'pending'): ?>
                    <p>Your doctor has proposed a new appointment time. Review both times before responding.</p>
                <?php endif; ?>
            </div>

            <?php if (in_array($previewState, ['pending', 'expired', 'error'], true)): ?>
                <div class="appointment-detail-grid">
                    <div class="appointment-reason-box reschedule-slot">
                        <div>
                            <h3>Current appointment</h3>
                            <p>18 Jun 2030 · 9:00 AM–9:30 AM</p>
                        </div>
                    </div>
                    <div class="appointment-reason-box reschedule-slot">
                        <div>
                            <h3>Proposed appointment</h3>
                            <p>19 Jun 2030 · 11:00 AM–11:30 AM</p>
                        </div>
                    </div>
                </div>
                <p><strong><?= $previewState === 'expired' ? 'Proposal expired' : 'Proposal expires' ?></strong>
                    17 Jun 2030 at 3:00 PM (Asia/Colombo)</p>
            <?php endif; ?>

            <?php if ($previewState === 'pending' || $previewState === 'error'): ?>
                <?php if ($previewState === 'error'): ?>
                    <div class="reschedule-feedback reschedule-feedback--error" role="alert">
                        <strong>Response could not be saved</strong>
                        <p>Review the proposal and try again if it is still available.</p>
                    </div>
                <?php endif; ?>

                <div class="appointment-detail-action-buttons">
                    <button type="button" class="ui-btn ui-btn--outline ui-btn--medium ui-btn--rounded-md ui-btn--hover"
                            data-reschedule-dialog="reschedule-decline">
                        <span class="ui-btn__text">Decline Reschedule</span>
                    </button>
                    <button type="button" class="ui-btn ui-btn--primary ui-btn--medium ui-btn--rounded-md ui-btn--hover"
                            data-reschedule-dialog="reschedule-accept">
                        <span class="ui-btn__text">Accept Reschedule</span>
                    </button>
                </div>

                <?php foreach ([
                    'decline' => ['Decline the proposed time?', 'Your current appointment time would be kept.', 'Confirm Decline'],
                    'accept' => ['Accept the proposed time?', 'Your appointment would move to 19 Jun 2030 at 11:00 AM (Asia/Colombo).', 'Confirm Acceptance'],
                ] as $decision => [$title, $description, $buttonLabel]): ?>
                    <dialog class="reschedule-dialog" id="reschedule-<?= dashboardEscape($decision) ?>"
                            aria-labelledby="reschedule-<?= dashboardEscape($decision) ?>-title">
                        <form method="dialog">
                            <h2 id="reschedule-<?= dashboardEscape($decision) ?>-title"><?= dashboardEscape($title) ?></h2>
                            <p><?= dashboardEscape($description) ?></p>
                            <p>Development preview. Submitting a response is unavailable.</p>
                            <div class="appointment-detail-action-buttons">
                                <button type="submit" class="ui-btn ui-btn--outline ui-btn--medium ui-btn--rounded-md" autofocus>
                                    <span class="ui-btn__text">Back</span>
                                </button>
                                <?= renderButton([
                                    'text' => $buttonLabel,
                                    'variant' => $decision === 'accept' ? 'primary' : 'outline',
                                    'disabled' => true,
                                ]) ?>
                            </div>
                        </form>
                    </dialog>
                <?php endforeach; ?>

            <?php elseif ($previewState === 'accepted' || $previewState === 'declined'): ?>
                <div class="reschedule-feedback reschedule-feedback--success" role="status">
                    <strong><?= $previewState === 'accepted' ? 'Reschedule accepted' : 'Reschedule declined' ?></strong>
                    <p><?= $previewState === 'accepted'
                        ? 'Your new appointment is 19 Jun 2030 at 11:00 AM (Asia/Colombo).'
                        : 'Your appointment remains on 18 Jun 2030 at 9:00 AM (Asia/Colombo).' ?></p>
                </div>

            <?php else: ?>
                <p><?= match ($previewState) {
                    'expired' => 'This proposal has expired. Your current appointment time remains unchanged.',
                    'unavailable' => 'This proposal is no longer available for a response. Check your appointment details for the current time.',
                    default => 'There is no reschedule proposal for this appointment.',
                } ?></p>
            <?php endif; ?>
        </section>

        <section class="appointment-detail-action-panel" aria-labelledby="preview-doctor-title">
            <div>
                <h2 id="preview-doctor-title">Doctor Information</h2>
                <p><?= $previewState === 'unavailable'
                    ? 'The doctor profile is unavailable for this sample appointment.'
                    : 'The profile action is shown for layout review. Live doctor linking is pending.' ?></p>
            </div>
            <div class="appointment-detail-action-buttons">
                <?= renderButton(['text' => 'View Doctor Profile', 'variant' => 'outline', 'disabled' => true]) ?>
            </div>
        </section>

    <?php elseif ($appointment === null): ?>

        <div class="appointment-empty" role="alert">
            <i data-lucide="calendar-x"></i>
            <h3><?= dashboardEscape($pageTitle) ?></h3>
            <p><?= dashboardEscape($pageDescription) ?></p>

            <a href="/patient/appointments.php"
               class="ui-btn ui-btn--primary ui-btn--medium ui-btn--rounded-md">
                <span class="ui-btn__text">My Appointments</span>
            </a>
        </div>

    <?php else: ?>

        <section class="appointment-detail-hero">
            <div class="appointment-detail-identity">
                <div class="appointment-doctor-icon">
                    <i data-lucide="calendar-check"></i>
                </div>
                <div>
                    <p class="appointment-detail-label">Appointment Reference</p>
                    <h2><?= dashboardEscape($appointment['appointment_code']) ?></h2>
                </div>
            </div>

            <span class="appointment-status appointment-status--<?= dashboardEscape($status) ?>">
                <?= dashboardEscape($statusLabel) ?>
            </span>
        </section>

        <div class="appointment-detail-grid">
            <?php foreach ($informationCards as $heading => $fields): ?>
                <?php ob_start(); ?>

                <div class="patient-section-header">
                    <h2><?= dashboardEscape($heading) ?></h2>
                </div>

                <div class="appointment-detail-info-list">
                    <?php foreach ($fields as [$icon, $label, $value]): ?>
                        <div class="appointment-detail-info-item">
                            <div class="patient-list-icon">
                                <i data-lucide="<?= dashboardEscape($icon) ?>"></i>
                            </div>
                            <div>
                                <span><?= dashboardEscape($label) ?></span>
                                <strong><?= dashboardEscape($value) ?></strong>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <?php if ($heading === 'Doctor Information'): ?>
                    <div class="appointment-detail-card-footer">
                        <?= renderButton([
                            'text' => 'View Doctor Profile',
                            'variant' => 'outline',
                            'disabled' => true,
                        ]) ?>
                        <p class="reschedule-profile-note">The doctor profile link is unavailable for this appointment.</p>
                    </div>
                <?php endif; ?>

                <?= renderCard([
                    'content' => ob_get_clean(),
                    'padding' => 'medium',
                    'rounded' => 'xl',
                    'shadow' => 'md',
                    'glow' => false,
                    'hover' => false,
                ]) ?>
            <?php endforeach; ?>
        </div>

        <?php ob_start(); ?>

        <div class="patient-section-header">
            <h2>Reason for Visit</h2>
        </div>

        <div class="appointment-reason-box">
            <div class="patient-list-icon">
                <i data-lucide="clipboard-list"></i>
            </div>
            <p><?= dashboardEscape($visitReason === '' ? 'Not provided.' : $visitReason) ?></p>
        </div>

        <?= renderCard([
            'content' => ob_get_clean(),
            'padding' => 'medium',
            'rounded' => 'xl',
            'shadow' => 'md',
            'glow' => false,
            'hover' => false,
        ]) ?>

        <section class="appointment-detail-action-panel">
            <div>
                <h2>Appointment Actions</h2>
                <p>Online cancellation is currently unavailable.</p>
            </div>

            <div class="appointment-detail-action-buttons">
                <a href="/patient/appointments.php"
                   class="ui-btn ui-btn--outline ui-btn--medium ui-btn--rounded-md">
                    <i data-lucide="arrow-left"></i>
                    <span class="ui-btn__text">My Appointments</span>
                </a>

                <?= renderButton([
                    'text' => 'Cancel Appointment',
                    'variant' => 'danger',
                    'disabled' => true,
                ]) ?>
            </div>
        </section>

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

    'activePage' => 'appointments',

    'pageTitle' => $pageTitle,

    'pageDescription' => $pageDescription,

    'breadcrumbs' => [
        ['label' => 'Patient Portal'],
        ['label' => 'My Appointments'],
        ['label' => 'Appointment Details'],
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

    document.querySelectorAll('[data-reschedule-dialog]').forEach((button) => {
        button.addEventListener('click', () => {
            document.getElementById(button.dataset.rescheduleDialog)?.showModal();
        });
    });
});
</script>

</body>

</html>
