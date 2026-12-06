<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth-guard.php';
require_once __DIR__ . '/../../app/services/patient-service.php';
require_once __DIR__ . '/../../app/views/patient/shell.php';
require_once __DIR__ . '/../../app/services/patient-flash.php';
require_once __DIR__ . '/../../app/components/ui/card.php';
require_once __DIR__ . '/../../app/components/ui/button.php';

$account = requireAccount('patient');

$method = $_SERVER['REQUEST_METHOD'] ?? '';
// The Patient inbox uses the legacy ref parameter for read-only details links.
$input = $_GET['reference'] ?? ($method === 'GET' ? ($_GET['ref'] ?? null) : null);
$reference = is_string($input) ? trim($input) : '';
$detailsUrl = '/patient/appointment-details.php?reference=' . rawurlencode($reference);
$cancellationToken = null;
$cancellationFeedback = null;
$rescheduleToken = null;
$rescheduleFeedback = null;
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
    && $method === 'GET'
    && in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)
    && getenv('CLINIC_PATIENT_UI_PREVIEW') === '1'
    && is_string($previewInput)
    && isset($previewStates[$previewInput])
        ? $previewInput
        : null;

if ($method === 'POST') {
    $action = $_POST['action'] ?? null;
    $isReschedule = in_array($action, ['accept_reschedule', 'decline_reschedule'], true);
    if (array_key_exists('ui_preview', $_GET) || (!$isReschedule && $action !== 'cancel_appointment')
        || !PatientService::isAppointmentReference($reference)) {
        http_response_code(400);
        exit('Invalid appointment action.');
    }

    AuthService::verifyCsrf();
    if ($isReschedule) {
        $form = $_SESSION['patient_reschedule_forms'][$reference] ?? null;
        $submittedToken = $_POST['reschedule_token'] ?? null;
        $outcome = 'unavailable';
        if (($form['account'] ?? null) === $account['id'] && is_string($submittedToken)
            && hash_equals($form['token'], $submittedToken)) {
            unset($_SESSION['patient_reschedule_forms'][$reference]);
            try {
                $outcome = (new PatientService($account))->respondToAppointmentReschedule(
                    $reference,
                    $form['proposal'],
                    $action === 'accept_reschedule'
                );
            } catch (Exception $error) {
                error_log('[patient_appointment_details] Unable to verify reschedule response.');
                $outcome = 'unconfirmed';
            }
        }

        $_SESSION['patient_reschedule_feedback'] = [
            'account' => $account['id'],
            'reference' => $reference,
            'outcome' => $outcome,
        ];
        header('Location: ' . $detailsUrl, true, 303);
        exit;
    }

    $form = $_SESSION['patient_cancellation_forms'][$reference] ?? null;
    $submittedToken = $_POST['cancellation_token'] ?? null;
    $outcome = 'changed';
    if (($form['account'] ?? null) === $account['id'] && is_string($submittedToken)
        && hash_equals($form['token'], $submittedToken)) {
        unset($_SESSION['patient_cancellation_forms'][$reference]);
        try {
            $reason = $_POST['reason'] ?? null;
            $outcome = (new PatientService($account))->cancelAppointment(
                $reference,
                $form['version'],
                is_string($reason) ? $reason : ''
            );
        } catch (Exception $error) {
            error_log('[patient_appointment_details] Unable to verify cancellation.');
            $outcome = 'unconfirmed';
        }
    }

    $_SESSION['patient_cancellation_feedback'] = [
        'account' => $account['id'],
        'reference' => $reference,
        'outcome' => $outcome,
    ];
    header('Location: ' . $detailsUrl, true, 303);
    exit;
}

if ($method !== 'GET') {
    header('Allow: GET, POST');
    http_response_code(405);
    exit('Method not allowed.');
}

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
    $feedback = $_SESSION['patient_reschedule_feedback'] ?? null;
    if (($feedback['account'] ?? null) === $account['id'] && ($feedback['reference'] ?? null) === $reference) {
        $rescheduleFeedback = $feedback['outcome'];
        unset($_SESSION['patient_reschedule_feedback']);
        PatientFlash::push(
            $account['id'],
            in_array($rescheduleFeedback, ['accepted', 'rejected'], true) ? 'success' : ($rescheduleFeedback === 'unconfirmed' ? 'warning' : 'error'),
            match ($rescheduleFeedback) {
                'accepted' => 'Reschedule Accepted',
                'rejected' => 'Reschedule Rejected',
                'unconfirmed' => 'Verification Needed',
                default => 'Reschedule Update Failed',
            },
            match ($rescheduleFeedback) {
                'accepted' => 'The proposed appointment time was accepted.',
                'rejected' => 'The reschedule proposal was rejected.',
                'unconfirmed' => 'Could not confirm the reschedule response. Refresh and verify before retrying.',
                default => 'Unable to complete the reschedule response.',
            }
        );
    }
    $directFeedback = $_SESSION['patient_direct_reschedule_feedback'] ?? null;
    if (is_array($directFeedback)
        && ($directFeedback['account'] ?? null) === $account['id']
        && ($directFeedback['reference'] ?? null) === $reference
        && ($directFeedback['outcome'] ?? null) === 'rescheduled') {
        unset($_SESSION['patient_direct_reschedule_feedback']);
        PatientFlash::push(
            $account['id'],
            'success',
            'Appointment Rescheduled',
            'Your appointment (' . $reference . ') has been moved to the new time slot.'
        );
    }
    $feedback = $_SESSION['patient_cancellation_feedback'] ?? null;
    if (($feedback['account'] ?? null) === $account['id'] && ($feedback['reference'] ?? null) === $reference) {
        $cancellationFeedback = $feedback['outcome'];
        unset($_SESSION['patient_cancellation_feedback']);
        PatientFlash::push(
            $account['id'],
            $cancellationFeedback === 'cancelled' ? 'success' : ($cancellationFeedback === 'unconfirmed' ? 'warning' : 'error'),
            $cancellationFeedback === 'cancelled' ? 'Appointment Cancelled' : ($cancellationFeedback === 'unconfirmed' ? 'Verification Needed' : 'Cancellation Failed'),
            match ($cancellationFeedback) {
                'cancelled' => 'Your appointment (' . $reference . ') has been cancelled.',
                'unconfirmed' => 'Could not confirm the cancellation. Refresh and verify before retrying.',
                default => 'Unable to cancel this appointment.',
            }
        );
    }

    try {
        $patientService = new PatientService($account);
        $detailBundle = $patientService->loadAppointmentDetailBundle($reference);
        $appointment = $detailBundle['appointment'];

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

            $proposal = $appointment['reschedule'] ?? null;
            if ($proposal !== null && PatientService::canRespondToReschedule($appointment, $proposal)) {
                $form = $_SESSION['patient_reschedule_forms'][$reference] ?? null;
                if (($form['account'] ?? null) !== $account['id'] || $form['proposal'] !== $proposal) {
                    $form = [
                        'account' => $account['id'],
                        'proposal' => $proposal,
                        'token' => bin2hex(random_bytes(32)),
                    ];
                    $_SESSION['patient_reschedule_forms'][$reference] = $form;
                    $_SESSION['patient_reschedule_forms'] = array_slice(
                        $_SESSION['patient_reschedule_forms'], -20, null, true
                    );
                }
                $rescheduleToken = $form['token'];
            }

            if (PatientService::canRequestAppointmentCancellation($appointment)) {
                $form = $_SESSION['patient_cancellation_forms'][$reference] ?? null;
                if (($form['account'] ?? null) !== $account['id']
                    || $form['version'] !== $appointment['version']) {
                    $form = [
                        'account' => $account['id'],
                        'version' => $appointment['version'],
                        'token' => bin2hex(random_bytes(32)),
                    ];
                    $_SESSION['patient_cancellation_forms'][$reference] = $form;
                    $_SESSION['patient_cancellation_forms'] = array_slice(
                        $_SESSION['patient_cancellation_forms'], -20, null, true
                    );
                }
                $cancellationToken = $form['token'];
            } else {
                unset($_SESSION['patient_cancellation_forms'][$reference]);
            }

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
                    : 'Doctor profile links are disabled in this development preview.' ?></p>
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

        <div class="appointment-detail-grid appointment-information-grid">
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
                        <?php if (isset($appointment['doctor_code'])): ?>
                            <a href="/patient/doctor-profile.php?code=<?= dashboardEscape(rawurlencode($appointment['doctor_code'])) ?>"
                               class="ui-btn ui-btn--outline ui-btn--medium ui-btn--rounded-md ui-btn--hover">
                                View Doctor Profile
                            </a>
                        <?php else: ?>
                            <?= renderButton([
                                'text' => 'View Doctor Profile',
                                'variant' => 'outline',
                                'disabled' => true,
                            ]) ?>
                            <p class="reschedule-profile-note">The doctor profile link is unavailable for this appointment.</p>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <?= renderCard([
                    'content' => ob_get_clean(),
                    'padding' => 'small',
                    'rounded' => 'xl',
                    'shadow' => 'none',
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

        <?php if ($rescheduleFeedback !== null): ?>
            <?php
            $responded = in_array($rescheduleFeedback, ['accepted', 'rejected'], true);
            $responseMessage = match ($rescheduleFeedback) {
                'accepted' => 'Reschedule accepted. Check the appointment information above for your current time.',
                'rejected' => 'Reschedule declined. Check the appointment information above for your current time.',
                'expired' => 'This reschedule proposal has expired.',
                'changed' => 'The appointment or proposal changed. Review the current details before responding.',
                'unavailable' => 'This proposal is unavailable or has already been processed.',
                default => 'We could not confirm your response. Check the current appointment and proposal before trying again.',
            };
            ?>
            <div class="reschedule-feedback <?= $responded ? 'reschedule-feedback--success' : 'reschedule-feedback--error' ?>"
                 role="<?= $responded ? 'status' : 'alert' ?>">
                <p><?= dashboardEscape($responseMessage) ?></p>
            </div>
        <?php endif; ?>

        <?php if ($proposal !== null): ?>
            <?php
            $proposedTime = (new DateTimeImmutable('@' . $proposal['proposed_start']))->setTimezone($timezone);
            $proposalExpiry = (new DateTimeImmutable('@' . $proposal['expires_at']))->setTimezone($timezone);
            ?>
            <section class="appointment-detail-action-panel" aria-labelledby="live-reschedule-title">
                <div>
                    <h2 id="live-reschedule-title">Doctor-proposed reschedule</h2>
                    <p><?= $rescheduleToken !== null ? 'Pending response (Asia/Colombo)' : 'This proposal is unavailable for a response.' ?></p>
                </div>
                <div class="appointment-detail-grid">
                    <div class="appointment-reason-box reschedule-slot">
                        <div>
                            <h3>Current appointment</h3>
                            <p><?= dashboardEscape($start->format('d M Y, g:i A') . ' – '
                                . $end->format($start->format('Y-m-d') === $end->format('Y-m-d') ? 'g:i A' : 'd M Y, g:i A')) ?></p>
                        </div>
                    </div>
                    <div class="appointment-reason-box reschedule-slot">
                        <div>
                            <h3>Proposed appointment start</h3>
                            <p><?= dashboardEscape($proposedTime->format('d M Y, g:i A')) ?></p>
                        </div>
                    </div>
                </div>
                <?php if ($proposal['reason'] !== ''): ?>
                    <p><strong>Reason for reschedule</strong> <?= dashboardEscape($proposal['reason']) ?></p>
                <?php endif; ?>
                <p><strong>Proposal expiry</strong> <?= dashboardEscape($proposalExpiry->format('d M Y, g:i A')) ?> (Asia/Colombo)</p>
                <?php if ($rescheduleToken !== null): ?>
                    <div class="appointment-detail-action-buttons">
                        <button type="button" class="ui-btn ui-btn--outline ui-btn--medium ui-btn--rounded-md"
                                data-reschedule-dialog="live-reschedule-decline">Decline Reschedule</button>
                        <button type="button" class="ui-btn ui-btn--primary ui-btn--medium ui-btn--rounded-md"
                                data-reschedule-dialog="live-reschedule-accept">Accept Reschedule</button>
                    </div>
                    <?php foreach ([
                        'decline' => ['Decline the proposed time?', 'Declining keeps your current appointment time.', 'Confirm Decline', 'outline'],
                        'accept' => ['Accept the proposed time?', 'Your appointment would move to ' . $proposedTime->format('d M Y, g:i A') . ' (Asia/Colombo).', 'Confirm Acceptance', 'primary'],
                    ] as $decision => [$title, $description, $buttonLabel, $variant]): ?>
                        <dialog class="reschedule-dialog" id="live-reschedule-<?= dashboardEscape($decision) ?>"
                                aria-labelledby="live-reschedule-<?= dashboardEscape($decision) ?>-title">
                            <h2 id="live-reschedule-<?= dashboardEscape($decision) ?>-title"><?= dashboardEscape($title) ?></h2>
                            <p><?= dashboardEscape($description) ?></p>
                            <form method="post" action="<?= dashboardEscape($detailsUrl) ?>" data-reschedule-response>
                                <input type="hidden" name="action" value="<?= dashboardEscape($decision . '_reschedule') ?>">
                                <input type="hidden" name="csrf" value="<?= dashboardEscape(AuthService::csrf()) ?>">
                                <input type="hidden" name="reschedule_token" value="<?= dashboardEscape($rescheduleToken) ?>">
                                <div class="appointment-detail-action-buttons">
                                    <button type="button" class="ui-btn ui-btn--outline ui-btn--medium ui-btn--rounded-md"
                                            data-reschedule-back autofocus>Back</button>
                                    <button type="submit" class="ui-btn ui-btn--<?= dashboardEscape($variant) ?> ui-btn--medium ui-btn--rounded-md">
                                        <?= dashboardEscape($buttonLabel) ?>
                                    </button>
                                </div>
                            </form>
                        </dialog>
                    <?php endforeach; ?>
                <?php endif; ?>
            </section>
        <?php endif; ?>

        <?php if ($cancellationFeedback !== null): ?>
            <?php
            $cancelled = $cancellationFeedback === 'cancelled';
            $feedbackMessage = match ($cancellationFeedback) {
                'cancelled' => 'Your appointment was cancelled.',
                'invalid_reason' => 'Enter a cancellation reason between 1 and 500 characters.',
                'changed' => 'This cancellation request is no longer current. Review the appointment before trying again.',
                'unavailable' => 'This appointment is no longer available for cancellation.',
                default => 'We could not confirm the cancellation. Check the current appointment status before trying again.',
            };
            ?>
            <div class="reschedule-feedback <?= $cancelled ? 'reschedule-feedback--success' : 'reschedule-feedback--error' ?>"
                 role="<?= $cancelled ? 'status' : 'alert' ?>">
                <p><?= dashboardEscape($feedbackMessage) ?></p>
            </div>
        <?php endif; ?>

        <?php
        $canDirectReschedule = PatientService::canRescheduleAppointment($appointment);
        $hasActiveDoctorProposal = $proposal !== null;
        ?>
        <section class="appointment-detail-action-panel">
            <div>
                <h2>Appointment Actions</h2>
                <p><?php if ($hasActiveDoctorProposal): ?>
                    Please accept or decline the active doctor rescheduling proposal above before initiating a reschedule.
                <?php elseif ($canDirectReschedule): ?>
                    You can reschedule to another available time slot or request cancellation before your appointment starts.
                <?php elseif ($cancellationToken !== null): ?>
                    You can request cancellation before your appointment starts.
                <?php else: ?>
                    Online rescheduling and cancellation are unavailable for this appointment.
                <?php endif; ?></p>
            </div>

            <div class="appointment-detail-action-buttons">
                <a href="/patient/appointments.php"
                   class="ui-btn ui-btn--outline ui-btn--medium ui-btn--rounded-md">
                    <i data-lucide="arrow-left"></i>
                    <span class="ui-btn__text">My Appointments</span>
                </a>

                <?php if ($canDirectReschedule): ?>
                    <a href="/patient/reschedule-appointment.php?reference=<?= dashboardEscape(rawurlencode($reference)) ?>"
                       class="ui-btn ui-btn--primary ui-btn--medium ui-btn--rounded-md">
                        <i data-lucide="calendar-clock"></i>
                        <span class="ui-btn__text">Reschedule Appointment</span>
                    </a>
                <?php else: ?>
                    <?= renderButton([
                        'text' => 'Reschedule Appointment',
                        'variant' => 'outline',
                        'disabled' => true,
                    ]) ?>
                <?php endif; ?>

                <?php if ($cancellationToken !== null): ?>
                    <button type="button" class="ui-btn ui-btn--danger ui-btn--medium ui-btn--rounded-md" id="open-cancellation">
                        Cancel Appointment
                    </button>
                <?php else: ?>
                    <?= renderButton([
                        'text' => 'Cancel Appointment',
                        'variant' => 'danger',
                        'disabled' => true,
                    ]) ?>
                <?php endif; ?>
            </div>
        </section>

        <?php if ($cancellationToken !== null): ?>
            <dialog class="appointment-cancel-dialog" id="cancellation-dialog"
                    aria-labelledby="cancellation-title" aria-describedby="cancellation-warning">
                <div class="appointment-cancel-dialog-content">
                    <h2 id="cancellation-title">Cancel Appointment?</h2>
                    <p id="cancellation-warning">Cancelling releases your appointment time. This action cannot be undone here.</p>
                    <form method="post" action="<?= dashboardEscape($detailsUrl) ?>" id="cancellation-form">
                        <input type="hidden" name="action" value="cancel_appointment">
                        <input type="hidden" name="csrf" value="<?= dashboardEscape(AuthService::csrf()) ?>">
                        <input type="hidden" name="cancellation_token" value="<?= dashboardEscape($cancellationToken) ?>">
                        <div class="booking-field">
                            <label for="cancellation-reason">Reason for cancellation (1–500 characters)</label>
                            <textarea id="cancellation-reason" name="reason" rows="3" required></textarea>
                        </div>
                        <div class="appointment-cancel-dialog-actions">
                            <button type="button" class="ui-btn ui-btn--outline ui-btn--medium ui-btn--rounded-md"
                                    id="keep-appointment" autofocus>Keep Appointment</button>
                            <button type="submit" class="ui-btn ui-btn--danger ui-btn--medium ui-btn--rounded-md"
                                    id="confirm-cancellation">Confirm Cancellation</button>
                        </div>
                    </form>
                </div>
            </dialog>
        <?php endif; ?>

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

<?= renderPatientLayout($account, [

    'activePage' => 'appointments',

    'pageTitle' => $pageTitle,

    'pageDescription' => $pageDescription,

    'breadcrumbs' => [
        ['label' => 'Patient Portal', 'url' => '/patient/index.php'],
        ['label' => 'My Appointments', 'url' => '/patient/appointments.php'],
        ['label' => 'Appointment Details'],
    ],

    'content' => $content,

], $appointment !== null ? $patientName : null, $patientService ?? null) ?>

<script>
document.addEventListener('DOMContentLoaded', () => {
    window.lucide?.createIcons();

    document.querySelectorAll('[data-reschedule-dialog]').forEach((button) => {
        button.addEventListener('click', () => {
            document.getElementById(button.dataset.rescheduleDialog)?.showModal();
        });
    });

    document.querySelectorAll('[data-reschedule-response]').forEach((form) => {
        const dialog = form.closest('dialog');
        const back = form.querySelector('[data-reschedule-back]');
        const confirm = form.querySelector('[type="submit"]');
        const label = confirm.textContent;
        back.addEventListener('click', () => dialog.close());
        dialog.addEventListener('cancel', (event) => {
            if (confirm.disabled) {
                event.preventDefault();
            }
        });
        form.addEventListener('submit', (event) => {
            if (confirm.disabled) {
                event.preventDefault();
                return;
            }
            confirm.disabled = true;
            back.disabled = true;
            confirm.textContent = 'Saving response…';
            form.setAttribute('aria-busy', 'true');
        });
        window.addEventListener('pageshow', () => {
            confirm.disabled = false;
            back.disabled = false;
            confirm.textContent = label;
            form.removeAttribute('aria-busy');
        });
    });

    const cancellationDialog = document.getElementById('cancellation-dialog');
    if (cancellationDialog) {
        const form = document.getElementById('cancellation-form');
        const keep = document.getElementById('keep-appointment');
        const confirm = document.getElementById('confirm-cancellation');
        const resetSubmission = () => {
            confirm.disabled = false;
            keep.disabled = false;
            confirm.textContent = 'Confirm Cancellation';
            form.removeAttribute('aria-busy');
        };
        document.getElementById('open-cancellation').addEventListener('click', () => cancellationDialog.showModal());
        keep.addEventListener('click', () => cancellationDialog.close());
        cancellationDialog.addEventListener('cancel', (event) => {
            if (confirm.disabled) {
                event.preventDefault();
            }
        });
        form.addEventListener('submit', (event) => {
            if (confirm.disabled) {
                event.preventDefault();
                return;
            }
            confirm.disabled = true;
            keep.disabled = true;
            confirm.textContent = 'Cancelling…';
            form.setAttribute('aria-busy', 'true');
        });
        window.addEventListener('pageshow', resetSubmission);
    }
});
</script>

</body>

</html>
