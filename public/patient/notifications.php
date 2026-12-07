<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth-guard.php';
require_once __DIR__ . '/../../app/services/patient-service.php';
require_once __DIR__ . '/../../app/views/patient/shell.php';
require_once __DIR__ . '/../../app/services/patient-flash.php';
require_once __DIR__ . '/../../app/components/ui/stat-card.php';
require_once __DIR__ . '/../../app/components/ui/button.php';

$account = requireAccount('patient');
$notificationsUrl = '/patient/notifications.php';
$patientName = 'Patient';
$loadError = false;
$notifications = [];
$timezone = new DateTimeZone('Asia/Colombo');
$notificationLimit = 50;
$bulkSetting = getenv('CLINIC_PATIENT_BULK_NOTIFICATION_READ_ENABLED');
$bulkEnabled = $bulkSetting === false || $bulkSetting === '1';
$globalUnread = null;
$bulkToken = null;

$filters = ['all' => 'All', 'unread' => 'Unread', 'read' => 'Read'];
$filterInput = $_GET['filter'] ?? 'all';
$filter = is_string($filterInput) && isset($filters[$filterInput]) ? $filterInput : 'all';
$categoryInput = $_GET['category'] ?? '';
$selectedCategory = is_string($categoryInput) ? $categoryInput : '';
$filterQuery = ['filter' => $filter];
if ($selectedCategory !== '') {
    $filterQuery['category'] = $selectedCategory;
}
$filterUrl = $notificationsUrl . '?' . http_build_query($filterQuery);
$readFeedback = null;

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $action = $_POST['action'] ?? null;
    if (array_key_exists('ui_preview', $_GET) || array_key_exists('ui_preview', $_POST)
        || !in_array($action, ['mark_read', 'mark_all_read'], true)) {
        http_response_code(400);
        exit('Invalid notification action.');
    }

    AuthService::verifyCsrf();
    if ($action === 'mark_all_read') {
        $form = $_SESSION['patient_bulk_notification_form'] ?? null;
        $submittedToken = $_POST['bulk_token'] ?? null;
        $outcome = 'bulk_unavailable';
        if ($bulkEnabled) {
            $outcome = 'bulk_replay';
            if (($form['account'] ?? null) === $account['id'] && is_string($submittedToken)
                && is_string($form['token'] ?? null)
                && hash_equals($form['token'], $submittedToken)) {
                unset($_SESSION['patient_bulk_notification_form']);
                try {
                    $result = (new PatientService($account))->markAllNotificationsAsRead();
                    $outcome = is_int($result) ? $result : 'bulk_' . $result;
                } catch (Exception $error) {
                    error_log('[patient_notifications] Unable to verify bulk notification read status.');
                    $outcome = 'bulk_unconfirmed';
                }
            }
        }
    } else {
        $id = $_POST['notification_id'] ?? null;
        $outcome = 'invalid';
        if (is_string($id) && PatientService::isNotificationId($id)) {
            try {
                $outcome = (new PatientService($account))->markNotificationAsRead($id);
            } catch (Exception $error) {
                error_log('[patient_notifications] Unable to verify notification read status.');
                $outcome = 'unconfirmed';
            }
        }
    }

    $_SESSION['patient_notification_feedback'] = ['account' => $account['id'], 'outcome' => $outcome];
    header('Location: ' . $filterUrl, true, 303);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
    $feedback = $_SESSION['patient_notification_feedback'] ?? null;
    if (($feedback['account'] ?? null) === $account['id']) {
        $readFeedback = $feedback['outcome'];
        unset($_SESSION['patient_notification_feedback']);
        if (is_int($readFeedback)) {
            PatientFlash::push(
                $account['id'],
                $readFeedback > 0 ? 'success' : 'info',
                $readFeedback > 0 ? 'Notifications Updated' : 'All Caught Up',
                $readFeedback > 0
                    ? $readFeedback . ' notification' . ($readFeedback === 1 ? '' : 's') . ' marked as read.'
                    : 'All notifications were already marked as read.'
            );
        } elseif ($readFeedback === 'read') {
            PatientFlash::push($account['id'], 'success', 'Notification Read', 'Notification marked as read.');
        } elseif ($readFeedback === 'already_read') {
            PatientFlash::push($account['id'], 'info', 'Already Read', 'This notification was already marked as read.');
        } elseif (is_string($readFeedback)) {
            PatientFlash::push(
                $account['id'],
                str_contains($readFeedback, 'unconfirmed') || str_contains($readFeedback, 'failed') ? 'warning' : 'error',
                'Notification Update',
                'Could not confirm the notification status update. Refresh and verify before retrying.'
            );
        }
    }
}

$categories = [
    'appointment_reminder' => ['Appointment reminder', 'calendar-clock', true],
    'appointment_confirmed' => ['Appointment confirmed', 'calendar-check', true],
    'appointment_cancelled' => ['Appointment cancelled', 'calendar-x', true],
    'appointment_created' => ['Appointment created', 'calendar-plus', true],
    'appointment_rescheduled' => ['Appointment rescheduled', 'calendar-clock', true],
    'reschedule_requested' => ['Reschedule proposed', 'calendar-clock', true],
    'consultation_published' => ['Consultation summary available', 'clipboard-list', false],
    'consultation_amended' => ['Consultation update', 'clipboard-list', false],
    'support_reply' => ['Support reply', 'message-square', false],
    'support_status' => ['Support status update', 'message-square', false],
];

$notificationsBundle = null;

try {
    $patientService = new PatientService($account);
    $notificationsBundle = $patientService->loadNotificationsBundle($notificationLimit);
    $notifications = $notificationsBundle['notifications'];

    foreach ($notifications as &$notification) {
        $notification['local_time'] = (new DateTimeImmutable($notification['created_at']))->setTimezone($timezone);
    }
    unset($notification);
} catch (Exception $error) {
    error_log('[patient_notifications] Unable to load notifications.');
    http_response_code(503);
    $notifications = [];
    $loadError = true;
}

if (isset($patientService)) {
    try {
        $profile = $patientService->getProfile();
        $patientName = trim($profile['full_name'] ?? '') ?: $patientName;
    } catch (Exception $error) {
        error_log('[patient_notifications] Unable to load patient profile.');
    }
}

if ($notificationsBundle !== null) {
    $globalUnread = $notificationsBundle['unread_count'];
} else {
    try {
        $patientService ??= new PatientService($account);
        $globalUnread = $patientService->getUnreadNotificationCount();
    } catch (Exception $error) {
        error_log('[patient_notifications] Unable to load global unread count.');
    }
}

if ($bulkEnabled && !$loadError && $globalUnread > 0 && ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
    $form = $_SESSION['patient_bulk_notification_form'] ?? null;
    if (($form['account'] ?? null) !== $account['id']) {
        $form = ['account' => $account['id'], 'token' => bin2hex(random_bytes(32))];
        $_SESSION['patient_bulk_notification_form'] = $form;
    }
    $bulkToken = $form['token'];
}

$appointmentReferences = [];
$recordLinks = [];
$recordDestinations = [
    'consultation' => ['/patient/consultation-details.php?id=', 'View Consultation Details'],
    'support_submission' => ['/patient/support-request-details.php?id=', 'View Support Request'],
];
if (!$loadError && isset($patientService) && $notifications !== []) {
    foreach ($recordDestinations as $type => $destination) {
        $ids = [];
        foreach ($notifications as $notification) {
            if (($notification['reference_type'] ?? null) === $type && is_string($notification['reference_id'] ?? null)) {
                $ids[] = $notification['reference_id'];
            }
        }
        try {
            foreach ($patientService->resolveNotificationRecordReferences($type, $ids) as $id => $reference) {
                $recordLinks[$type][$id] = [$destination[0] . rawurlencode($id), $destination[1], $reference];
            }
        } catch (RuntimeException) {
            error_log('[patient_notifications] Related record links unavailable.');
        }
    }
    if (is_array($notificationsBundle['appointment_references'] ?? null)) {
        $appointmentReferences = $notificationsBundle['appointment_references'];
    } else {
        $appointmentIds = [];
        foreach ($notifications as $notification) {
            if (($notification['reference_type'] ?? null) === 'appointment' && is_string($notification['reference_id'] ?? null)) {
                $appointmentIds[] = $notification['reference_id'];
            }
        }
        if ($appointmentIds !== []) {
            try {
                $appointmentReferences = $patientService->resolveAppointmentReferencesByIds($appointmentIds);
            } catch (Exception $error) {
                error_log('[patient_notifications] Unable to resolve appointment references.');
                $appointmentReferences = [];
            }
        }
    }
}

$totalCount = count($notifications);
$unreadCount = count(array_filter($notifications, static fn(array $notification): bool => !$notification['is_read']));
$availableCategories = [];
foreach ($notifications as $notification) {
    $type = $notification['type'];
    $availableCategories[$type] = $categories[$type][0] ?? $type;
}
asort($availableCategories, SORT_NATURAL | SORT_FLAG_CASE);
if (!isset($availableCategories[$selectedCategory])) {
    $selectedCategory = '';
    unset($filterQuery['category']);
    $filterUrl = $notificationsUrl . '?' . http_build_query($filterQuery);
}
$visibleNotifications = array_filter($notifications, static fn(array $notification): bool =>
    ($filter === 'all' || $notification['is_read'] === ($filter === 'read'))
    && ($selectedCategory === '' || $notification['type'] === $selectedCategory)
);
$visibleCount = count($visibleNotifications);


ob_start();
?>

<div class="patient-dashboard">

    <?php if ($readFeedback !== null): ?>
        <?php
        $confirmed = is_int($readFeedback) || in_array($readFeedback, ['read', 'already_read'], true);
        $feedbackMessage = match ($readFeedback) {
            0 => 'No unread notifications were found.',
            1 => '1 notification marked as read successfully.',
            'read' => 'Notification marked as read.',
            'already_read' => 'This notification is already marked as read.',
            'invalid' => 'Invalid notification. Select a notification from your inbox.',
            'unavailable' => 'This notification is unavailable.',
            'bulk_unavailable' => 'Unable to mark notifications as read. Please try again later.',
            'bulk_unconfirmed' => $loadError
                ? 'The result could not be confirmed. Reload the inbox before trying again.'
                : 'The result could not be confirmed. Your inbox has been refreshed.',
            'bulk_replay' => 'This form was already submitted or has expired. Review your inbox before trying again.',
            default => is_int($readFeedback)
                ? $readFeedback . ' notifications marked as read successfully.'
                : 'We could not confirm the change. Check the notification’s current status.',
        };
        ?>
        <div class="reschedule-feedback <?= $confirmed ? 'reschedule-feedback--success' : 'reschedule-feedback--error' ?>"
             role="<?= $confirmed ? 'status' : 'alert' ?>">
            <p><?= dashboardEscape($feedbackMessage) ?></p>
        </div>
    <?php endif; ?>

    <?php if (!$loadError): ?>
        <div class="patient-notification-summary">
            <?= renderStatCard(['label' => 'Recent notifications loaded', 'value' => $totalCount, 'icon' => 'clipboard-list']) ?>
            <?= renderStatCard(['label' => 'Unread among recent notifications', 'value' => $unreadCount, 'icon' => 'bell']) ?>
            <?= renderStatCard(['label' => 'Unread in entire inbox', 'value' => $globalUnread ?? 'Unavailable', 'icon' => 'inbox']) ?>
        </div>
    <?php endif; ?>

    <section class="appointment-panel" aria-labelledby="notification-inbox-title">
        <div class="appointment-panel-header">
            <h2 id="notification-inbox-title">Notification Inbox</h2>
            <p>Filters apply to the recent notifications loaded below, up to <?= $notificationLimit ?>.</p>
        </div>

        <?php if ($loadError): ?>
            <div class="appointment-empty" role="alert">
                <i data-lucide="alert-circle" aria-hidden="true"></i>
                <h3>Notifications unavailable</h3>
                <p>Unable to load notifications. Please try again later.</p>
                <a href="<?= dashboardEscape($notificationsUrl . '?' . http_build_query(['filter' => $filter])) ?>"
                   class="ui-btn ui-btn--outline ui-btn--medium ui-btn--rounded-md">
                    Try Again
                </a>
            </div>
        <?php else: ?>
            <div class="patient-notification-toolbar">
                <nav class="patient-action-buttons" aria-label="Filter notifications">
                    <?php foreach ($filters as $filterValue => $filterLabel): ?>
                        <a href="<?= dashboardEscape($notificationsUrl . '?' . http_build_query(['filter' => $filterValue] + $filterQuery)) ?>"
                           class="ui-btn ui-btn--<?= $filterValue === $filter ? 'primary' : 'outline' ?> ui-btn--medium ui-btn--rounded-md"
                           <?= $filterValue === $filter ? 'aria-current="page"' : '' ?>>
                            <?= dashboardEscape($filterLabel) ?>
                        </a>
                    <?php endforeach; ?>
                </nav>
                <?php if ($availableCategories !== []): ?>
                    <form method="get" action="<?= dashboardEscape($notificationsUrl) ?>" class="patient-action-buttons">
                        <input type="hidden" name="filter" value="<?= dashboardEscape($filter) ?>">
                        <label for="notification-category">Category</label>
                        <select id="notification-category" name="category" class="patient-form-select">
                            <option value="">All categories</option>
                            <?php foreach ($availableCategories as $type => $label): ?>
                                <option value="<?= dashboardEscape((string) $type) ?>"<?= (string) $type === $selectedCategory ? ' selected' : '' ?>>
                                    <?= dashboardEscape($label) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?= renderButton(['text' => 'Apply', 'variant' => 'outline', 'type' => 'submit']) ?>
                    </form>
                <?php endif; ?>
                <?php if ($bulkToken !== null): ?>
                    <form method="post" action="<?= dashboardEscape($filterUrl) ?>"
                          data-patient-confirm="Mark all unread notifications as read?"
                          data-patient-confirm-title="Mark All Notifications as Read"
                          data-patient-confirm-type="info"
                          data-patient-confirm-button="Mark All as Read"
                          data-patient-loading="Updating...">
                        <input type="hidden" name="action" value="mark_all_read">
                        <input type="hidden" name="csrf" value="<?= dashboardEscape(AuthService::csrf()) ?>">
                        <input type="hidden" name="bulk_token" value="<?= dashboardEscape($bulkToken) ?>">
                        <?= renderButton(['text' => 'Mark All as Read', 'variant' => 'outline', 'type' => 'submit']) ?>
                    </form>
                <?php else: ?>
                    <?= renderButton(['text' => 'Mark All as Read', 'variant' => 'outline', 'disabled' => true]) ?>
                <?php endif; ?>
            </div>

            <p class="type-support patient-notification-note">
                Showing <?= $visibleCount ?> of <?= $totalCount ?> loaded <?= $totalCount === 1 ? 'notification' : 'notifications' ?>.
            </p>

            <p class="type-support patient-notification-note"><?= $bulkEnabled && $globalUnread !== null
                    ? 'Mark All as Read includes older unread notifications outside this list.'
                    : 'Mark All as Read is unavailable. You can mark unread notifications individually.' ?></p>

            <?php if ($totalCount === 0): ?>
                <div class="appointment-empty">
                    <i data-lucide="bell" aria-hidden="true"></i>
                    <h3>No notifications yet</h3>
                    <p>Notifications from the clinic will appear here.</p>
                </div>
            <?php elseif ($visibleNotifications === []): ?>
                <div class="appointment-empty">
                    <i data-lucide="filter" aria-hidden="true"></i>
                    <h3>No matching notifications</h3>
                    <p><a href="<?= dashboardEscape($notificationsUrl) ?>">Clear filters</a> to see recent notifications.</p>
                </div>
            <?php else: ?>
                <div class="appointment-list">
                    <?php foreach ($visibleNotifications as $notification): ?>
                        <?php
                        [$category, $icon, $appointmentRelated] = $categories[$notification['type']] ?? [$notification['type'], 'bell', false];
                        $appointmentRelated = $appointmentRelated || ($notification['reference_type'] ?? null) === 'appointment';
                        $isRead = $notification['is_read'];
                        $localTime = $notification['local_time'];
                        $recordType = $notification['reference_type'] ?? '';
                        $recordId = is_string($notification['reference_id'] ?? null)
                            ? strtolower($notification['reference_id']) : '';
                        $recordLink = $recordLinks[$recordType][$recordId] ?? null;
                        $appointmentRef = $recordType === 'appointment' ? ($appointmentReferences[$recordId] ?? null) : null;
                        $recordReference = $appointmentRef ?? $recordLink[2] ?? null;
                        ?>
                        <article class="appointment-card patient-notification<?= $isRead ? '' : ' patient-notification--unread' ?>">
                            <div class="patient-list-icon"><i data-lucide="<?= dashboardEscape($icon) ?>" aria-hidden="true"></i></div>
                            <div class="patient-notification-content">
                                <div class="patient-notification-heading">
                                    <span class="type-caption"><?= dashboardEscape($category) ?></span>
                                    <span class="appointment-status <?= $isRead ? 'patient-notification-read' : 'appointment-status--completed' ?>">
                                        <?= $isRead ? 'Read' : 'Unread' ?>
                                    </span>
                                </div>
                                <h3><?= dashboardEscape($notification['title']) ?></h3>
                                <p><?= dashboardEscape($notification['message']) ?></p>
                                <time datetime="<?= dashboardEscape($localTime->format(DATE_ATOM)) ?>">
                                    <?= dashboardEscape($localTime->format('d M Y, g:i A')) ?> (Asia/Colombo)
                                </time>
                                <?php if ($recordReference !== null): ?>
                                    <p class="type-support">Reference <?= dashboardEscape($recordReference) ?></p>
                                <?php endif; ?>
                                <?php if ($appointmentRelated || $recordLink !== null || !$isRead): ?>
                                    <div class="patient-action-buttons patient-notification-actions">
                                        <?php if ($appointmentRef !== null): ?>
                                            <a href="/patient/appointment-details.php?ref=<?= dashboardEscape(rawurlencode($appointmentRef)) ?>"
                                               class="ui-btn ui-btn--outline ui-btn--small ui-btn--rounded-md">
                                                View Appointment Details
                                            </a>
                                        <?php elseif ($appointmentRelated): ?>
                                            <a href="/patient/appointments.php" class="ui-btn ui-btn--outline ui-btn--small ui-btn--rounded-md">
                                                My Appointments
                                            </a>
                                        <?php elseif ($recordLink !== null): ?>
                                            <a href="<?= dashboardEscape($recordLink[0]) ?>"
                                               class="ui-btn ui-btn--outline ui-btn--small ui-btn--rounded-md"><?= dashboardEscape($recordLink[1]) ?></a>
                                        <?php endif; ?>
                                        <?php if (!$isRead
                                            && is_string($notification['id'] ?? null)
                                            && PatientService::isNotificationId($notification['id'])): ?>
                                            <form method="post" action="<?= dashboardEscape($filterUrl) ?>" data-patient-loading="Updating...">
                                                <input type="hidden" name="action" value="mark_read">
                                                <input type="hidden" name="csrf" value="<?= dashboardEscape(AuthService::csrf()) ?>">
                                                <input type="hidden" name="notification_id" value="<?= dashboardEscape($notification['id']) ?>">
                                                <?= renderButton(['text' => 'Mark as Read', 'variant' => 'outline', 'size' => 'small', 'type' => 'submit']) ?>
                                            </form>
                                        <?php elseif (!$isRead): ?>
                                            <?= renderButton(['text' => 'Mark as Read', 'variant' => 'outline', 'size' => 'small', 'disabled' => true]) ?>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </section>
</div>

<?php $content = ob_get_clean(); ?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Notifications | Healthcare Clinic</title>
    <link rel="stylesheet" href="/assets/css/theme.css">
    <link rel="stylesheet" href="/assets/css/components.css">
    <link rel="stylesheet" href="/assets/css/layout.css">
    <link rel="stylesheet" href="/assets/css/patient.css">
    <script defer src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js"></script>
    <script defer src="/assets/js/layout.js"></script>
</head>
<body>
<?= renderPatientLayout($account, [
    'activePage' => 'notifications',
    'pageTitle' => 'Notifications',
    'pageDescription' => 'Review appointment and clinic updates.',
    'breadcrumbs' => [
        ['label' => 'Patient Portal', 'url' => '/patient/index.php'],
        ['label' => 'Notifications'],
    ],
    'content' => $content,
    'unreadNotifications' => $globalUnread,
],
    isset($patientService) ? $patientName : null, $patientService ?? null) ?>
<script>
document.addEventListener('DOMContentLoaded', () => window.lucide?.createIcons());
</script>
</body>
</html>
