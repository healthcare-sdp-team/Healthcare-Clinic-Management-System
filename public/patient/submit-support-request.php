<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth-guard.php';
require_once __DIR__ . '/../../app/views/patient/shell.php';
require_once __DIR__ . '/../../app/services/patient-service.php';
require_once __DIR__ . '/../../app/services/patient-flash.php';

$account = requireAccount('patient');
$service = new PatientService($account);

// Ensure CSRF token exists in session
AuthService::csrf();

$submissionId = vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex(random_bytes(16)), 4));
$formData = [
    'request_type' => '',
    'subject' => '',
    'description' => '',
    'clinic_id' => '',
    'appointment_id' => '',
];
$errors = [];

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $errorStatus = 422;
    // Validate CSRF
    $token = $_POST['csrf'] ?? null;
    if (!is_string($token) || !isset($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $token)) {
        $errors['_form'] = 'Invalid request. Please try again.';
        $errorStatus = 403;
    } elseif (!is_string($_POST['submission_id'] ?? null)
        || !preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD', $_POST['submission_id'])) {
        $errors['_form'] = 'Invalid submission. Please try again.';
    } else {
        $submissionId = $_POST['submission_id'];
        foreach ($formData as $name => $value) {
            $input = $_POST[$name] ?? '';
            if (!is_string($input) || !mb_check_encoding($input, 'UTF-8') || str_contains($input, "\0")) {
                $errors['_form'] = 'Invalid request fields. Please try again.';
                continue;
            }
            $formData[$name] = trim($input);
        }

        // Validate required fields
        if ($formData['request_type'] === '') {
            $errors['request_type'] = 'Please select a request type';
        } elseif (!in_array($formData['request_type'], ['inquiry', 'complaint', 'feedback', 'appointment_related'], true)) {
            $errors['request_type'] = 'Invalid request type';
        }

        if ($formData['subject'] === '') {
            $errors['subject'] = 'Subject is required';
        } elseif (mb_strlen($formData['subject'], 'UTF-8') > 150) {
            $errors['subject'] = 'Subject must be at most 150 characters';
        }

        if ($formData['description'] === '') {
            $errors['description'] = 'Description is required';
        } elseif (mb_strlen($formData['description'], 'UTF-8') > 4000) {
            $errors['description'] = 'Description must be at most 4000 characters';
        }

        // Validate optional UUIDs
        if ($formData['clinic_id'] !== '' && !preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD', $formData['clinic_id'])) {
            $errors['clinic_id'] = 'Invalid clinic reference';
        }

        if ($formData['appointment_id'] !== '' && !preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD', $formData['appointment_id'])) {
            $errors['appointment_id'] = 'Invalid appointment reference';
        }

        // If no validation errors, submit request
        if (empty($errors)) {
            $result = $service->submitSupportRequest(
                $formData['request_type'],
                $formData['subject'],
                $formData['description'],
                $formData['clinic_id'] !== '' ? $formData['clinic_id'] : null,
                $formData['appointment_id'] !== '' ? $formData['appointment_id'] : null,
                $submissionId
            );

            if ($result['success']) {
                $title = $result['duplicate'] ? 'Support Request Already Submitted' : 'Support Request Submitted';
                PatientFlash::push($account['id'], 'success', $title, 'Your support request reference is: ' . $result['reference']);
                header('Location: /patient/support-request-details.php?id=' . rawurlencode($result['id']), true, 303);
                exit();
            } else {
                $errors['_form'] = $result['error'] ?? 'Failed to submit request. Please try again.';
                $errorStatus = $result['http_status'] ?? 422;
            }
        }
    }
    if ($errors !== []) {
        http_response_code($errorStatus);
    }
}

// Fetch clinics for dropdown
$clinics = [];
$clinicOptionsUnavailable = false;
try {
    $clinics = $service->getClinics();
} catch (RuntimeException) {
    $clinicOptionsUnavailable = true;
    error_log('[patient_support] Clinic options unavailable.');
}

// Fetch patient's appointments for dropdown (only upcoming/past eligible ones)
$appointments = [];
$appointmentOptionsUnavailable = false;
try {
    $appointments = $service->getAppointmentsForSelection();
} catch (Exception) {
    $appointmentOptionsUnavailable = true;
    error_log('[patient_support] Appointment options unavailable.');
}

ob_start();
?>
<section class="patient-support-request" aria-label="Support request form">

    <form method="post" action="/patient/submit-support-request.php" class="patient-support-request__form"
          data-patient-loading="Submitting..."<?php if ($errors !== []): ?>
          data-patient-initial-values="<?= dashboardEscape(json_encode(array_fill_keys(array_keys($formData), ''), JSON_THROW_ON_ERROR)) ?>"<?php endif; ?>
          novalidate>
        <input type="hidden" name="csrf" value="<?= dashboardEscape(AuthService::csrf()) ?>">
        <input type="hidden" name="submission_id" value="<?= dashboardEscape($submissionId) ?>">

        <div class="patient-support-request__field">
            <label for="request_type">Request Type <span class="required" aria-hidden="true">*</span></label>
            <select id="request_type" name="request_type" required aria-required="true" <?= isset($errors['request_type']) ? 'aria-invalid="true" aria-describedby="request_type-guidance"' : '' ?>>
                <option value="">Select a request type</option>
                <option value="inquiry" <?= $formData['request_type'] === 'inquiry' ? 'selected' : '' ?>>General Inquiry</option>
                <option value="complaint" <?= $formData['request_type'] === 'complaint' ? 'selected' : '' ?>>Complaint</option>
                <option value="feedback" <?= $formData['request_type'] === 'feedback' ? 'selected' : '' ?>>Feedback</option>
                <option value="appointment_related" <?= $formData['request_type'] === 'appointment_related' ? 'selected' : '' ?>>Appointment-related Request</option>
            </select>
            <?php if (isset($errors['request_type'])): ?>
                <p id="request_type-guidance" class="field-error" role="alert"><?= dashboardEscape($errors['request_type']) ?></p>
            <?php endif; ?>
        </div>

        <div class="patient-support-request__field">
            <label for="subject">Subject <span class="required" aria-hidden="true">*</span></label>
            <input type="text" id="subject" name="subject" maxlength="150" required aria-required="true" value="<?= dashboardEscape($formData['subject']) ?>" aria-describedby="subject-guidance" <?= isset($errors['subject']) ? 'aria-invalid="true"' : '' ?>>
            <?php if (isset($errors['subject'])): ?>
                <p id="subject-guidance" class="field-error" role="alert"><?= dashboardEscape($errors['subject']) ?></p>
            <?php else: ?>
                <p id="subject-guidance" class="field-hint">Maximum 150 characters</p>
            <?php endif; ?>
        </div>

        <div class="patient-support-request__field patient-support-request__description">
            <label for="description">Description <span class="required" aria-hidden="true">*</span></label>
            <textarea id="description" name="description" rows="6" maxlength="4000" required aria-required="true" aria-describedby="description-guidance" <?= isset($errors['description']) ? 'aria-invalid="true"' : '' ?>><?= dashboardEscape($formData['description']) ?></textarea>
            <?php if (isset($errors['description'])): ?>
                <p id="description-guidance" class="field-error" role="alert"><?= dashboardEscape($errors['description']) ?></p>
            <?php else: ?>
                <p id="description-guidance" class="field-hint">Maximum 4000 characters. Please provide as much detail as possible.</p>
            <?php endif; ?>
        </div>

        <div class="patient-support-request__field">
            <label for="clinic_id">Relevant Clinic</label>
            <select id="clinic_id" name="clinic_id" aria-describedby="clinic_id-guidance" <?= isset($errors['clinic_id']) ? 'aria-invalid="true"' : '' ?>>
                <option value="">Select a clinic</option>
                <?php foreach ($clinics as $clinic): ?>
                    <option value="<?= dashboardEscape($clinic['id']) ?>" <?= $formData['clinic_id'] === $clinic['id'] ? 'selected' : '' ?>>
                        <?= dashboardEscape($clinic['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <?php if (isset($errors['clinic_id'])): ?>
                <p id="clinic_id-guidance" class="field-error" role="alert"><?= dashboardEscape($errors['clinic_id']) ?></p>
            <?php elseif ($clinicOptionsUnavailable): ?>
                <p id="clinic_id-guidance" class="field-hint" role="status">Clinic options could not be loaded. Reload this page if you need to link a clinic.</p>
            <?php else: ?>
                <p id="clinic_id-guidance" class="field-hint">Leave blank to send an inquiry, complaint, or feedback to the System Administrator. Selecting a clinic routes the request to that clinic’s Receptionist inbox. Appointment-related requests require the appointment’s clinic.</p>
            <?php endif; ?>
        </div>

        <div class="patient-support-request__field">
            <label for="appointment_id">Related Appointment</label>
            <select id="appointment_id" name="appointment_id" aria-describedby="appointment_id-guidance" <?= isset($errors['appointment_id']) ? 'aria-invalid="true"' : '' ?>>
                <option value="">Select an appointment</option>
                <?php foreach ($appointments as $appt): ?>
                    <option value="<?= dashboardEscape($appt['id']) ?>" data-clinic-id="<?= dashboardEscape($appt['clinic_id'] ?? '') ?>" <?= $formData['appointment_id'] === $appt['id'] ? 'selected' : '' ?>>
                        <?= dashboardEscape($appt['reference']) ?> - <?= dashboardEscape($appt['doctor_name']) ?> on <?= dashboardEscape($appt['date']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <?php if (isset($errors['appointment_id'])): ?>
                <p id="appointment_id-guidance" class="field-error" role="alert"><?= dashboardEscape($errors['appointment_id']) ?></p>
            <?php elseif ($appointmentOptionsUnavailable): ?>
                <p id="appointment_id-guidance" class="field-hint" role="status">Appointment options could not be loaded. Reload this page if you need to link an appointment.</p>
            <?php else: ?>
                <p id="appointment_id-guidance" class="field-hint">For an appointment-related request, select its clinic above, then choose the appointment.</p>
            <?php endif; ?>
        </div>

        <?php if (isset($errors['_form'])): ?>
            <div class="form-error" role="alert">
                <i data-lucide="alert-circle" aria-hidden="true"></i>
                <?= dashboardEscape($errors['_form']) ?>
            </div>
        <?php endif; ?>

        <div class="patient-support-request__actions">
            <a href="/patient/support.php" class="ui-btn ui-btn--outline ui-btn--large ui-btn--rounded-md">
                <i data-lucide="arrow-left" aria-hidden="true"></i>
                <span>Back to Support Centre</span>
            </a>
            <button type="submit" class="ui-btn ui-btn--primary ui-btn--large ui-btn--rounded-md" id="submit-btn">
                <i data-lucide="send" aria-hidden="true"></i>
                <span>Submit Request</span>
            </button>
        </div>
    </form>
</section>
<script>
(() => {
    const typeSelect = document.getElementById('request_type');
    const clinicSelect = document.getElementById('clinic_id');
    const appointmentSelect = document.getElementById('appointment_id');

    function updateAppointmentOptions() {
        const appointmentRelated = typeSelect.value === 'appointment_related';
        const clinicId = clinicSelect.value;
        clinicSelect.required = appointmentRelated;
        appointmentSelect.disabled = !appointmentRelated || clinicId === '';
        appointmentSelect.required = !appointmentSelect.disabled;
        for (const option of appointmentSelect.options) {
            if (option.value === '') continue;
            option.disabled = appointmentSelect.disabled || option.dataset.clinicId !== clinicId;
            option.hidden = option.disabled;
            if (option.selected && option.disabled) appointmentSelect.value = '';
        }
    }

    typeSelect.addEventListener('change', updateAppointmentOptions);
    clinicSelect.addEventListener('change', updateAppointmentOptions);
    updateAppointmentOptions();
})();
</script>
<?php $content = ob_get_clean();

$documentBody = renderPatientLayout($account, [
    'activePage' => 'submit-support-request',
    'pageTitle' => 'Submit Support Request',
    'pageDescription' => 'Send a support request and track its response.',
    'breadcrumbs' => [
        ['label' => 'Patient Portal', 'url' => '/patient/index.php'],
        ['label' => 'Support Centre', 'url' => '/patient/support.php'],
        ['label' => 'Submit Request'],
    ],
    'content' => $content,
]);
echo renderPatientDocument('Submit Support Request | Healthcare Clinic', $documentBody);
