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

$requestId = $_GET['id'] ?? '';

if (!is_string($requestId) || !preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD', $requestId)) {
    PatientFlash::push($account['id'], 'error', 'Invalid Reference', 'Invalid support request reference.');
    header('Location: /patient/my-support-requests.php');
    exit();
}

try {
    $request = $service->getSupportRequest($requestId);
} catch (RuntimeException) {
    PatientFlash::push($account['id'], 'error', 'Request Unavailable', 'Support request details are temporarily unavailable. Please try again.');
    header('Location: /patient/my-support-requests.php', true, 303);
    exit();
}

if ($request === null) {
    PatientFlash::push($account['id'], 'error', 'Not Found', 'Support request not found.');
    header('Location: /patient/my-support-requests.php');
    exit();
}

// Status display mapping
$statusLabels = PatientService::SUPPORT_STATUSES;
$typeLabels = PatientService::SUPPORT_TYPES;
$timezone = new DateTimeZone('Asia/Colombo');
$supportTeam = $request['type'] === 'system' ? 'Administrator' : 'Clinic';
$formatTime = static fn(string $value): string => (new DateTimeImmutable($value))->setTimezone($timezone)->format('d M Y H:i');

ob_start();
?>
<section class="patient-support-detail" aria-label="Support request information">
    <header class="patient-support-detail__header">
        <div class="patient-support-detail__header-main">
            <p class="patient-support-detail__reference">Reference: <code><?= dashboardEscape($request['reference']) ?></code></p>
        </div>
        <div class="patient-support-detail__header-actions">
            <a href="/patient/my-support-requests.php" class="ui-btn ui-btn--outline ui-btn--medium ui-btn--rounded-md">
                <i data-lucide="arrow-left" aria-hidden="true"></i>
                <span>Back to My Requests</span>
            </a>
        </div>
    </header>

    <div class="patient-support-detail__grid">
        <div class="patient-support-detail__main">
            <section class="patient-support-detail__section" aria-labelledby="details-heading">
                <h2 id="details-heading">Request Details</h2>
                <dl class="patient-support-detail__dl">
                    <div class="detail-row">
                        <dt>Request Type</dt>
                        <dd>
                            <span class="support-type support-type--<?= dashboardEscape($request['request_type']) ?>">
                                <?= dashboardEscape($typeLabels[$request['request_type']] ?? $request['request_type']) ?>
                            </span>
                        </dd>
                    </div>
                    <div class="detail-row">
                        <dt>Subject</dt>
                        <dd><?= dashboardEscape($request['subject']) ?></dd>
                    </div>
                    <div class="detail-row">
                        <dt>Description</dt>
                        <dd class="support-description"><?= nl2br(dashboardEscape($request['description'])) ?></dd>
                    </div>
                    <?php if ($request['clinic_id'] !== null): ?>
                        <div class="detail-row">
                            <dt>Related Clinic</dt>
                            <dd><?= dashboardEscape($request['clinic_name'] ?? 'Clinic information unavailable') ?></dd>
                        </div>
                    <?php endif; ?>
                    <?php if ($request['appointment_id'] !== null): ?>
                        <div class="detail-row">
                            <dt>Related Appointment</dt>
                            <dd>
                                <?php if (PatientService::isAppointmentReference($request['appointment_reference'] ?? '')): ?>
                                    <a href="/patient/appointment-details.php?reference=<?= dashboardEscape(rawurlencode($request['appointment_reference'])) ?>"><code><?= dashboardEscape($request['appointment_reference']) ?></code></a>
                                <?php else: ?>
                                    Appointment information unavailable
                                <?php endif; ?>
                            </dd>
                        </div>
                    <?php endif; ?>
                    <div class="detail-row">
                        <dt>Status</dt>
                        <dd>
                            <span class="support-status support-status--<?= dashboardEscape($request['status']) ?>">
                                <?= dashboardEscape($statusLabels[$request['status']] ?? $request['status']) ?>
                            </span>
                        </dd>
                    </div>
                    <div class="detail-row">
                        <dt>Submitted</dt>
                        <dd>
                            <time datetime="<?= dashboardEscape($request['created_at']) ?>">
                                <?= dashboardEscape($formatTime($request['created_at'])) ?>
                            </time>
                        </dd>
                    </div>
                    <div class="detail-row">
                        <dt>Last Updated</dt>
                        <dd>
                            <time datetime="<?= dashboardEscape($request['updated_at']) ?>">
                                <?= dashboardEscape($formatTime($request['updated_at'])) ?>
                            </time>
                        </dd>
                    </div>
                </dl>
            </section>

            <?php if ($request['messages'] !== []): ?>
                <section class="patient-support-detail__section patient-support-detail__section--response" aria-labelledby="response-heading">
                    <h2 id="response-heading">Support Responses</h2>
                    <?php foreach ($request['messages'] as $message): ?>
                    <div class="patient-support-detail__response">
                        <div class="response-meta">
                            <span class="response-label"><?= dashboardEscape($supportTeam) ?> response</span>
                            <time datetime="<?= dashboardEscape($message['created_at']) ?>">
                                <?= dashboardEscape($formatTime($message['created_at'])) ?>
                            </time>
                        </div>
                        <div class="response-content">
                            <?= nl2br(dashboardEscape($message['body'])) ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </section>
            <?php else: ?>
                <section class="patient-support-detail__section patient-support-detail__section--pending" aria-labelledby="pending-heading">
                    <h2 id="pending-heading">Awaiting Response</h2>
                    <p class="patient-support-detail__pending">Your request is currently <strong><?= dashboardEscape($statusLabels[$request['status']] ?? $request['status']) ?></strong>. Any published responses will appear here.</p>
                </section>
            <?php endif; ?>
        </div>

        <aside class="patient-support-detail__sidebar" aria-label="Request summary">
            <div class="patient-support-detail__card">
                <h3>Status History</h3>
                <?php if ($request['status_history'] === null): ?>
                    <p>Status history is unavailable.</p>
                <?php elseif ($request['status_history'] === []): ?>
                    <p>No status changes have been recorded.</p>
                <?php else: ?>
                    <ul class="support-next-steps">
                        <?php foreach ($request['status_history'] as $event): ?>
                            <li>
                                <?= dashboardEscape($statusLabels[$event['from_status']] ?? $event['from_status']) ?>
                                &rarr; <?= dashboardEscape($statusLabels[$event['to_status']] ?? $event['to_status']) ?>
                                <time datetime="<?= dashboardEscape($event['created_at']) ?>"><?= dashboardEscape($formatTime($event['created_at'])) ?></time>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
            <div class="patient-support-detail__card">
                <h3>Quick Summary</h3>
                <dl class="summary-dl">
                    <div class="summary-row">
                        <dt>Reference</dt>
                        <dd><code><?= dashboardEscape($request['reference']) ?></code></dd>
                    </div>
                    <div class="summary-row">
                        <dt>Type</dt>
                        <dd><?= dashboardEscape($typeLabels[$request['request_type']] ?? $request['request_type']) ?></dd>
                    </div>
                    <div class="summary-row">
                        <dt>Status</dt>
                        <dd><span class="support-status support-status--<?= dashboardEscape($request['status']) ?>"><?= dashboardEscape($statusLabels[$request['status']] ?? $request['status']) ?></span></dd>
                    </div>
                    <div class="summary-row">
                        <dt>Submitted</dt>
                        <dd><?= dashboardEscape($formatTime($request['created_at'])) ?></dd>
                    </div>
                </dl>
            </div>

            <div class="patient-support-detail__card">
                <h3>What happens next?</h3>
                <ul class="support-next-steps">
                    <li>Request destination: <?= dashboardEscape($supportTeam) ?> support</li>
                    <li>You will receive a notification when there's a response</li>
                    <li>Check <a href="/patient/notifications.php">Notifications</a> for updates</li>
                    <li>You can view all requests at <a href="/patient/my-support-requests.php">My Support Requests</a></li>
                </ul>
            </div>
        </aside>
    </div>
</section>
<?php $content = ob_get_clean(); ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= dashboardEscape($request['reference']) ?> | Healthcare Clinic</title>
    <link rel="stylesheet" href="/assets/css/theme.css">
    <link rel="stylesheet" href="/assets/css/components.css">
    <link rel="stylesheet" href="/assets/css/layout.css">
    <link rel="stylesheet" href="/assets/css/patient.css">
    <script defer src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js"></script>
    <script defer src="/assets/js/layout.js"></script>
</head>
<body>
<?= renderPatientLayout($account, [
    'activePage' => 'my-support-requests',
    'pageTitle' => 'Support Request Details',
    'pageDescription' => 'View details of your support request.',
    'breadcrumbs' => [
        ['label' => 'Patient Portal', 'url' => '/patient/index.php'],
        ['label' => 'Support Centre', 'url' => '/patient/support.php'],
        ['label' => 'My Requests', 'url' => '/patient/my-support-requests.php'],
        ['label' => $request['reference']],
    ],
    'content' => $content,
]) ?>
<script>
document.addEventListener('DOMContentLoaded', () => window.lucide?.createIcons());
</script>
</body>
</html>
