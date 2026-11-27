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

if ($input === null || (is_string($input) && $reference === '')) {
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

    <?php if ($appointment === null): ?>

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
});
</script>

</body>

</html>
