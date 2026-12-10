<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth-guard.php';
requireAccount('doctor');
header('Cache-Control: private, no-store');
header('Referrer-Policy: no-referrer');

ob_start();
require_once __DIR__ . '/../../app/views/availability-shared.php';
require_once __DIR__ . '/../../app/views/doctor/appointments.php';
require_once __DIR__ . '/../../app/services/doctor-consultation-service.php';
require_once __DIR__ . '/../../app/views/doctor/consultations.php';
ob_clean();

$appointmentId = availabilityUuid(availabilityQuery('appointment'));
$versionId = availabilityUuid(availabilityQuery('version'));
$appointmentUrl = doctorConsultationUrl(['appointment' => $appointmentId]);
$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
$download = !$isPost && availabilityQuery('download') === 'prescription';
$action = $isPost ? availabilityField('action') : '';
$error = null;
$title = 'Consultation Management';
$description = 'Start eligible visits, resume clinical drafts and review completed consultations.';
$payload = [];
$fieldErrors = [];

if ($isPost) {
    AuthService::verifyCsrf();
}

try {
    if ($appointmentId === null && (isset($_GET['appointment']) || $isPost || $download)) {
        http_response_code(404);
        $error = 'Consultation unavailable.';
    } elseif ($appointmentId === null) {
        renderDoctorConsultationManagement();
    } else {
        $appointment = availabilityRpc('get_doctor_appointment_details', ['appointment' => $appointmentId]);
        if (!$appointment) {
            http_response_code(404);
            $error = 'Consultation unavailable.';
        } else {
            $consultation = availabilityRows('consultations', [
                'appointment_id' => 'eq.' . $appointmentId,
                'select' => 'id,consultation_code,status,started_at,completed_at',
            ])[0] ?? null;

            if ($action === 'start') {
                try {
                    if (!$consultation) {
                        availabilityRpc('start_doctor_consultation', ['appointment' => $appointmentId,
                            'expected_version' => (int) availabilityField('version')]);
                        $_SESSION['availability_notice'] = 'Consultation started.';
                    }
                    authRedirect($appointmentUrl);
                } catch (SupabaseException $failure) {
                    if ($failure->apiCode === '40001' && availabilityRows('consultations', [
                        'appointment_id' => 'eq.' . $appointmentId, 'select' => 'id',
                    ])) {
                        authRedirect($appointmentUrl);
                    }
                    $error = doctorConsultationError($failure);
                }
            }

            if (!$consultation) {
                $context = availabilityRpc('doctor_consultation_read_context', ['appointment' => $appointmentId]);
                if (!$download && ($context['can_start'] ?? false)) {
                    $title = 'Start Consultation';
                    $description = 'Confirm the appointment before opening the clinical workspace.';
                    renderDoctorConsultationStart($appointment, $appointmentUrl, $error === null);
                } else {
                    http_response_code($error ? 409 : 404);
                    $error ??= 'This appointment is unavailable for consultation. Review its status in Appointments.';
                }
            } else {
                $versions = availabilityRows('consultation_versions', [
                    'consultation_id' => 'eq.' . $consultation['id'], 'order' => 'version_number.desc,id',
                ]);
                $latest = $versions[0] ?? null;
                $version = $latest;
                if (isset($_GET['version'])) {
                    $version = array_column($versions, null, 'id')[$versionId] ?? null;
                } elseif (availabilityQuery('view') === 'published') {
                    $version = current(array_filter($versions, static fn(array $entry): bool => $entry['status'] === 'published'));
                }
                if (!$version || ($download && $version['status'] !== 'published')) {
                    http_response_code(404);
                    $error = 'Consultation version unavailable.';
                } else {
                    if ($isPost && $action !== 'start') {
                        try {
                            if ($action === 'amend' && $version['id'] === $latest['id'] && $version['status'] === 'published') {
                                $reason = availabilityField('reason');
                                if (!preg_match('/\A.{1,500}\z/us', $reason) || !preg_match('/\S/u', $reason)) {
                                    $fieldErrors['reason'] = 'Enter an amendment reason of up to 500 characters.';
                                } else {
                                    availabilityRpc('amend_doctor_consultation', ['consultation' => $consultation['id'],
                                        'expected_version' => (int) availabilityField('version'), 'reason' => $reason]);
                                    $_SESSION['availability_notice'] = 'Amendment draft created.';
                                    authRedirect($appointmentUrl);
                                }
                            } elseif (in_array($action, ['save', 'complete'], true) && availabilityField('draft') === $version['id']) {
                                [$payload, $fieldErrors] = doctorConsultationPayload($action === 'complete');
                                if ($version['status'] !== 'draft') {
                                    throw new SupabaseException('Version changed.', apiCode: '40001');
                                }
                                if (!$fieldErrors) {
                                    availabilityRpc($action === 'complete' ? 'complete_doctor_consultation'
                                        : 'save_doctor_consultation_draft', $payload + [
                                            'version_id' => $version['id'], 'expected_updated_at' => availabilityField('updated_at'),
                                        ]);
                                    $_SESSION['availability_notice'] = $action === 'save' ? 'Consultation draft saved.'
                                        : ((int) $version['version_number'] === 1 ? 'Consultation completed.' : 'Amendment published.');
                                    authRedirect($appointmentUrl);
                                }
                                $payload['submitted_updated_at'] = availabilityField('updated_at');
                            } else {
                                $error = 'This action is unavailable for the selected version.';
                            }
                            if ($fieldErrors) {
                                $error = 'Review the highlighted fields.';
                            }
                        } catch (SupabaseException $failure) {
                            $error = doctorConsultationError($failure);
                            if ($payload) {
                                $payload['submitted_updated_at'] = availabilityField('updated_at');
                            }
                        }
                    }

                    $items = $payload && $version['status'] === 'draft' ? [] : availabilityRows('prescription_items', [
                        'consultation_version_id' => 'eq.' . $version['id'],
                        'select' => 'medicine_name,dosage,frequency,duration,instructions', 'order' => 'display_order,id',
                    ]);
                    if ($download) {
                        if (!$items) {
                            http_response_code(404);
                            $error = 'This version has no prescription.';
                        } else {
                            require_once __DIR__ . '/../../app/services/doctor-prescription-pdf.php';
                            $pdf = doctorPrescriptionPdf($appointment, $consultation, $version, $items);
                            $filename = preg_replace('/[^A-Z0-9-]/i', '', $consultation['consultation_code']);
                            ob_end_clean();
                            header('Content-Type: application/pdf');
                            header('X-Content-Type-Options: nosniff');
                            header('Content-Disposition: attachment; filename="' . $filename . '-v' . (int) $version['version_number'] . '.pdf"');
                            header('Content-Length: ' . strlen($pdf));
                            echo $pdf;
                            exit;
                        }
                    } elseif ($version['status'] === 'draft') {
                        $title = (int) $version['version_number'] === 1 ? 'Consultation Workspace' : 'Amend Consultation';
                        $description = 'Record clinical findings, treatment and follow-up for this visit.';
                        $historyError = false;
                        try {
                            $history = availabilityRpc('doctor_consultation_read_context', ['appointment' => $appointmentId])['history'] ?? [];
                        } catch (SupabaseException) {
                            $history = [];
                            $historyError = true;
                        }
                        renderDoctorConsultationWorkspace($appointment, $consultation, $version, $versions,
                            $payload ?: $version + ['prescriptions' => $items], $fieldErrors, $history, $historyError);
                    } else {
                        $title = 'Completed Consultation';
                        $description = 'Review the clinical record, prescription and publication history.';
                        if ($payload) {
                            renderDoctorConsultationRecovery($payload);
                        }
                        renderDoctorConsultationDetails($appointment, $consultation, $version, $versions, $items, $fieldErrors);
                    }
                }
            }
        }
    }
} catch (UnexpectedValueException $failure) {
    ob_clean();
    http_response_code(422);
    $error = 'This prescription contains characters the PDF export cannot render. The published prescription remains available in the consultation details.';
} catch (RuntimeException $failure) {
    ob_clean();
    http_response_code(503);
    $error = $download ? 'The prescription PDF could not be generated. Please try again.'
        : 'Consultation information is currently unavailable. Please try again.';
}
if (ob_get_length() === 0) {
    renderDoctorConsultationBack();
}
$content = '<link rel="stylesheet" href="/assets/css/doctor-consultations.css">'
    . '<div class="consultation-page">' . ob_get_clean() . '</div>';
require_once __DIR__ . '/../../app/views/doctor/shell.php';
renderDoctorWorkspace('consultations', $title, $description, $content, $error);
