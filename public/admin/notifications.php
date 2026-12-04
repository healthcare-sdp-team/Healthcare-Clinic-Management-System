<?php

declare(strict_types=1);

// Administrator Notifications: same page structure, components and behaviour as public/patient/notifications.php.
require_once __DIR__ . '/../../app/middleware/auth-guard.php';
require_once __DIR__ . '/../../app/services/admin-notification-service.php';
require_once __DIR__ . '/../../app/views/admin/shell.php';
require_once __DIR__ . '/../../app/services/patient-flash.php';
require_once __DIR__ . '/../../app/components/ui/stat-card.php';
require_once __DIR__ . '/../../app/components/ui/button.php';

$account = requireAccount('admin');
header('Cache-Control: private, no-store');
$notificationsUrl = '/admin/notifications.php';
$adminName = null;
$loadError = false;
$notifications = [];
$timezone = new DateTimeZone('Asia/Colombo');
$notificationLimit = 50;
$bulkEnabled = getenv('CLINIC_ADMIN_BULK_NOTIFICATION_READ_ENABLED') !== '0';
$globalUnread = null;
$bulkToken = null;

$filters = ['all' => 'All', 'unread' => 'Unread', 'read' => 'Read'];
$filterInput = $_GET['filter'] ?? 'all';
$filter = is_string($filterInput) && isset($filters[$filterInput]) ? $filterInput : 'all';
$filterUrl = $notificationsUrl . '?' . http_build_query(['filter' => $filter]);
$readFeedback = null;

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $action = $_POST['action'] ?? null;
    if (!in_array($action, ['mark_read', 'mark_all_read'], true)) {
        http_response_code(400);
        exit('Invalid notification action.');
    }
    AuthService::verifyCsrf();
    if ($action === 'mark_all_read') {
        $form = $_SESSION['admin_bulk_notification_form'] ?? null;
        $submittedToken = $_POST['bulk_token'] ?? null;
        $outcome = 'bulk_unavailable';
        if ($bulkEnabled) {
            $outcome = 'bulk_replay';
            if (($form['account'] ?? null) === $account['id'] && is_string($submittedToken) && hash_equals($form['token'], $submittedToken)) {
                unset($_SESSION['admin_bulk_notification_form']);
                try {
                    $result = (new AdminNotificationService($account))->markAllNotificationsAsRead();
                    $outcome = is_int($result) ? $result : 'bulk_' . $result;
                } catch (Exception $error) {
                    error_log('[admin_notifications] Unable to verify bulk notification read status.');
                    $outcome = 'bulk_unconfirmed';
                }
            }
        }
    } else {
        $id = $_POST['notification_id'] ?? null;
        $outcome = 'invalid';
        if (is_string($id) && AdminNotificationService::isNotificationId($id)) {
            try {
                $outcome = (new AdminNotificationService($account))->markNotificationAsRead($id);
            } catch (Exception $error) {
                error_log('[admin_notifications] Unable to verify notification read status.');
                $outcome = 'unconfirmed';
            }
        }
    }
    $_SESSION['admin_notification_feedback'] = ['account' => $account['id'], 'outcome' => $outcome];
    header('Location: ' . $filterUrl, true, 303);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
    $feedback = $_SESSION['admin_notification_feedback'] ?? null;
    if (($feedback['account'] ?? null) === $account['id']) {
        $readFeedback = $feedback['outcome'];
        unset($_SESSION['admin_notification_feedback']);
        if (is_int($readFeedback)) {
            PatientFlash::push($account['id'], $readFeedback > 0 ? 'success' : 'info', $readFeedback > 0 ? 'Notifications Updated' : 'All Caught Up',
                $readFeedback > 0 ? $readFeedback . ' notification' . ($readFeedback === 1 ? '' : 's') . ' marked as read.' : 'All notifications were already marked as read.');
        } elseif ($readFeedback === 'read') {
            PatientFlash::push($account['id'], 'success', 'Notification Read', 'Notification marked as read.');
        } elseif ($readFeedback === 'already_read') {
            PatientFlash::push($account['id'], 'info', 'Already Read', 'This notification was already marked as read.');
        } elseif (is_string($readFeedback)) {
            PatientFlash::push($account['id'], str_contains($readFeedback, 'unconfirmed') || str_contains($readFeedback, 'failed') ? 'warning' : 'error',
                'Notification Update', 'Could not confirm the notification status update. Refresh and verify before retrying.');
        }
    }
}

// type => [label, icon]
$categories = [
    'support_submission_new' => ['New support submission', 'inbox'],
    'support_reply' => ['Support reply', 'message-square'],
    'support_status' => ['Support update', 'refresh-cw'],
    'account_welcome' => ['Welcome', 'user-round'],
];

/** Internal, application-relative destinations only; access is checked again on the destination page. */
$destination = static function (array $notification): ?array {
    $reference = $notification['reference_id'] ?? null;
    return match ($notification['reference_type'] ?? null) {
        'support_submission' => is_string($reference) && AdminNotificationService::isNotificationId($reference)
            ? ['Open Submission', '/admin/support.php?view=detail&id=' . rawurlencode(strtolower($reference))] : null,
        'profile' => ['View Profile', '/admin/profile.php'],
        default => null,
    };
};

try {
    $adminService = new AdminNotificationService($account);
    $notifications = $adminService->getNotifications($notificationLimit);
    foreach ($notifications as &$notification) {
        $notification['local_time'] = (new DateTimeImmutable($notification['created_at']))->setTimezone($timezone);
    }
    unset($notification);
} catch (Exception $error) {
    error_log('[admin_notifications] Unable to load notifications.');
    http_response_code(503);
    $notifications = [];
    $loadError = true;
}

if (isset($adminService)) {
    try {
        $adminName = $adminService->getIdentity()['name'];
    } catch (Exception $error) {
        error_log('[admin_notifications] Unable to load administrator identity.');
    }
    try {
        $globalUnread = $adminService->getUnreadNotificationCount();
    } catch (Exception $error) {
        error_log('[admin_notifications] Unable to load global unread count.');
    }
    if ($bulkEnabled && !$loadError && $globalUnread > 0 && ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
        $form = $_SESSION['admin_bulk_notification_form'] ?? null;
        if (($form['account'] ?? null) !== $account['id']) {
            $form = ['account' => $account['id'], 'token' => bin2hex(random_bytes(32))];
            $_SESSION['admin_bulk_notification_form'] = $form;
        }
        $bulkToken = $form['token'];
    }
}

$totalCount = count($notifications);
$unreadCount = count(array_filter($notifications, static fn(array $n): bool => !$n['is_read']));
$visibleNotifications = array_filter($notifications, static fn(array $n): bool => $filter === 'all' || $n['is_read'] === ($filter === 'read'));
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
        <div class="reschedule-feedback <?= $confirmed ? 'reschedule-feedback--success' : 'reschedule-feedback--error' ?>" role="<?= $confirmed ? 'status' : 'alert' ?>">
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
                <a href="<?= dashboardEscape($notificationsUrl . '?' . http_build_query(['filter' => $filter])) ?>" class="ui-btn ui-btn--outline ui-btn--medium ui-btn--rounded-md">Try Again</a>
            </div>
        <?php else: ?>
            <div class="patient-notification-toolbar">
                <nav class="patient-action-buttons" aria-label="Filter notifications">
                    <?php foreach ($filters as $filterValue => $filterLabel): ?>
                        <a href="<?= dashboardEscape($notificationsUrl . '?' . http_build_query(['filter' => $filterValue])) ?>"
                           class="ui-btn ui-btn--<?= $filterValue === $filter ? 'primary' : 'outline' ?> ui-btn--medium ui-btn--rounded-md"
                           <?= $filterValue === $filter ? 'aria-current="page"' : '' ?>>
                            <?= dashboardEscape($filterLabel) ?>
                        </a>
                    <?php endforeach; ?>
                </nav>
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
                    <p>Notifications from the system will appear here.</p>
                </div>
            <?php elseif ($visibleNotifications === []): ?>
                <div class="appointment-empty">
                    <i data-lucide="filter" aria-hidden="true"></i>
                    <h3>No matching notifications</h3>
                    <p>Select All to see the recent notifications in this inbox.</p>
                </div>
            <?php else: ?>
                <div class="appointment-list">
                    <?php foreach ($visibleNotifications as $notification): ?>
                        <?php
                        [$category, $icon] = $categories[$notification['type']] ?? ['Notification', 'bell'];
                        $isRead = $notification['is_read'];
                        $localTime = $notification['local_time'];
                        $link = $destination($notification);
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
                                <?php if ($link !== null || !$isRead): ?>
                                    <div class="patient-action-buttons patient-notification-actions">
                                        <?php if ($link !== null): ?>
                                            <a href="<?= dashboardEscape($link[1]) ?>" class="ui-btn ui-btn--outline ui-btn--small ui-btn--rounded-md"><?= dashboardEscape($link[0]) ?></a>
                                        <?php endif; ?>
                                        <?php if (!$isRead && is_string($notification['id'] ?? null) && AdminNotificationService::isNotificationId($notification['id'])): ?>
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
<?= renderAdminPortalLayout($account, [
    'activePage' => 'notifications',
    'pageTitle' => 'Notifications',
    'headingTitle' => 'Notifications',
    'pageDescription' => 'Review support and account updates.',
    'breadcrumbs' => [
        ['label' => 'Admin Portal', 'url' => '/admin/index.php'],
        ['label' => 'Notifications'],
    ],
    'content' => $content,
] + ($globalUnread !== null ? ['unreadNotifications' => $globalUnread] : []),
    $adminName, $adminService ?? null) ?>
<script>
document.addEventListener('DOMContentLoaded', () => window.lucide?.createIcons());
</script>
</body>
</html>
