<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth-guard.php';
require_once __DIR__ . '/../../app/services/patient-service.php';
require_once __DIR__ . '/../../app/views/patient/shell.php';
require_once __DIR__ . '/../../app/components/ui/stat-card.php';
require_once __DIR__ . '/../../app/components/ui/card.php';
require_once __DIR__ . '/../../app/components/ui/button.php';

// Allow only authenticated patients.
$account = requireAccount('patient');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && session_status() === PHP_SESSION_ACTIVE && empty($_SESSION['patient_ui_flash'])) {
    AuthService::csrf();
    session_write_close();
}

// Default patient information.
$patientName = 'Patient';
$patientProfile = null;
$patientService = null;
$profileError = '';

$dashboardBundle = null;

try {
    $patientService = new PatientService($account);
    $dashboardBundle = $patientService->loadDashboardBundle(5);
    $patientProfile = $dashboardBundle['profile'];

    if ($patientProfile === null) {
        $profileError = 'No patient profile is linked to your account. Please contact the clinic.';
    } else {
        $patientName = trim($patientProfile['full_name']) ?: $patientName;
    }
} catch (RuntimeException $error) {
    http_response_code(503);
    error_log('[patient_dashboard] Unable to load patient profile.');
    $profileError = 'Unable to load your patient profile. Please try again later.';
}

$timezone = new DateTimeZone('Asia/Colombo');
$now = new DateTimeImmutable('now', $timezone);
$statusLabels = [
    'pending' => 'Pending',
    'confirmed' => 'Confirmed',
    'in_progress' => 'In Progress',
    'completed' => 'Completed',
    'cancelled' => 'Cancelled',
    'no_show' => 'No Show',
];

$upcoming = [];
$previous = [];
$upcomingAppointments = null;
$completedAppointments = null;
$appointmentError = $profileError !== '' ? 'Your patient profile is unavailable.' : '';

if ($patientProfile !== null) {
    try {
        $completed = 0;
        $bundleAppointments = $dashboardBundle['appointments'] ?? $patientService->getAppointmentHistory();
        foreach ($bundleAppointments as $record) {
            $status = $record['status'];
            if ($status === 'completed') {
                $completed++;
            }

            $start = (new DateTimeImmutable($record['appointment_start']))->setTimezone($timezone);
            $isUpcoming = $start > $now && in_array($status, ['pending', 'confirmed'], true);
            if ($start > $now && !$isUpcoming && $status !== 'cancelled') {
                continue;
            }

            $end = (new DateTimeImmutable($record['appointment_end']))->setTimezone($timezone);
            $appointment = [
                'reference' => $record['appointment_code'],
                'doctor' => $record['doctor_name'] ?? 'Doctor unavailable',
                'service' => $record['service_name'] ?? 'Service unavailable',
                'clinic' => $record['clinic_name'] ?? 'Clinic unavailable',
                'date' => $start->format('d M Y'),
                'time' => $start->format('g:i A') . ' – '
                    . $end->format($start->format('Y-m-d') === $end->format('Y-m-d') ? 'g:i A' : 'd M Y, g:i A'),
                'start' => $start,
                'status' => $status,
            ];

            if ($isUpcoming) {
                $upcoming[] = $appointment;
            } else {
                $appointment['activity'] = $status === 'cancelled' && isset($record['cancelled_at'])
                    ? new DateTimeImmutable($record['cancelled_at'])
                    : min($start, $now);
                $previous[] = $appointment;
            }
        }

        usort($upcoming, static fn(array $a, array $b): int => $a['start'] <=> $b['start']);
        usort($previous, static fn(array $a, array $b): int => $b['activity'] <=> $a['activity']);
        $upcomingAppointments = count($upcoming);
        $completedAppointments = $completed;
    } catch (Exception $error) {
        http_response_code(503);
        error_log('[patient_dashboard] Unable to load appointment history.');
        $appointmentError = 'Unable to load your appointments. Please try again later.';
        $upcoming = [];
        $previous = [];
    }
}

$notifications = null;
$unreadNotifications = null;
$services = null;

if ($patientService !== null) {
    try {
        $notifications = $dashboardBundle['notifications'] ?? $patientService->getNotifications();
        foreach ($notifications as &$notification) {
            $notification['local_time'] = (new DateTimeImmutable($notification['created_at']))
                ->setTimezone($timezone)->format('d M Y, g:i A');
        }
        unset($notification);
    } catch (Exception $error) {
        http_response_code(503);
        error_log('[patient_dashboard] Unable to load recent notifications.');
        $notifications = null;
    }

    try {
        $unreadNotifications = $dashboardBundle['unread_count'] ?? $patientService->getUnreadNotificationCount();
    } catch (RuntimeException $error) {
        http_response_code(503);
        error_log('[patient_dashboard] Unable to load the unread notification count.');
    }

    try {
        $services = $dashboardBundle['services'] ?? $patientService->getEligibleClinicServices();
    } catch (RuntimeException $error) {
        http_response_code(503);
        error_log('[patient_dashboard] Unable to load healthcare services.');
    }
}

ob_start();
?>

<div class="patient-dashboard patient-home">

    <!-- Patient profile error message -->
    <?php if ($profileError !== ''): ?>

        <?php ob_start(); ?>

        <div role="alert">

            <h3>Patient Profile Notice</h3>

            <p>
                <?= dashboardEscape($profileError) ?>
            </p>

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

    <?php endif; ?>

    <!-- Dashboard summary cards -->
    <div class="dashboard-grid">

        <?= renderStatCard([
            'label' => 'Upcoming Appointments',
            'value' => $upcomingAppointments ?? 'Unavailable',
            'icon' => 'calendar',
            'href' => '/patient/appointments.php',
        ]) ?>

        <?= renderStatCard([
            'label' => 'Completed Appointments',
            'value' => $completedAppointments ?? 'Unavailable',
            'icon' => 'calendar-check',
            'href' => '/patient/appointments.php?status=completed',
        ]) ?>

        <?= renderStatCard([
            'label' => 'Unread Notifications',
            'value' => $unreadNotifications ?? 'Unavailable',
            'icon' => 'bell',
            'href' => '/patient/notifications.php?filter=unread',
        ]) ?>

    </div>

    <!-- Quick actions -->
    <section class="patient-quick-actions">

        <div>

            <h2>Quick Actions</h2>

            <p>
                Choose a doctor to book an appointment, or open another area of your patient portal.
            </p>

        </div>

        <div class="patient-action-buttons">

            <a
                href="/patient/doctors.php"
                class="ui-btn ui-btn--outline ui-btn--medium ui-btn--rounded-md ui-btn--hover"
            >
                <span class="ui-btn__text">
                    Find Doctors
                </span>
            </a>

            <a
                href="/patient/doctors.php"
                class="ui-btn ui-btn--primary ui-btn--medium ui-btn--rounded-md ui-btn--hover"
            >
                <span class="ui-btn__text">
                    Book Appointment
                </span>
            </a>

            <?php foreach ([
                '/patient/appointments.php' => 'My Appointments',
                '/patient/notifications.php' => 'Notifications',
                '/patient/consultations.php' => 'Consultations',
                '/patient/profile.php' => 'My Profile',
            ] as $url => $label): ?>
                <a href="<?= dashboardEscape($url) ?>" class="ui-btn ui-btn--outline ui-btn--medium ui-btn--rounded-md ui-btn--hover">
                    <span class="ui-btn__text"><?= dashboardEscape($label) ?></span>
                </a>
            <?php endforeach; ?>

        </div>

    </section>

    <?php foreach ([
        ['Upcoming Appointments', $upcoming, 'You have no upcoming appointments.'],
        ['Recent Appointments', array_slice($previous, 0, 5), 'You have no previous appointments.'],
    ] as [$heading, $rows, $emptyMessage]): ?>
        <?php ob_start(); ?>

        <div class="patient-section-header">
            <h2><?= dashboardEscape($heading) ?></h2>
            <a href="/patient/appointments.php" class="ui-btn ui-btn--outline ui-btn--small ui-btn--rounded-md">
                All Appointments
            </a>
        </div>

        <?php if ($rows === []): ?>
            <div class="appointment-empty" <?= $appointmentError !== '' ? 'role="alert"' : '' ?>>
                <p><?= dashboardEscape($appointmentError ?: $emptyMessage) ?></p>
            </div>
        <?php else: ?>
        <div class="patient-table-wrapper" role="region" aria-label="<?= dashboardEscape($heading) ?>" tabindex="0">
            <table class="patient-table" role="table">
                <thead>
                    <tr>
                        <th scope="col">Reference</th>
                        <th scope="col">Doctor</th>
                        <th scope="col">Healthcare Service</th>
                        <th scope="col">Clinic</th>
                        <th scope="col">Date</th>
                        <th scope="col">Time</th>
                        <th scope="col">Status</th>
                        <th scope="col">Details</th>
                    </tr>
                </thead>
                <tbody role="rowgroup">
                    <?php foreach ($rows as $appointment): ?>
                        <tr role="row">
                            <td role="cell" data-label="Reference"><?= dashboardEscape($appointment['reference']) ?></td>
                            <td role="cell" data-label="Doctor"><?= dashboardEscape($appointment['doctor']) ?></td>
                            <td role="cell" data-label="Healthcare service"><?= dashboardEscape($appointment['service']) ?></td>
                            <td role="cell" data-label="Clinic"><?= dashboardEscape($appointment['clinic']) ?></td>
                            <td role="cell" data-label="Date"><?= dashboardEscape($appointment['date']) ?></td>
                            <td role="cell" data-label="Time"><?= dashboardEscape($appointment['time']) ?></td>
                            <td role="cell" data-label="Status">
                                <span class="appointment-status appointment-status--<?= dashboardEscape($appointment['status']) ?>">
                                    <?= dashboardEscape($statusLabels[$appointment['status']] ?? 'Status unavailable') ?>
                                </span>
                            </td>
                            <td role="cell" data-label="Details">
                                <a href="/patient/appointment-details.php?reference=<?= dashboardEscape(rawurlencode($appointment['reference'])) ?>"
                                   aria-label="<?= dashboardEscape('View details for ' . $appointment['reference']) ?>"
                                   class="ui-btn ui-btn--outline ui-btn--small ui-btn--rounded-md">
                                    <span class="ui-btn__text">View Details</span>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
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

    <div class="patient-bottom-grid">

        <!-- Recent notifications -->
        <?php ob_start(); ?>

        <div class="patient-section-header">

            <h2>Recent Notifications</h2>

            <a href="/patient/notifications.php" class="ui-btn ui-btn--outline ui-btn--small ui-btn--rounded-md">
                View Notifications
            </a>

        </div>

        <?php if ($notifications === null): ?>
            <p>Unable to load recent notifications. Please try again later.</p>
        <?php elseif ($notifications === []): ?>
            <p>You have no notifications yet.</p>
        <?php endif; ?>

        <?php foreach ($notifications ?? [] as $notification): ?>
            <div class="patient-list-item">
                <div class="patient-list-icon">
                    <i data-lucide="bell"></i>
                </div>
                <div>
                    <h3><?= dashboardEscape($notification['title']) ?></h3>
                    <p><?= dashboardEscape($notification['message']) ?></p>
                    <p>
                        <?= dashboardEscape($notification['local_time']) ?> ·
                        <?= $notification['is_read'] ? 'Read' : 'Unread' ?>
                    </p>
                </div>
            </div>
        <?php endforeach; ?>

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

        <!-- Healthcare services -->
        <?php ob_start(); ?>

        <div class="patient-section-header">

            <h2>Healthcare Services</h2>

            <a href="/patient/services.php">View All Services</a>

        </div>

        <?php if ($services === null): ?>
            <p>Unable to load healthcare services. Please try again later.</p>
        <?php elseif ($services === []): ?>
            <p>No eligible healthcare services are listed.</p>
        <?php endif; ?>

        <?php foreach ($services ?? [] as $service): ?>
            <a class="patient-list-item patient-list-item--link"
               href="/patient/doctors.php?<?= dashboardEscape(http_build_query([
                   'service' => (string) ($service['service_name'] ?? ''),
                   'clinic' => (string) ($service['clinic_name'] ?? ''),
               ])) ?>">
                <div class="patient-list-icon">
                    <i data-lucide="stethoscope"></i>
                </div>
                <div>
                    <h3><?= dashboardEscape($service['service_name']) ?></h3>
                    <p><?= dashboardEscape($service['clinic_name']) ?></p>
                </div>
            </a>
        <?php endforeach; ?>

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

</div>

<?php
$content = ob_get_clean();
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1"
    >

    <title>Patient Dashboard | Healthcare Clinic</title>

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

    'activePage' => 'dashboard',

    'pageTitle' => 'Patient Dashboard',

    'pageDescription' =>
        'Welcome back, ' . $patientName .
        '! Manage your healthcare appointments.',

    'breadcrumbs' => [
        ['label' => 'Patient Portal'],
        ['label' => 'Dashboard'],
    ],

    'unreadNotifications' => $unreadNotifications,
    'content' => $content,

], $patientName, $patientService ?? null) ?>

<script>

    document.addEventListener('DOMContentLoaded', () => {
        window.lucide?.createIcons();
    });

</script>

</body>

</html>
