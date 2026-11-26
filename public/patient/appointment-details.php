<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth-guard.php';
require_once __DIR__ . '/../../app/components/layout/dashboard-layout.php';
require_once __DIR__ . '/../../app/components/ui/card.php';
require_once __DIR__ . '/../../app/components/ui/button.php';

// Allow only authenticated patients.
$account = requireAccount('patient');

// Load temporary appointment information.
$appointments = require __DIR__ . '/../../app/data/patient-appointments.php';

// Get the appointment reference from the URL.
$reference = is_string($_GET['reference'] ?? null)
    ? trim($_GET['reference'])
    : '';

$selectedAppointment = null;

// Find the selected appointment.
if (preg_match('/^APT-[0-9]+$/', $reference)) {

    foreach ($appointments as $appointment) {

        if ($appointment['reference'] === $reference) {

            $selectedAppointment = $appointment;

            break;
        }
    }
}

// Set default page information.
$pageTitle = 'Appointment Details';

$pageDescription =
    'View your appointment information and consultation details.';

// Handle invalid appointment references.
if ($selectedAppointment === null) {

    http_response_code(404);

    $pageTitle = 'Appointment Not Found';

    $pageDescription =
        'The requested appointment is unavailable.';
}

// Check whether cancellation preview is available.
$canCancel = false;

if ($selectedAppointment !== null) {

    $timezone = new DateTimeZone('Asia/Colombo');

    $appointmentDateTime = DateTimeImmutable::createFromFormat(
        '!d M Y h:i A',
        $selectedAppointment['date'] . ' ' .
        $selectedAppointment['time'],
        $timezone
    );

    $currentDateTime = new DateTimeImmutable(
        'now',
        $timezone
    );

    $canCancel =
        in_array(
            $selectedAppointment['status'],
            ['Confirmed', 'Pending'],
            true
        ) &&
        $appointmentDateTime !== false &&
        $appointmentDateTime > $currentDateTime;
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

    <!-- Back navigation -->

    <div class="doctor-detail-navigation">

        <a href="/patient/appointments.php"
           class="doctor-back-link">

            <i data-lucide="arrow-left"></i>

            Back to My Appointments

        </a>

    </div>

    <?php if ($selectedAppointment === null): ?>

        <!-- Appointment not found -->

        <div class="appointment-empty">

            <i data-lucide="calendar-x"></i>

            <h3>Appointment not found</h3>

            <p>
                The requested appointment reference does not exist.
            </p>

            <a href="/patient/appointments.php"
               class="ui-btn ui-btn--primary ui-btn--medium ui-btn--rounded-md">

                <span class="ui-btn__text">
                    My Appointments
                </span>

            </a>

        </div>

    <?php else: ?>

        <!-- Appointment header -->

        <section class="appointment-detail-hero">

            <div class="appointment-detail-identity">

                <div class="appointment-doctor-icon">

                    <i data-lucide="calendar-check"></i>

                </div>

                <div>

                    <p class="appointment-detail-label">
                        Appointment Reference
                    </p>

                    <h2>
                        <?= dashboardEscape(
                            $selectedAppointment['reference']
                        ) ?>
                    </h2>

                    <p class="appointment-detail-label">
                        Healthcare consultation
                    </p>

                </div>

            </div>

            <span class="appointment-status appointment-status--<?= dashboardEscape(strtolower($selectedAppointment['status'])) ?>">

                <?= dashboardEscape(
                    $selectedAppointment['status']
                ) ?>

            </span>

        </section>

        <div class="appointment-detail-grid">

            <!-- Doctor information -->

            <?php ob_start(); ?>

            <div class="patient-section-header">

                <h2>Doctor Information</h2>

            </div>

            <div class="appointment-detail-info-list">

                <div class="appointment-detail-info-item">

                    <div class="patient-list-icon">

                        <i data-lucide="stethoscope"></i>

                    </div>

                    <div>

                        <span>Doctor Name</span>

                        <strong>
                            <?= dashboardEscape(
                                $selectedAppointment['doctor']
                            ) ?>
                        </strong>

                    </div>

                </div>

                <div class="appointment-detail-info-item">

                    <div class="patient-list-icon">

                        <i data-lucide="heart-pulse"></i>

                    </div>

                    <div>

                        <span>Specialisation</span>

                        <strong>
                            <?= dashboardEscape(
                                $selectedAppointment['specialisation']
                            ) ?>
                        </strong>

                    </div>

                </div>

                <div class="appointment-detail-info-item">

                    <div class="patient-list-icon">

                        <i data-lucide="map-pin"></i>

                    </div>

                    <div>

                        <span>Clinic</span>

                        <strong>
                            <?= dashboardEscape(
                                $selectedAppointment['clinic']
                            ) ?>
                        </strong>

                    </div>

                </div>

            </div>

            <div class="appointment-detail-card-footer">

                <a href="/patient/doctor-profile.php?id=<?= (int) $selectedAppointment['doctor_id'] ?>"
                   class="ui-btn ui-btn--outline ui-btn--medium ui-btn--rounded-md ui-btn--hover">

                    <i data-lucide="user-round"></i>

                    <span class="ui-btn__text">
                        View Doctor Profile
                    </span>

                </a>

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

            <!-- Appointment information -->

            <?php ob_start(); ?>

            <div class="patient-section-header">

                <h2>Appointment Information</h2>

            </div>

            <div class="appointment-detail-info-list">

                <div class="appointment-detail-info-item">

                    <div class="patient-list-icon">

                        <i data-lucide="calendar-days"></i>

                    </div>

                    <div>

                        <span>Appointment Date</span>

                        <strong>
                            <?= dashboardEscape(
                                $selectedAppointment['date']
                            ) ?>
                        </strong>

                    </div>

                </div>

                <div class="appointment-detail-info-item">

                    <div class="patient-list-icon">

                        <i data-lucide="clock"></i>

                    </div>

                    <div>

                        <span>Appointment Time</span>

                        <strong>
                            <?= dashboardEscape(
                                $selectedAppointment['time']
                            ) ?>
                        </strong>

                    </div>

                </div>

                <div class="appointment-detail-info-item">

                    <div class="patient-list-icon">

                        <i data-lucide="wallet"></i>

                    </div>

                    <div>

                        <span>Consultation Fee</span>

                        <strong>
                            Rs. <?= number_format(
                                $selectedAppointment['fee'],
                                2
                            ) ?>
                        </strong>

                    </div>

                </div>

                <div class="appointment-detail-info-item">

                    <div class="patient-list-icon">

                        <i data-lucide="clipboard-check"></i>

                    </div>

                    <div>

                        <span>Appointment Status</span>

                        <strong>
                            <?= dashboardEscape(
                                $selectedAppointment['status']
                            ) ?>
                        </strong>

                    </div>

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

        </div>

        <!-- Reason for visit -->

        <?php ob_start(); ?>

        <div class="patient-section-header">

            <h2>Reason for Visit</h2>

        </div>

        <div class="appointment-reason-box">

            <div class="patient-list-icon">

                <i data-lucide="clipboard-list"></i>

            </div>

            <p>

                <?= dashboardEscape(
                    $selectedAppointment['reason']
                    ?? 'Not provided.'
                ) ?>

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

        <!-- Appointment actions -->

        <section class="appointment-detail-action-panel">

            <div>

                <h2>Appointment Actions</h2>

                <p>
                    Review your available appointment options.
                </p>

            </div>

            <div class="appointment-detail-action-buttons">

                <a href="/patient/appointments.php"
                   class="ui-btn ui-btn--outline ui-btn--medium ui-btn--rounded-md">

                    <i data-lucide="arrow-left"></i>

                    <span class="ui-btn__text">
                        My Appointments
                    </span>

                </a>

                <?php if ($canCancel): ?>

                    <button
                        type="button"
                        id="open-cancel-preview"
                        class="appointment-cancel-button"
                    >

                        <i data-lucide="calendar-x"></i>

                        Cancel Appointment

                    </button>

                <?php endif; ?>

            </div>

            <?php if (!$canCancel): ?>

                <p class="appointment-action-note">

                    Cancellation is unavailable for completed,
                    cancelled or past appointments.

                </p>

            <?php endif; ?>

        </section>

        <!-- Cancellation preview dialog -->

        <?php if ($canCancel): ?>

            <dialog
                id="cancel-preview-dialog"
                class="appointment-cancel-dialog"
                aria-labelledby="cancel-preview-title"
            >

                <div class="appointment-cancel-dialog-content">

                    <div class="appointment-cancel-dialog-icon">

                        <i data-lucide="calendar-x"></i>

                    </div>

                    <h2 id="cancel-preview-title">
                        Cancel Appointment?
                    </h2>

                    <p>

                        You have selected appointment

                        <strong>
                            <?= dashboardEscape(
                                $selectedAppointment['reference']
                            ) ?>
                        </strong>

                        for cancellation.

                    </p>

                    <div class="appointment-cancel-preview-note">

                        This is a development preview.
                        No appointment will be cancelled,
                        and no data will be changed.

                    </div>

                    <div class="appointment-cancel-dialog-actions">

                        <button
                            type="button"
                            id="close-cancel-preview"
                            class="ui-btn ui-btn--outline ui-btn--medium ui-btn--rounded-md"
                        >

                            <span class="ui-btn__text">
                                Keep Appointment
                            </span>

                        </button>

                        <button
                            type="button"
                            id="confirm-cancel-preview"
                            class="appointment-cancel-button"
                        >

                            Confirm Preview

                        </button>

                    </div>

                </div>

            </dialog>

            <div
                id="cancel-preview-message"
                class="appointment-cancel-preview-message"
                role="status"
                hidden
            >

                <i data-lucide="info"></i>

                <p>
                    Cancellation preview completed.
                    Your appointment status has not changed.
                </p>

            </div>

        <?php endif; ?>

        <p class="patient-demo-note">

            Appointment details are displayed using sample data
            for development purposes.

        </p>

    <?php endif; ?>

</div>

<?php

$content = ob_get_clean();

?>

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

    const dialog = document.getElementById(
        'cancel-preview-dialog'
    );

    const openButton = document.getElementById(
        'open-cancel-preview'
    );

    const closeButton = document.getElementById(
        'close-cancel-preview'
    );

    const confirmButton = document.getElementById(
        'confirm-cancel-preview'
    );

    const previewMessage = document.getElementById(
        'cancel-preview-message'
    );

    if (
        !dialog ||
        !openButton ||
        !closeButton ||
        !confirmButton ||
        !previewMessage
    ) {
        return;
    }

    openButton.addEventListener('click', () => {

        previewMessage.hidden = true;

        dialog.showModal();

    });

    closeButton.addEventListener('click', () => {

        dialog.close();

    });

    confirmButton.addEventListener('click', () => {

        dialog.close();

        previewMessage.hidden = false;

        previewMessage.scrollIntoView({
            behavior: 'smooth',
            block: 'nearest'
        });

    });

});

</script>

</body>

</html>
