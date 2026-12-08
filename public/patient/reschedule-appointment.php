<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth-guard.php';
require_once __DIR__ . '/../../app/services/patient-service.php';
require_once __DIR__ . '/../../app/views/patient/shell.php';
require_once __DIR__ . '/../../app/components/ui/card.php';
require_once __DIR__ . '/../../app/components/ui/button.php';

$account = requireAccount('patient');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$referenceInput = $_GET['reference'] ?? ($_POST['reference'] ?? null);
$reference = is_string($referenceInput) ? trim($referenceInput) : '';
$detailsUrl = '/patient/appointment-details.php?reference=' . rawurlencode($reference);
$rescheduleUrl = '/patient/reschedule-appointment.php?reference=' . rawurlencode($reference);

if (!PatientService::isAppointmentReference($reference)) {
    http_response_code(400);
    exit('Invalid appointment reference.');
}

if ($method === 'POST') {
    AuthService::verifyCsrf();
    $form = $_SESSION['patient_direct_reschedule_forms'][$reference] ?? null;
    $submittedToken = $_POST['reschedule_submit_token'] ?? null;
    $selectedSlot = is_string($_POST['slot_id'] ?? null) ? trim($_POST['slot_id']) : '';
    $selectedDate = is_string($_POST['appointment_date'] ?? null) ? trim($_POST['appointment_date']) : '';
    $reasonInput = is_string($_POST['reason'] ?? null) ? $_POST['reason'] : '';

    $outcome = 'changed';
    if (is_array($form)
        && ($form['account'] ?? null) === $account['id']
        && ($form['reference'] ?? null) === $reference
        && is_int($form['version'] ?? null)
        && ($form['expires_at'] ?? 0) >= time()
        && is_string($submittedToken)
        && hash_equals((string) ($form['token'] ?? ''), $submittedToken)) {
        unset($_SESSION['patient_direct_reschedule_forms'][$reference]);
        try {
            $result = (new PatientService($account))->rescheduleAppointment(
                $reference,
                $selectedSlot,
                $form['version'],
                $reasonInput
            );
            $outcome = $result['outcome'];
        } catch (Throwable) {
            error_log('[patient_reschedule] Unable to verify appointment rescheduling.');
            $outcome = 'unconfirmed';
        }
    }

    if ($outcome === 'rescheduled') {
        $_SESSION['patient_direct_reschedule_feedback'] = [
            'account' => $account['id'],
            'reference' => $reference,
            'outcome' => 'rescheduled',
        ];
        header('Location: ' . $detailsUrl, true, 303);
        exit;
    }

    $_SESSION['patient_direct_reschedule_feedback'] = [
        'account' => $account['id'],
        'reference' => $reference,
        'outcome' => $outcome,
        'selected_date' => $selectedDate,
        'selected_slot' => $selectedSlot,
    ];
    header('Location: ' . $rescheduleUrl, true, 303);
    exit;
}

if ($method !== 'GET') {
    header('Allow: GET, POST');
    http_response_code(405);
    exit('Method not allowed.');
}

$timezone = new DateTimeZone('Asia/Colombo');
$patientName = 'Patient';
$appointment = null;
$availableDates = [];
$loadError = false;
$feedback = null;

$rawFeedback = $_SESSION['patient_direct_reschedule_feedback'] ?? null;
if (is_array($rawFeedback)
    && ($rawFeedback['account'] ?? null) === $account['id']
    && ($rawFeedback['reference'] ?? null) === $reference) {
    $feedback = $rawFeedback;
    unset($_SESSION['patient_direct_reschedule_feedback']);
}

try {
    $patientService = new PatientService($account);
    $appointment = $patientService->getRescheduleContext($reference);
    if ($appointment !== null) {
        $bookedTypes = $patientService->getBookedConsultationTypes([$appointment['id']]);
        $patientName = trim((string) ($appointment['patient_name'] ?? '')) ?: $patientName;
        if (PatientService::canRescheduleAppointment($appointment)) {
            $availableDates = $patientService->getRescheduleAvailableDates($appointment);
        }
    } else {
        $profile = $patientService->getProfile();
        $patientName = trim((string) ($profile['full_name'] ?? '')) ?: $patientName;
    }
} catch (Throwable) {
    $loadError = true;
    error_log('[patient_reschedule] Unable to load appointment rescheduling context.');
}

if ($loadError) {
    http_response_code(503);
} elseif ($appointment === null) {
    http_response_code(404);
}

$eligible = $appointment !== null && PatientService::canRescheduleAppointment($appointment);
$hasPendingDoctorRequest = $appointment !== null && !empty($appointment['reschedule']);

$submitToken = null;
if ($eligible && $availableDates !== []) {
    $submitToken = bin2hex(random_bytes(32));
    $_SESSION['patient_direct_reschedule_forms'][$reference] = [
        'account' => $account['id'],
        'reference' => $reference,
        'version' => $appointment['version'],
        'token' => $submitToken,
        'expires_at' => time() + 1800,
    ];
}

AuthService::csrf();
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

$selectedDate = is_string($_GET['appointment_date'] ?? null)
    ? trim($_GET['appointment_date'])
    : (string) ($feedback['selected_date'] ?? '');
if ($selectedDate === '' || !isset($availableDates[$selectedDate])) {
    $selectedDate = array_key_first($availableDates) ?? '';
}
$selectedSlot = (string) ($feedback['selected_slot'] ?? '');

$slotMap = [];
foreach ($availableDates as $dateKey => $daySlots) {
    $slotMap[$dateKey] = array_map(static function (array $slot) use ($timezone): array {
        $start = (new DateTimeImmutable((string) $slot['start_at']))->setTimezone($timezone);
        $end = (new DateTimeImmutable((string) $slot['end_at']))->setTimezone($timezone);
        return [
            'slot_id' => (string) $slot['slot_id'],
            'label' => $start->format('g:i A') . ' – ' . $end->format('g:i A'),
        ];
    }, $daySlots);
}

$feedbackBanner = null;
if (is_array($feedback)) {
    $outcome = (string) ($feedback['outcome'] ?? '');
    $feedbackBanner = match ($outcome) {
        'invalid_slot' => ['type' => 'error', 'title' => 'Select a valid slot', 'message' => 'Please choose a different available appointment slot.'],
        'invalid_reason' => ['type' => 'error', 'title' => 'Invalid reason', 'message' => 'Rescheduling reason must be 500 characters or fewer.'],
        'active_reschedule' => ['type' => 'error', 'title' => 'Pending doctor proposal', 'message' => 'Please accept or decline the existing doctor rescheduling request before rescheduling.'],
        'overlap' => ['type' => 'error', 'title' => 'Schedule conflict', 'message' => 'You already have another active appointment overlapping this time slot.'],
        'changed' => ['type' => 'error', 'title' => 'Appointment or slot changed', 'message' => 'This appointment or slot is no longer available. Please review the latest details and try again.'],
        'unavailable' => ['type' => 'error', 'title' => 'Rescheduling unavailable', 'message' => 'This appointment can no longer be rescheduled.'],
        'feature_unavailable' => ['type' => 'error', 'title' => 'Feature unavailable', 'message' => 'Self-service rescheduling is currently unavailable. Please try again later.'],
        default => ['type' => 'warning', 'title' => 'Outcome uncertain', 'message' => 'We could not confirm whether the reschedule completed. Please reload your appointment details before trying again.'],
    };
}

$formatDateLabel = static function (string $ymd) use ($timezone): string {
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $ymd, $timezone);
    return $dt ? $dt->format('D, d M Y') : $ymd;
};

ob_start();
?>

<div class="patient-dashboard">
    <div class="appointment-detail-top-actions">
        <a href="<?= dashboardEscape($detailsUrl) ?>" class="ui-btn ui-btn--outline ui-btn--small ui-btn--rounded-md">
            <i data-lucide="arrow-left" aria-hidden="true"></i>
            <span class="ui-btn__text">Back to Appointment Details</span>
        </a>
    </div>

    <?php if ($feedbackBanner !== null): ?>
        <div class="patient-reschedule-alert patient-reschedule-alert--<?= dashboardEscape($feedbackBanner['type']) ?>" role="alert">
            <strong><?= dashboardEscape($feedbackBanner['title']) ?>:</strong>
            <?= dashboardEscape($feedbackBanner['message']) ?>
        </div>
    <?php endif; ?>

    <?php if ($loadError): ?>
        <div class="doctor-empty" role="alert">
            <h3>Unable to load appointment</h3>
            <p>We could not retrieve this appointment right now. Please try again shortly.</p>
            <a href="/patient/appointments.php" class="ui-btn ui-btn--outline ui-btn--medium ui-btn--rounded-md">Back to My Appointments</a>
        </div>
    <?php elseif ($appointment === null): ?>
        <div class="doctor-empty" role="alert">
            <h3>Appointment not found</h3>
            <p>The requested appointment could not be found.</p>
            <a href="/patient/appointments.php" class="ui-btn ui-btn--outline ui-btn--medium ui-btn--rounded-md">Back to My Appointments</a>
        </div>
    <?php else: ?>
        <?php
        $currStart = (new DateTimeImmutable((string) $appointment['appointment_start']))->setTimezone($timezone);
        $currEnd = (new DateTimeImmutable((string) $appointment['appointment_end']))->setTimezone($timezone);
        $currDateText = $currStart->format('D, d M Y');
        $currTimeText = $currStart->format('g:i A') . ' – ' . $currEnd->format('g:i A');
        ?>
        <div class="reschedule-layout-grid">
            <?php ob_start(); ?>
            <div class="reschedule-summary-card">
                <h2>Current Appointment</h2>
                <dl class="reschedule-summary-list">
                    <div><dt>Reference</dt><dd><?= dashboardEscape((string) $appointment['appointment_code']) ?></dd></div>
                    <div><dt>Doctor</dt><dd><?= dashboardEscape((string) ($appointment['doctor_name'] ?? 'Doctor')) ?></dd></div>
                    <div><dt>Clinic</dt><dd><?= dashboardEscape((string) ($appointment['clinic_name'] ?? 'Clinic')) ?></dd></div>
                    <div><dt>Service</dt><dd><?= dashboardEscape((string) ($appointment['service_name'] ?? 'Service')) ?></dd></div>
                    <?php if (isset($bookedTypes[$appointment['id']])): ?>
                        <div><dt>Consultation Type</dt><dd><?= dashboardEscape($bookedTypes[$appointment['id']]) ?></dd></div>
                    <?php endif; ?>
                    <div><dt>Current Date</dt><dd><?= dashboardEscape($currDateText) ?></dd></div>
                    <div><dt>Current Time</dt><dd><?= dashboardEscape($currTimeText) ?></dd></div>
                    <div><dt>Status</dt><dd><span class="patient-status patient-status-<?= dashboardEscape((string) $appointment['status']) ?>"><?= dashboardEscape(ucfirst(str_replace('_', ' ', (string) $appointment['status']))) ?></span></dd></div>
                </dl>
            </div>
            <?php echo renderCard(['content' => ob_get_clean(), 'padding' => 'medium', 'rounded' => 'lg', 'shadow' => 'none']); ?>

            <?php ob_start(); ?>
            <div class="reschedule-form-card">
                <h2>Choose New Date &amp; Time</h2>
                <?php if ($hasPendingDoctorRequest): ?>
                    <div class="patient-reschedule-alert patient-reschedule-alert--warning" role="status">
                        This appointment already has an active reschedule proposal from your doctor. Please accept or decline that proposal on the Appointment Details page first.
                    </div>
                    <a href="<?= dashboardEscape($detailsUrl) ?>" class="ui-btn ui-btn--primary ui-btn--medium ui-btn--rounded-md">Review Doctor Proposal</a>
                <?php elseif (!$eligible): ?>
                    <div class="patient-reschedule-alert patient-reschedule-alert--error" role="status">
                        Only upcoming pending or confirmed appointments can be rescheduled.
                    </div>
                    <a href="<?= dashboardEscape($detailsUrl) ?>" class="ui-btn ui-btn--outline ui-btn--medium ui-btn--rounded-md">Back to Appointment Details</a>
                <?php elseif ($availableDates === []): ?>
                    <div class="doctor-empty">
                        <h3>No alternative slots available</h3>
                        <p>There are currently no other open slots for this doctor, clinic, and service within the booking window.</p>
                        <a href="<?= dashboardEscape($detailsUrl) ?>" class="ui-btn ui-btn--outline ui-btn--medium ui-btn--rounded-md">Back to Appointment Details</a>
                    </div>
                <?php else: ?>
                    <form method="get" action="/patient/reschedule-appointment.php" class="reschedule-date-fallback" id="reschedule-date-get-form">
                        <input type="hidden" name="reference" value="<?= dashboardEscape($reference) ?>">
                        <div class="doctor-filter-field">
                            <label for="reschedule_date">New Date</label>
                            <select id="reschedule_date" name="appointment_date">
                                <?php foreach (array_keys($availableDates) as $dateKey): ?>
                                    <option value="<?= dashboardEscape($dateKey) ?>" <?= $dateKey === $selectedDate ? 'selected' : '' ?>>
                                        <?= dashboardEscape($formatDateLabel($dateKey)) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <noscript>
                            <button type="submit" class="ui-btn ui-btn--outline ui-btn--small ui-btn--rounded-md">Load Slots</button>
                        </noscript>
                    </form>

                    <form method="post" action="<?= dashboardEscape($rescheduleUrl) ?>" id="reschedule-submit-form" class="reschedule-submit-form">
                        <input type="hidden" name="csrf" value="<?= dashboardEscape(AuthService::csrf()) ?>">
                        <input type="hidden" name="reschedule_submit_token" value="<?= dashboardEscape((string) $submitToken) ?>">
                        <input type="hidden" name="appointment_date" id="reschedule_hidden_date" value="<?= dashboardEscape($selectedDate) ?>">

                        <div class="doctor-filter-field">
                            <label for="reschedule_slot_id">Available Time Slot</label>
                            <select id="reschedule_slot_id" name="slot_id" required>
                                <option value="">Select a time slot</option>
                                <?php foreach ($slotMap[$selectedDate] ?? [] as $slotOpt): ?>
                                    <option value="<?= dashboardEscape($slotOpt['slot_id']) ?>" <?= $slotOpt['slot_id'] === $selectedSlot ? 'selected' : '' ?>>
                                        <?= dashboardEscape($slotOpt['label']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="doctor-filter-field">
                            <label for="reschedule_reason">Reason for Rescheduling (Optional)</label>
                            <textarea id="reschedule_reason" name="reason" rows="3" maxlength="500" placeholder="Optional note for your doctor (max 500 characters)"></textarea>
                        </div>

                        <div class="reschedule-proposed-preview" id="reschedule-proposed-preview" aria-live="polite">
                            <strong>Proposed Appointment:</strong>
                            <span id="reschedule-proposed-text">Select a date and time slot above.</span>
                        </div>

                        <div class="reschedule-form-actions">
                            <button type="submit" class="ui-btn ui-btn--primary ui-btn--medium ui-btn--rounded-md">
                                <span class="ui-btn__text">Confirm Reschedule</span>
                            </button>
                            <a href="<?= dashboardEscape($detailsUrl) ?>" class="ui-btn ui-btn--outline ui-btn--medium ui-btn--rounded-md">Cancel</a>
                        </div>
                    </form>
                <?php endif; ?>
            </div>
            <?php echo renderCard(['content' => ob_get_clean(), 'padding' => 'medium', 'rounded' => 'lg', 'shadow' => 'none']); ?>
        </div>
    <?php endif; ?>
</div>

<?php if ($eligible && $availableDates !== []): ?>
<script>
    (() => {
        const slotMap = <?= json_encode($slotMap, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
        const dateLabels = <?= json_encode(array_combine(array_keys($availableDates), array_map($formatDateLabel, array_keys($availableDates))), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
        const dateSelect = document.getElementById('reschedule_date');
        const hiddenDate = document.getElementById('reschedule_hidden_date');
        const slotSelect = document.getElementById('reschedule_slot_id');
        const previewText = document.getElementById('reschedule-proposed-text');
        if (!dateSelect || !slotSelect || !hiddenDate || !previewText) return;

        function updatePreview() {
            const d = dateSelect.value;
            const opt = slotSelect.options[slotSelect.selectedIndex];
            if (d && opt && opt.value) {
                previewText.textContent = (dateLabels[d] || d) + ' · ' + opt.textContent.trim();
            } else {
                previewText.textContent = 'Select a date and time slot above.';
            }
        }

        function repopulateSlots() {
            const d = dateSelect.value;
            hiddenDate.value = d;
            const slots = slotMap[d] || [];
            const prevVal = slotSelect.value;
            slotSelect.innerHTML = '';
            const def = document.createElement('option');
            def.value = '';
            def.textContent = 'Select a time slot';
            slotSelect.appendChild(def);
            for (const s of slots) {
                const o = document.createElement('option');
                o.value = s.slot_id;
                o.textContent = s.label;
                if (s.slot_id === prevVal) o.selected = true;
                slotSelect.appendChild(o);
            }
            updatePreview();
        }

        dateSelect.addEventListener('change', repopulateSlots);
        slotSelect.addEventListener('change', updatePreview);
        updatePreview();
    })();
</script>
<?php endif; ?>

<?php
$content = ob_get_clean();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Reschedule Appointment | Healthcare Clinic</title>
    <link rel="stylesheet" href="/assets/css/theme.css">
    <link rel="stylesheet" href="/assets/css/components.css">
    <link rel="stylesheet" href="/assets/css/layout.css">
    <link rel="stylesheet" href="/assets/css/patient.css">
    <script defer src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js"></script>
    <script defer src="/assets/js/layout.js"></script>
</head>
<body>
<?= renderPatientLayout($account, [
    'activePage' => 'appointments',
    'pageTitle' => 'Reschedule Appointment',
    'pageDescription' => 'Select a new date and time for your upcoming appointment.',
    'breadcrumbs' => [
        ['label' => 'Patient Portal', 'url' => '/patient/index.php'],
        ['label' => 'My Appointments', 'url' => '/patient/appointments.php'],
        ['label' => 'Appointment Details', 'url' => $detailsUrl],
        ['label' => 'Reschedule'],
    ],
    'content' => $content,
], $patientName, $patientService ?? null) ?>
<script>document.addEventListener('DOMContentLoaded', () => { window.lucide?.createIcons(); });</script>
</body>
</html>
