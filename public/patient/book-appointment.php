<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth-guard.php';
require_once __DIR__ . '/../../app/views/patient/shell.php';
require_once __DIR__ . '/../../app/services/patient-flash.php';
require_once __DIR__ . '/../../app/components/ui/card.php';
require_once __DIR__ . '/../../app/components/ui/button.php';
require_once __DIR__ . '/../../app/services/patient-service.php';

$account = requireAccount('patient');

$timezone = new DateTimeZone('Asia/Colombo');
$today = new DateTimeImmutable('today', $timezone);

$minimumDate = $today->format('Y-m-d');
$maximumDate = $today->modify('+30 days')->format('Y-m-d');

$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
$input = $isPost ? $_POST : $_GET;

function bookingInput(array $input, string $key): string
{
    return is_string($input[$key] ?? null)
        ? trim($input[$key])
        : '';
}

function bookingRequestId(): string
{
    $bytes = random_bytes(16);

    $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
    $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

    return vsprintf(
        '%s%s-%s-%s-%s-%s%s%s',
        str_split(bin2hex($bytes), 4)
    );
}

function bookingSlotLabel(
    array $slot,
    DateTimeZone $timezone
): string {
    $start = new DateTimeImmutable($slot['start_at']);
    $end = new DateTimeImmutable($slot['end_at']);

    return $start->setTimezone($timezone)->format('h:i A')
        . ' - '
        . $end->setTimezone($timezone)->format('h:i A');
}

function logPatientBookingFailure(string $stage, Throwable $exception, ?string $rpc = null): void
{
    $status = $exception instanceof SupabaseException ? $exception->getCode() : 0;
    $code = $exception instanceof SupabaseException ? $exception->apiCode : null;
    $allowedCodes = ['22023', '23503', '23505', '23514', '23P01', '40001', '42501', 'PGRST202', 'PGRST301', 'PGRST503'];

    try {
        @error_log(sprintf(
            '[patient_booking] time=%s stage=%s rpc=%s http=%s code=%s category=%s',
            gmdate('c'),
            $stage,
            $rpc ?? 'none',
            $status >= 100 && $status <= 599 ? (string) $status : 'none',
            in_array($code, $allowedCodes, true) ? $code : 'none',
            $exception instanceof SupabaseException ? 'supabase' : 'application'
        ));
    } catch (Throwable) {
        // Diagnostics must never interrupt booking or recovery.
    }
}

$doctorCode = bookingInput($input, 'code');
$clinicServiceId = bookingInput($input, 'clinic_service');
$consultationTypeId = bookingInput($input, 'consultation_type');
$consultationTypes = [];
$appointmentDate = bookingInput($input, 'appointment_date');
$slotId = bookingInput($input, 'slot_id');
$reason = $isPost ? bookingInput($input, 'reason') : '';
$action = $isPost ? bookingInput($input, 'action') : '';
$requestId = bookingInput($input, 'request_id');

$selectedDoctor = null;
$selectedService = null;
$selectedSlot = null;
$historicalSlot = null;
$retryBlocked = false;
$recovering = false;
$stage = 'booking_context';

$services = [];
$slots = [];
$availableDates = [];
$availabilityLoaded = false;

$patientName = 'Patient';
$profile = null;

$error = '';
$loadError = false;
$showPreview = false;
$bookingSucceeded = false;
$appointmentReference = null;
$confirmationDoctorName = '';

$bookingUrl = '/patient/book-appointment.php?code='
    . rawurlencode($doctorCode);

$pending = $_SESSION['patient_booking_preview'] ?? null;
$pendingData = $pending['data'] ?? [];
$unresolved = ($pendingData['account_id'] ?? null) === $account['id']
    && ($pending['outcome_unknown'] ?? false) === true;

if ($isPost) {
    AuthService::verifyCsrf();

    $pending = $_SESSION['patient_booking_preview'] ?? null;
    $pendingData = $pending['data'] ?? [];
    $ownsPreview = ($pendingData['account_id'] ?? null) === $account['id']
        && ($pendingData['code'] ?? null) === $doctorCode;

    if (!$unresolved && $action === 'edit') {
        $clinicServiceId = '';
        $consultationTypeId = '';
        $appointmentDate = '';
        $slotId = '';
        $reason = '';

        if ($ownsPreview && ($pendingData['request_id'] ?? null) === $requestId) {
            unset($_SESSION['patient_booking_preview']);
            if (($pending['expires_at'] ?? 0) >= time()) {
                $clinicServiceId = $pendingData['clinic_service'];
                $consultationTypeId = $pendingData['consultation_type'] ?? '';
                $appointmentDate = $pendingData['appointment_date'];
                $slotId = $pendingData['slot_id'];
                $reason = $pendingData['reason'];
            } else {
                $error = 'This preview has expired. Please select your appointment again.';
            }
        } else {
            $error = 'This preview is no longer current. Please select your appointment again.';
        }
        $requestId = '';
    } elseif (!$unresolved && in_array($action, ['service', 'date', 'preview'], true)) {
        if ($ownsPreview) {
            unset($_SESSION['patient_booking_preview']);
        }

        if ($clinicServiceId !== bookingInput($input, 'previous_clinic_service')) {
            if ($action !== 'preview') {
                $consultationTypeId = '';
            }
            $appointmentDate = '';
            $slotId = '';
        } elseif ($appointmentDate !== bookingInput($input, 'previous_appointment_date')) {
            $slotId = '';
        }
    }
} elseif (!$unresolved) {
    // Consume the saved confirmation before any other booking-page reads.
    $success = $_SESSION['patient_booking_success'] ?? null;
    if (is_array($success)
        && ($success['account_id'] ?? null) === $account['id']
        && ($success['code'] ?? null) === $doctorCode) {
        $bookingSucceeded = true;
        $confirmationDoctorName = $success['doctor_name'] ?? '';
        $patientName = $success['patient_name'] ?? $patientName;
        unset($_SESSION['patient_booking_success']);

        try {
            $appointmentReference = (new PatientService($account))
                ->getAppointmentReferenceById($success['appointment_id']);
        } catch (Throwable $exception) {
            logPatientBookingFailure('booking_reference', $exception);
        }
    }
}

if (!$unresolved && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && session_status() === PHP_SESSION_ACTIVE && empty($_SESSION['patient_ui_flash'])) {
    AuthService::csrf();
    session_write_close();
}

try {
    if (!$bookingSucceeded && !$unresolved) {
        $patientService = new PatientService($account);
        $patientService->prefetch(['profile', 'doctors', 'services', 'unread_count']);
        $profile = $patientService->getProfile();

        if (!empty($profile['full_name'])) {
            $patientName = $profile['full_name'];
        }

        $selectedDoctor = $patientService->getDoctorByCode($doctorCode);

        if ($selectedDoctor === null) {
            http_response_code(404);
        }
    }

    if ($selectedDoctor !== null && $profile !== null) {

        $assignedServices = [];
        foreach ($selectedDoctor['assignments'] ?? [] as $assignment) {
            $assignedServices[$assignment['clinic']][$assignment['service']] = true;
        }

        $allServices =
            $patientService->getEligibleClinicServices();

        foreach ($allServices as $service) {

            if (isset($assignedServices[$service['clinic_name'] ?? ''][$service['service_name'] ?? ''])) {
                $services[] = $service;
            }
        }

        foreach ($services as $service) {

            if (
                ($service['clinic_service_id'] ?? '')
                === $clinicServiceId
            ) {
                $selectedService = $service;
                break;
            }
        }

        if ($action === 'edit' && $clinicServiceId !== '' && $selectedService === null) {
            $error = 'The previously selected clinic service is no longer available. Please select another service.';
            $clinicServiceId = '';
            $appointmentDate = '';
            $slotId = '';
        }

        $consultationTypes = $patientService->getConsultationTypes()[$selectedDoctor['doctor_code']][$clinicServiceId] ?? [];
        $validConsultationType = $consultationTypeId === ''
            ? $consultationTypes === []
            : isset($consultationTypes[$consultationTypeId]);

        $loadAvailability = static function () use ($patientService, $clinicServiceId, $doctorCode, $appointmentDate, $slotId): array {
            $dates = $patientService->getAvailableBookingDates($clinicServiceId, $doctorCode);
            $daySlots = $dates[$appointmentDate] ?? [];
            foreach ($daySlots as $slot) {
                if (($slot['slot_id'] ?? '') === $slotId) {
                    return [$dates, $daySlots, $slot];
                }
            }
            return [$dates, $daySlots, null];
        };

        // Confirm only a previously reviewed booking.
        if ($isPost && in_array($action, ['confirm', 'recheck'], true)) {

            $pending = $_SESSION['patient_booking_preview']
                ?? null;

            $submitted = [
                'account_id' => $account['id'],
                'code' => $doctorCode,
                'clinic_service' => $clinicServiceId,
                'appointment_date' => $appointmentDate,
                'slot_id' => $slotId,
                'reason' => $reason,
                'request_id' => $requestId,
            ];
            if ($consultationTypeId !== '') {
                $submitted['consultation_type'] = $consultationTypeId;
            }

            if (
                !is_array($pending) ||
                ($pending['data'] ?? null) !== $submitted ||
                ($pending['expires_at'] ?? 0) < time()
            ) {
                $error = 'Please preview your appointment again.';
            } elseif ($selectedService === null) {
                $error = 'The selected service is unavailable.';
            } elseif (!$validConsultationType) {
                $error = 'Please select an available consultation type and preview the appointment again.';
            } else {
                $historicalSlot = $pending['slot_times'] ?? null;
                $appointmentId = null;
                $recovering = ($pending['recheck_required'] ?? false) || $action === 'recheck';

                if ($recovering) {
                    $stage = 'retry_availability';
                    [$availableDates, $slots, $selectedSlot] = $loadAvailability();
                    $availabilityLoaded = true;
                    if ($selectedSlot !== null && $action === 'recheck') {
                        $showPreview = true;
                    }
                }

                if ($action === 'confirm' && (!$recovering || $selectedSlot !== null)) {
                    $rpc = $consultationTypeId === '' ? 'book_doctor_appointment' : 'book_doctor_appointment_with_type';
                    $_SESSION['patient_booking_preview']['outcome_unknown'] = true;
                    try {
                        $appointmentId = $patientService->bookAppointment(
                            $requestId,
                            $slotId,
                            $clinicServiceId,
                            $reason,
                            $consultationTypeId !== '' ? $consultationTypeId : null
                        );
                    } catch (Throwable $exception) {
                        logPatientBookingFailure('booking_submission', $exception, $rpc);
                        $code = $exception instanceof SupabaseException ? $exception->apiCode : null;
                        $status = $exception->getCode();
                        // A known database rejection rolled back the request. A missing or
                        // ambiguous response must be reconciled by its original request ID.
                        $rejected = $exception instanceof InvalidArgumentException
                            || ($exception instanceof SupabaseException && in_array($status, [400, 403, 409, 422], true)
                                && in_array($code, ['22023', '23503', '23514', '23P01', '40001', '42501'], true));
                        if ($rejected) {
                            unset($_SESSION['patient_booking_preview']['outcome_unknown']);
                            $_SESSION['patient_booking_preview']['recheck_required'] = true;
                            $recovering = true;
                            $availabilityLoaded = false;
                            $selectedSlot = null;
                            $error = $code === '22023'
                                ? 'The booking selection was declined. Check the clinic service and consultation type before trying again.'
                                : 'The appointment could not be booked. Review your selection before trying again.';
                            http_response_code(match ($code) {
                                '40001', '23P01' => 409,
                                '42501' => 403,
                                default => 422,
                            });
                        } else {
                            $unresolved = true;
                        }
                    }
                }

                if ($appointmentId !== null) {
                    $_SESSION['patient_booking_success'] = [
                        'account_id' => $account['id'],
                        'code' => $doctorCode,
                        'appointment_id' => $appointmentId,
                        'doctor_name' => $selectedDoctor['full_name'] ?? '',
                        'patient_name' => $patientName,
                    ];

                    unset($_SESSION['patient_booking_preview']);

                    PatientFlash::push(
                        $account['id'],
                        'success',
                        'Appointment Booked',
                        'Your appointment request was submitted and is pending confirmation.'
                    );

                    header('Location: ' . $bookingUrl, true, 303);
                    exit;
                }
            }
        }

        // Load all available dates for the selected doctor and service.
        if (!$unresolved && !$availabilityLoaded && $selectedService !== null) {
            $stage = $recovering ? 'retry_availability' : 'availability';
            [$availableDates, $slots, $selectedSlot] = $loadAvailability();
            $availabilityLoaded = true;
        }

        if ($recovering && !$unresolved) {
            if ($selectedSlot !== null) {
                $showPreview = true;
            } else {
                unset($_SESSION['patient_booking_preview']);
                $slotId = '';
                $error = 'The previously selected time slot is no longer available. Please select another time.';
                if ($slots === []) {
                    $appointmentDate = '';
                    $error = 'The previously selected time slot is no longer available. Please select another date and time.';
                }
            }
        }

        if (in_array($action, ['edit', 'service', 'date'], true) && $slotId !== '' && $selectedSlot === null) {
            $error = 'The previously selected time slot is no longer available. Please select another time.';
            $slotId = '';
            if ($slots === []) {
                $appointmentDate = '';
                $error = 'The previously selected time slot is no longer available. Please select another date and time.';
            }
        }

        // Prepare a server-validated booking preview.
        if ($isPost && $action === 'preview') {

            if ($selectedService === null) {

                $error = 'Please select a valid clinic service.';

            } elseif (!$validConsultationType) {

                $error = 'Please select an available consultation type.';

            } elseif ($selectedSlot === null) {

                $error = 'Please select an available time slot.';

            } elseif (strlen($reason) > 500) {

                $error = 'Reason must not exceed 500 bytes.';

            } else {

                $requestId = bookingRequestId();

                $_SESSION['patient_booking_preview'] = [
                    'data' => [
                        'account_id' => $account['id'],
                        'code' => $doctorCode,
                        'clinic_service' => $clinicServiceId,
                        'appointment_date' => $appointmentDate,
                        'slot_id' => $slotId,
                        'reason' => $reason,
                        'request_id' => $requestId,
                    ],
                    'expires_at' => time() + 900,
                    'slot_times' => [
                        'start_at' => $selectedSlot['start_at'],
                        'end_at' => $selectedSlot['end_at'],
                    ],
                    'labels' => [
                        'Doctor' => $selectedDoctor['full_name'] ?? '',
                        'Clinic' => $selectedService['clinic_name'] ?? '',
                        'Healthcare Service' => $selectedService['service_name'] ?? '',
                        'Consultation Type' => $consultationTypes[$consultationTypeId] ?? '',
                    ],
                ];
                if ($consultationTypeId !== '') {
                    $_SESSION['patient_booking_preview']['data']['consultation_type'] = $consultationTypeId;
                }

                $showPreview = true;
            }
        }
    }

} catch (Throwable $exception) {
    $invalidInput = $exception instanceof InvalidArgumentException && $stage === 'booking_context';
    http_response_code($invalidInput ? ($isPost ? 422 : 400) : 503);
    logPatientBookingFailure($stage, $exception);

    $error = $invalidInput
        ? 'The booking information is invalid. Please review your selection.'
        : 'Unable to process your request. Please try again later.';
    if ($stage === 'retry_availability') {
        $error = 'We could not verify whether your selected time is still available. Check availability before confirming.';
        $retryBlocked = true;
        $showPreview = true;
    }

    if ($selectedDoctor === null) {
        $loadError = true;
    }
}

if ($unresolved) {
    $pending = $_SESSION['patient_booking_preview'];
    $pendingData = $pending['data'];
    $bookingUrl = '/patient/book-appointment.php?code=' . rawurlencode($pendingData['code']);
    try {
        $appointmentReference = (new PatientService($account))->getAppointmentReferenceById($pendingData['request_id']);
    } catch (Throwable $exception) {
        logPatientBookingFailure('booking_reconciliation', $exception);
    }
    if ($appointmentReference !== null) {
        unset($_SESSION['patient_booking_preview']);
        $unresolved = false;
        $bookingSucceeded = true;
        $confirmationDoctorName = $pending['labels']['Doctor'] ?? '';
        $error = '';
    } else {
        http_response_code(503);
        $error = 'We could not verify whether the booking was completed. Check its status before making another booking. If the status remains unavailable, contact the clinic.';
    }
}

$pageTitle = 'Book Appointment';

$pageDescription =
    'Select a clinic service, appointment date and available time slot.';

$profileUrl = '/patient/doctor-profile.php?code='
    . rawurlencode($doctorCode);
$hasDoctorProfileLink = $selectedDoctor !== null || $bookingSucceeded;

$doctorName = $selectedDoctor['full_name'] ?? '';
$selectedClinicAddress = '';
if ($selectedService !== null && isset($patientService)) {
    $clinicAddresses = $patientService->getClinicAddresses();
    if ($clinicAddresses !== []) {
        try {
            foreach ($patientService->getServicesDirectory()['offerings'] ?? [] as $offering) {
                if (($offering['clinic_service_id'] ?? null) === ($selectedService['clinic_service_id'] ?? null)) {
                    $selectedClinicAddress = $clinicAddresses[strtolower((string) ($offering['clinic_id'] ?? ''))] ?? '';
                    break;
                }
            }
        } catch (SupabaseException) {
            // The booking service still supplies the clinic name.
        }
    }
}

$doctorSpecialisations = implode(
    ', ',
    $selectedDoctor['specialisations'] ?? []
);

$scrollInput = bookingInput($_POST, 'booking_scroll_y');
$restoreBookingScroll = $isPost && !$bookingSucceeded
    && in_array($action, ['service', 'date', 'preview', 'edit', 'recheck', 'confirm'], true)
    && preg_match('/\A[0-9]{1,6}\z/', $scrollInput) === 1;

ob_start();
?>

<div class="patient-dashboard" id="patient-booking"
     <?= $restoreBookingScroll ? 'data-scroll-y="' . (int) $scrollInput . '" data-booking-action="' . dashboardEscape($action) . '"' : '' ?>>

    <div class="doctor-detail-navigation">

        <a href="<?= dashboardEscape(
            $hasDoctorProfileLink
                ? $profileUrl
                : '/patient/doctors.php'
        ) ?>" class="doctor-back-link">

            <i data-lucide="arrow-left"></i>

            <?= $hasDoctorProfileLink
                ? 'Back to Doctor Profile'
                : 'Back to Doctors' ?>

        </a>

    </div>

    <?php if ($error !== ''): ?>

        <section class="booking-card" id="booking-error" role="alert" tabindex="-1">

            <p class="booking-error-text">
                <?= dashboardEscape($error) ?>
            </p>

        </section>

    <?php endif; ?>

    <?php if ($unresolved): ?>

        <section class="booking-preview">
            <h2>Previous Booking Request</h2>
            <div class="booking-preview-details">
                <?php foreach (($pending['labels'] ?? []) + [
                    'Appointment Date' => $pendingData['appointment_date'],
                    'Requested Time' => isset($pending['slot_times']) ? bookingSlotLabel($pending['slot_times'], $timezone) : '',
                    'Reason for Visit' => $pendingData['reason'],
                ] as $label => $value): ?>
                    <?php if ($value !== ''): ?>
                        <div><span><?= dashboardEscape($label) ?></span><strong><?= dashboardEscape($value) ?></strong></div>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>
            <a class="ui-btn ui-btn--outline ui-btn--medium" href="<?= dashboardEscape($bookingUrl) ?>">Check Booking Status</a>
        </section>

    <?php elseif ($loadError): ?>

        <div class="doctor-empty">

            <i data-lucide="alert-circle"></i>

            <h3>Unable to load booking information</h3>

            <a href="<?= dashboardEscape($bookingUrl) ?>">
                Try Again
            </a>

        </div>

    <?php elseif (!$bookingSucceeded && $selectedDoctor === null): ?>

        <div class="doctor-empty">

            <i data-lucide="user-round-x"></i>

            <h3>Doctor not found</h3>

            <p>Please select a valid doctor.</p>

            <a href="/patient/doctors.php">
                Find Doctors
            </a>

        </div>

    <?php elseif (!$bookingSucceeded && $profile === null): ?>

        <section class="booking-card">

            <h2>Patient Profile Required</h2>

            <p>
                No patient profile is linked to your account.
                Please contact the clinic administration
                before booking an appointment.
            </p>

        </section>

    <?php elseif ($bookingSucceeded): ?>

        <section class="booking-preview">

            <div class="booking-preview-icon">
                <i data-lucide="check-circle"></i>
            </div>

            <h2>Appointment Created Successfully</h2>

            <p>Your appointment request is pending confirmation.</p>

            <?php if ($appointmentReference === null): ?>
                <p>Your appointment details could not be loaded. You can find your booking in My Appointments.</p>
            <?php endif; ?>

            <?php if ($confirmationDoctorName !== '' || $appointmentReference !== null): ?>
                <div class="booking-preview-details">
                    <?php if ($confirmationDoctorName !== ''): ?>
                        <div>
                            <span>Doctor</span>
                            <strong><?= dashboardEscape($confirmationDoctorName) ?></strong>
                        </div>
                    <?php endif; ?>

                    <?php if ($appointmentReference !== null): ?>
                        <div>
                            <span>Booking Reference</span>
                            <strong><?= dashboardEscape($appointmentReference) ?></strong>
                        </div>
                    <?php endif; ?>

                </div>
            <?php endif; ?>

            <div class="patient-action-buttons">
                <?php if ($appointmentReference !== null): ?>
                    <a href="/patient/appointment-details.php?reference=<?= dashboardEscape(rawurlencode($appointmentReference)) ?>"
                       class="ui-btn ui-btn--primary ui-btn--medium ui-btn--rounded-md">
                        <span class="ui-btn__text">View Appointment Details</span>
                    </a>
                <?php endif; ?>
                <a href="/patient/appointments.php"
                   class="ui-btn ui-btn--outline ui-btn--medium ui-btn--rounded-md">
                    <span class="ui-btn__text">My Appointments</span>
                </a>
            </div>

        </section>

    <?php else: ?>

        <section class="booking-doctor-card">

            <div class="doctor-avatar">
                <i data-lucide="stethoscope"></i>
            </div>

            <div class="booking-doctor-info">

                <h2>
                    <?= dashboardEscape($doctorName) ?>
                </h2>

                <p class="doctor-specialisation">
                    <?= dashboardEscape($doctorSpecialisations) ?>
                </p>

                <p>
                    <?= dashboardEscape(
                        $selectedDoctor['designation'] ?? ''
                    ) ?>
                </p>

            </div>

        </section>

        <?php if ($showPreview): ?>

            <section class="booking-preview">

                <div class="booking-preview-icon">
                    <i data-lucide="clipboard-check"></i>
                </div>

                <h2 id="booking-review-title" tabindex="-1">Review Your Appointment</h2>

                <div class="booking-preview-details">

                    <div>
                        <span>Doctor</span>
                        <strong>
                            <?= dashboardEscape($doctorName) ?>
                        </strong>
                    </div>

                    <div>
                        <span>Clinic</span>
                        <strong>
                            <?= dashboardEscape(
                                $selectedService['clinic_name'] ?? ''
                            ) ?>
                        </strong>
                        <?php if ($selectedClinicAddress !== ''): ?>
                            <span><?= dashboardEscape($selectedClinicAddress) ?></span>
                        <?php endif; ?>
                    </div>

                    <div>
                        <span>Healthcare Service</span>
                        <strong>
                            <?= dashboardEscape(
                                $selectedService['service_name'] ?? ''
                            ) ?>
                        </strong>
                    </div>

                    <div>
                        <span>Appointment Date</span>
                        <strong>
                            <?= dashboardEscape($appointmentDate) ?>
                        </strong>
                    </div>

                    <div>
                        <span><?= $retryBlocked ? 'Previously Selected Time' : 'Time Slot' ?></span>
                        <strong>
                            <?= dashboardEscape(
                                ($selectedSlot ?? $historicalSlot) !== null
                                    ? bookingSlotLabel(
                                        $selectedSlot ?? $historicalSlot,
                                        $timezone
                                    )
                                    : 'Time unavailable'
                            ) ?>
                        </strong>
                    </div>

                    <div>
                        <span>Reason for Visit</span>
                        <strong>
                            <?= dashboardEscape(
                                $reason ?: 'Not provided'
                            ) ?>
                        </strong>
                    </div>

                </div>

                <form method="post"
                      action="/patient/book-appointment.php">

                    <?php if ($consultationTypeId !== ''): ?>
                        <p>Consultation type: <strong><?= dashboardEscape($consultationTypes[$consultationTypeId] ?? 'Unavailable') ?></strong></p>
                    <?php endif; ?>

                    <input type="hidden" name="csrf"
                           value="<?= dashboardEscape(
                               AuthService::csrf()
                           ) ?>">

                    <?php foreach ([
                        'code' => $doctorCode,
                        'clinic_service' => $clinicServiceId,
                        'consultation_type' => $consultationTypeId,
                        'appointment_date' => $appointmentDate,
                        'slot_id' => $slotId,
                        'reason' => $reason,
                        'request_id' => $requestId,
                    ] as $key => $value): ?>

                        <input type="hidden"
                               name="<?= dashboardEscape($key) ?>"
                               value="<?= dashboardEscape($value) ?>">

                    <?php endforeach; ?>

                    <div class="booking-review-actions">
                        <?php if ($retryBlocked): ?>
                            <?= renderButton([
                                'text' => 'Check Availability',
                                'type' => 'submit',
                                'variant' => 'outline',
                                'size' => 'medium',
                                'name' => 'action',
                                'value' => 'recheck',
                            ]) ?>
                        <?php else: ?>
                            <?= renderButton([
                                'text' => 'Edit Appointment',
                                'type' => 'submit',
                                'variant' => 'outline',
                                'size' => 'medium',
                                'name' => 'action',
                                'value' => 'edit',
                            ]) ?>

                            <?= renderButton([
                                'text' => 'Confirm Appointment',
                                'type' => 'submit',
                                'variant' => 'primary',
                                'size' => 'medium',
                                'name' => 'action',
                                'value' => 'confirm',
                            ]) ?>
                        <?php endif; ?>
                    </div>

                </form>

            </section>

        <?php else: ?>

            <div class="booking-grid">

                <section class="booking-card">

                    <h2 id="booking-details-title" tabindex="-1">Appointment Details</h2>

                    <p class="booking-description">
                        Select a service to view available dates and times.
                    </p>

                    <form method="post"
                          action="/patient/book-appointment.php">

                        <input type="hidden" name="csrf" value="<?= dashboardEscape(AuthService::csrf()) ?>">
                        <input type="hidden" name="previous_clinic_service" value="<?= dashboardEscape($clinicServiceId) ?>">
                        <input type="hidden" name="previous_appointment_date" value="<?= dashboardEscape($appointmentDate) ?>">
                        <input type="hidden"
                               name="code"
                               value="<?= dashboardEscape(
                                   $doctorCode
                               ) ?>">

                        <div class="booking-field">

                            <label for="clinic-service">
                                Clinic and Healthcare Service
                            </label>

                            <select id="clinic-service"
                                    name="clinic_service"
                                    class="patient-form-select"
                                    required>

                                <option value="">
                                    Select clinic service
                                </option>

                                <?php foreach ($services as $service): ?>

                                    <option
                                        value="<?= dashboardEscape(
                                            $service['clinic_service_id']
                                        ) ?>"
                                        <?= $clinicServiceId ===
                                            $service['clinic_service_id']
                                            ? 'selected' : '' ?>
                                    >

                                        <?= dashboardEscape(
                                            $service['clinic_name']
                                            . ' - '
                                            . $service['service_name']
                                        ) ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        <button type="submit" name="action" value="service" formnovalidate
                                class="ui-btn ui-btn--primary ui-btn--medium ui-btn--rounded-md ui-btn--hover ui-btn--full"
                                <?= empty($services) ? 'disabled' : '' ?>>
                            <span class="ui-btn__text">Show Available Dates</span>
                        </button>

                        <?php if ($consultationTypes !== []): ?>
                            <div class="booking-field">
                                <label for="consultation-type">Consultation Type</label>
                                <select id="consultation-type" name="consultation_type" class="patient-form-select" required>
                                    <option value="">Select consultation type</option>
                                    <?php foreach ($consultationTypes as $id => $name): ?>
                                        <option value="<?= dashboardEscape($id) ?>" <?= $id === $consultationTypeId ? 'selected' : '' ?>>
                                            <?= dashboardEscape($name) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        <?php endif; ?>

                        <?php if (empty($services)): ?>

                            <p class="booking-error-text">
                                No eligible clinic services are available.
                            </p>

                        <?php endif; ?>

                        <?php if ($availabilityLoaded): ?>
                            <div class="booking-schedule">
                                <h3>Available Dates (Next 30 Days)</h3>
                                <?php if (empty($availableDates)): ?>
                                    <p>No available dates were found for this doctor and service.</p>
                                <?php else: ?>
                                    <div class="booking-field">
                                        <label for="appointment-date">Select an available date</label>
                                        <select id="appointment-date" name="appointment_date" required>
                                            <option value="">Select date</option>
                                            <?php foreach ($availableDates as $date => $daySlots): ?>
                                                <option value="<?= dashboardEscape($date) ?>" <?= $appointmentDate === $date ? 'selected' : '' ?>>
                                                    <?= dashboardEscape((new DateTimeImmutable($date, $timezone))->format('D, d M Y') . ' — ' . count($daySlots) . ' available slots') ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <button type="submit" name="action" value="date" formnovalidate
                                            class="ui-btn ui-btn--primary ui-btn--medium ui-btn--rounded-md ui-btn--hover ui-btn--full">
                                        <span class="ui-btn__text">Show Available Times</span>
                                    </button>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>

                        <?php
                        $slotsByDateMap = [];
                        if ($availabilityLoaded && !empty($availableDates)) {
                            foreach ($availableDates as $dateKey => $daySlotList) {
                                $slotsByDateMap[$dateKey] = array_map(
                                    static fn(array $s): array => [
                                        'id' => (string) ($s['slot_id'] ?? ''),
                                        'label' => bookingSlotLabel($s, $timezone),
                                    ],
                                    $daySlotList
                                );
                            }
                        }
                        $hasTimeScheduleContainer =
                            ($selectedService !== null && $appointmentDate !== '') ||
                            !empty($slotsByDateMap);
                        $showTimeSchedule = $selectedService !== null && $appointmentDate !== '';
                        ?>

                        <?php if ($hasTimeScheduleContainer): ?>

                            <div class="booking-schedule" id="booking-time-schedule"<?= $showTimeSchedule ? '' : ' hidden' ?>>

                                <h3>Available Time Slots</h3>

                                <p id="booking-no-slots-message"<?= ($showTimeSchedule && empty($slots)) ? '' : ' hidden' ?>>
                                    No available slots were found.
                                    Please select another date or service.
                                </p>

                                <div class="booking-field" id="booking-slot-field"<?= ($showTimeSchedule && !empty($slots)) ? '' : ' hidden' ?>>

                                    <label for="slot-id">
                                        Consultation Time
                                    </label>

                                    <select id="slot-id"
                                            name="slot_id"
                                            <?= ($showTimeSchedule && !empty($slots)) ? 'required' : '' ?>>

                                        <option value="">
                                            Select available time
                                        </option>

                                        <?php foreach ($slots as $slot): ?>

                                            <option
                                                value="<?= dashboardEscape(
                                                    $slot['slot_id']
                                                ) ?>"
                                                <?= $slotId === $slot['slot_id']
                                                    ? 'selected' : '' ?>
                                            >

                                                <?= dashboardEscape(
                                                    bookingSlotLabel(
                                                        $slot,
                                                        $timezone
                                                    )
                                                ) ?>

                                            </option>

                                        <?php endforeach; ?>

                                    </select>

                                </div>

                            </div>

                        <?php endif; ?>

                        <?php if (!empty($slotsByDateMap)): ?>
                            <script id="booking-slots-data" type="application/json"><?= json_encode(
                                $slotsByDateMap,
                                JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
                            ) ?></script>
                        <?php endif; ?>

                        <div class="booking-field">
                            <label for="reason">Reason for Visit (Optional)</label>
                            <textarea id="reason" name="reason" rows="4" maxlength="500"
                                      placeholder="Enter your reason for consultation"><?= dashboardEscape($reason) ?></textarea>
                        </div>

                        <?php if ($slots !== []): ?>
                            <?= renderButton([
                                'text' => 'Preview Appointment',
                                'type' => 'submit',
                                'variant' => 'primary',
                                'fullWidth' => true,
                                'name' => 'action',
                                'value' => 'preview',
                            ]) ?>
                        <?php endif; ?>
                    </form>

                </section>

                <section class="booking-card booking-summary">

                    <h2>Booking Summary</h2>

                    <div class="booking-summary-item">

                        <span>Patient</span>

                        <strong>
                            <?= dashboardEscape($patientName) ?>
                        </strong>

                    </div>

                    <div class="booking-summary-item">

                        <span>Doctor</span>

                        <strong>
                            <?= dashboardEscape($doctorName) ?>
                        </strong>

                    </div>

                    <div class="booking-summary-item">

                        <span>Clinic</span>

                        <strong>
                            <?= dashboardEscape(
                                $selectedService['clinic_name']
                                ?? 'Not selected'
                            ) ?>
                        </strong>
                        <?php if ($selectedClinicAddress !== ''): ?>
                            <span><?= dashboardEscape($selectedClinicAddress) ?></span>
                        <?php endif; ?>

                    </div>

                    <div class="booking-summary-item">

                        <span>Service</span>

                        <strong>
                            <?= dashboardEscape(
                                $selectedService['service_name']
                                ?? 'Not selected'
                            ) ?>
                        </strong>

                    </div>

                    <div class="booking-summary-item">

                        <span>Appointment Date</span>

                        <strong>
                            <?= dashboardEscape(
                                $appointmentDate ?: 'Not selected'
                            ) ?>
                        </strong>

                    </div>

                    <div class="booking-notice">

                        <i data-lucide="info"></i>

                        <p>
                            Availability is checked again when
                            your appointment is submitted.
                            No online payment is processed.
                        </p>

                    </div>

                    <a href="<?= dashboardEscape($profileUrl) ?>"
                       class="ui-btn ui-btn--outline ui-btn--medium ui-btn--rounded-md ui-btn--full">

                        <span class="ui-btn__text">
                            Cancel
                        </span>

                    </a>

                </section>

            </div>

        <?php endif; ?>

    <?php endif; ?>

</div>

<script>
    (function () {
        const booking = document.getElementById('patient-booking');
        booking.querySelectorAll('form[method="post"]').forEach((form) => {
            form.addEventListener('submit', () => {
                let position = form.elements.namedItem('booking_scroll_y');
                if (!position) {
                    position = document.createElement('input');
                    position.type = 'hidden';
                    position.name = 'booking_scroll_y';
                    form.append(position);
                }
                position.value = String(Math.max(0, Math.round(window.scrollY)));
            });
        });

        if (booking.dataset.scrollY !== undefined) {
            requestAnimationFrame(() => {
                if (!booking.isConnected) return;
                const action = booking.dataset.bookingAction;
                const candidates = ['#booking-error', '#booking-review-title'];
                if (action === 'service') candidates.push('#consultation-type', '#appointment-date');
                if (action === 'date') candidates.push('#slot-id', '#appointment-date');
                candidates.push('#booking-details-title');
                const target = candidates.map((selector) => booking.querySelector(selector))
                    .find((element) => element && element.getClientRects().length);
                const maxScroll = Math.max(0, document.documentElement.scrollHeight - window.innerHeight);
                let top = Math.min(Number(booking.dataset.scrollY), maxScroll);
                if (target) {
                    const bounds = target.getBoundingClientRect();
                    const targetTop = bounds.top + window.scrollY;
                    const relativeTop = targetTop - top;
                    const headerBottom = document.querySelector('.dashboard-topbar')?.getBoundingClientRect().bottom ?? 0;
                    if (relativeTop < Math.max(16, headerBottom + 8) || relativeTop + bounds.height > window.innerHeight - 16) {
                        top = Math.min(maxScroll, Math.max(0, targetTop - window.innerHeight / 3));
                    }
                    target.focus({ preventScroll: true });
                }
                window.scrollTo({ top, behavior: 'instant' });
            });
        }

        const dateSelect = document.getElementById('appointment-date');
        const dataNode = document.getElementById('booking-slots-data');
        const scheduleEl = document.getElementById('booking-time-schedule');
        const slotField = document.getElementById('booking-slot-field');
        const slotSelect = document.getElementById('slot-id');
        const emptyMsg = document.getElementById('booking-no-slots-message');
        if (!dateSelect || !dataNode || !scheduleEl || !slotField || !slotSelect) {
            return;
        }
        let slotsByDate = {};
        try {
            slotsByDate = JSON.parse(dataNode.textContent || '{}') || {};
        } catch (_) {
            return;
        }
        const summaryDateStrong = Array.from(
            document.querySelectorAll('.booking-summary-item')
        ).find((item) => item.querySelector('span')?.textContent?.trim() === 'Date')?.querySelector('strong');

        dateSelect.addEventListener('change', () => {
            const chosenDate = dateSelect.value;
            if (summaryDateStrong) {
                summaryDateStrong.textContent = chosenDate || 'Not selected';
            }
            if (!chosenDate) {
                scheduleEl.hidden = true;
                slotField.hidden = true;
                if (emptyMsg) {
                    emptyMsg.hidden = true;
                }
                slotSelect.required = false;
                slotSelect.value = '';
                return;
            }
            const daySlots = Array.isArray(slotsByDate[chosenDate]) ? slotsByDate[chosenDate] : [];
            scheduleEl.hidden = false;
            slotSelect.innerHTML = '';
            const placeholder = document.createElement('option');
            placeholder.value = '';
            placeholder.textContent = 'Select available time';
            slotSelect.appendChild(placeholder);
            if (daySlots.length === 0) {
                slotField.hidden = true;
                slotSelect.required = false;
                if (emptyMsg) {
                    emptyMsg.hidden = false;
                }
                return;
            }
            daySlots.forEach((slot) => {
                const opt = document.createElement('option');
                opt.value = String(slot.id || '');
                opt.textContent = String(slot.label || '');
                slotSelect.appendChild(opt);
            });
            slotField.hidden = false;
            slotSelect.required = true;
            if (emptyMsg) {
                emptyMsg.hidden = true;
            }
        });
    })();
</script>

<?php $content = ob_get_clean();
$head = <<<'HTML'
<style>
        .booking-review-actions {
            display: flex;
            justify-content: flex-end;
            gap: 14px;
        }

        @media (max-width: 640px) {
            .booking-review-actions {
                flex-direction: column;
            }

            .booking-review-actions > .ui-btn {
                width: 100%;
            }
        }
    </style>
HTML;

$documentBody = renderPatientLayout($account, [

    'activePage' => 'doctors',

    'pageTitle' => $pageTitle,

    'pageDescription' => $pageDescription,

    'breadcrumbs' => [
        ['label' => 'Patient Portal', 'url' => '/patient/index.php'],
        ['label' => 'Find Doctors', 'url' => '/patient/doctors.php'],
        ['label' => 'Book Appointment'],
    ],

    'content' => $content,

], $patientName, $patientService ?? null);
echo renderPatientDocument('Book Appointment | Healthcare Clinic', $documentBody, $head);
