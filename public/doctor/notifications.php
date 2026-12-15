<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth-guard.php';
$account = requireAccount('doctor');
header('Referrer-Policy: no-referrer');

require_once __DIR__ . '/../../app/views/doctor/shell.php';
require_once __DIR__ . '/../../app/services/doctor-notification-service.php';

$method = $_SERVER['REQUEST_METHOD'];
if (!in_array($method, ['GET', 'HEAD', 'POST'], true)) {
    header('Allow: GET, HEAD, POST', true, 405);
    exit;
}

$filters = ['all' => 'All', 'unread' => 'Unread', 'read' => 'Read',
    'appointments' => 'Appointments', 'reminders' => 'Reminders', 'system' => 'System'];
$filter = availabilityQuery('filter');
$filter = isset($filters[$filter]) ? $filter : 'all';
$page = max(1, min(intdiv(2147483647, DoctorNotificationService::PAGE_SIZE), (int) availabilityQuery('page', '1')));
$url = static fn(string $filterValue, int $pageNumber = 1): string =>
    '/doctor/notifications.php?' . http_build_query(['filter' => $filterValue, 'page' => $pageNumber]);
$service = new DoctorNotificationService($account['id']);
$feedbackKey = 'doctor_notifications_feedback';

if ($method === 'POST') {
    AuthService::verifyCsrf();
    $action = availabilityField('action');
    $id = availabilityUuid(availabilityField('notification'));
    if ($action !== 'read_all' && ($action !== 'read' || $id === null)) {
        http_response_code(400);
        exit('Invalid notification action.');
    }
    try {
        if ($action === 'read_all') {
            $service->markAllRead();
        } else {
            $service->markRead($id);
        }
        $_SESSION[$feedbackKey] = ['account' => $account['id'], 'success' => true,
            'message' => $action === 'read_all' ? 'Notifications marked as read.' : 'Notification marked as read.'];
    } catch (SupabaseException $failure) {
        if ($failure->getCode() === 401) {
            AuthService::clear();
            authRedirect(AuthService::LOGIN);
        }
        $_SESSION[$feedbackKey] = ['account' => $account['id'], 'success' => false,
            'message' => 'The update could not be confirmed. Check the inbox before trying again.'];
    }
    authRedirect($url($filter, $action === 'read_all' ? 1 : $page));
}

$counts = null;
$notifications = [];
$codes = [];
$loadError = false;
$hasNextPage = false;
try {
    $counts = $service->counts();
    $notifications = $service->list($filter, $page);
    if ($notifications === [] && $page > 1) {
        authRedirect($url($filter));
    }
    $hasNextPage = count($notifications) > DoctorNotificationService::PAGE_SIZE;
    $notifications = array_slice($notifications, 0, DoctorNotificationService::PAGE_SIZE);
} catch (SupabaseException $failure) {
    if ($failure->getCode() === 401) {
        AuthService::clear();
        authRedirect(AuthService::LOGIN);
    }
    http_response_code(503);
    $loadError = true;
}

try {
    $codes = $service->appointmentCodes($notifications, $account['id']);
} catch (SupabaseException) {
    // The inbox remains usable when appointment references cannot be resolved.
}

$feedback = $_SESSION[$feedbackKey] ?? null;
if ($method === 'GET') {
    unset($_SESSION[$feedbackKey]);
}
$feedback = ($feedback['account'] ?? null) === $account['id'] ? $feedback : null;
$csrf = dashboardEscape(AuthService::csrf());
$actionUrl = dashboardEscape($url($filter, $page));

ob_start();
require __DIR__ . '/../../app/views/doctor/notifications.php';
$content = ob_get_clean();
renderDoctorPage('notifications', 'Notifications', 'Stay updated with your appointments and clinic activities.', '', $content,
    dashboardOptions: ['unreadNotifications' => $counts['unread'] ?? null, 'pageActions' => $pageActions]);
