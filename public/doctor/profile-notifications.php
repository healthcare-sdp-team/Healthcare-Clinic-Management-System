<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth-guard.php';
require_once __DIR__ . '/../../app/services/doctor-profile-service.php';
require_once __DIR__ . '/../../app/views/doctor/shell.php';
require_once __DIR__ . '/../../app/views/doctor/profile.php';
require_once __DIR__ . '/../../app/views/doctor/profile-corrections.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST', true, 405);
    exit;
}
$account = requireAccount('doctor');
$page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100000]]) ?: 1;
$url = '/doctor/profile-notifications.php';
$pageUrl = $url . '?page=' . $page;
$error = '';
$rows = [];
try {
    $service = new DoctorProfileService(SupabaseClient::fromEnvironment(), $_SESSION['auth']['access']);
    if ($method === 'POST') {
        AuthService::verifyCsrf();
        $id = $_POST['notification'] ?? null;
        if (!is_string($id) || !preg_match('/\A[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\z/D', $id)) {
            http_response_code(422);
            $error = 'Select a valid notification.';
        } else {
            $service->markCorrectionNotificationRead($account['id'], $id);
            $_SESSION['doctor_notification_notice'] = 'Notification marked as read.';
            authRedirect($pageUrl);
        }
    }
    $rows = $service->correctionNotifications($account['id'], ($page - 1) * 20);
} catch (SupabaseException $failure) {
    http_response_code($failure->getCode() === 404 ? 404 : 503);
    $error = $failure->getCode() === 404 ? 'Notification unavailable.' : 'Notifications are temporarily unavailable.';
}
$notice = $_SESSION['doctor_notification_notice'] ?? '';
unset($_SESSION['doctor_notification_notice']);
$content = '<div class="doctor-profile"><a href="/doctor/profile.php">Back to My Profile</a>';
if ($error !== '') {
    $content .= '<p role="alert">' . dashboardEscape($error) . '</p>';
}
if ($notice !== '') {
    $content .= '<p role="status">' . dashboardEscape($notice) . '</p>';
}
if ($rows === [] && $error === '') {
    $content .= doctorProfileState('No correction notifications', 'Approved and rejected correction outcomes appear here.');
}
foreach (array_slice($rows, 0, 20) as $row) {
    $action = $row['is_read'] ? '' : '<form method="post" action="' . dashboardEscape($pageUrl) . '">'
        . '<input type="hidden" name="csrf" value="' . dashboardEscape(AuthService::csrf()) . '">'
        . renderButton(['type' => 'submit', 'name' => 'notification', 'value' => $row['id'], 'text' => 'Mark as read', 'variant' => 'outline'])
        . '</form>';
    $content .= doctorProfileCard('<article class="doctor-profile-editor"><h2 class="type-card">'
        . dashboardEscape($row['title']) . '</h2><p>' . dashboardEscape($row['message']) . '</p><p>'
        . renderBadge(['label' => $row['is_read'] ? 'Read' : 'Unread', 'color' => $row['is_read'] ? 'neutral' : 'info'])
        . ' ' . doctorCorrectionDate($row['created_at']) . '</p><a href="/doctor/profile.php?request='
        . rawurlencode($row['reference_id']) . '#correction-detail">View correction request</a>' . $action . '</article>');
}
if ($page > 1 || count($rows) > 20) {
    $content .= '<nav class="doctor-profile-nav" aria-label="Notification pages">'
        . ($page > 1 ? '<a href="' . $url . '?page=' . ($page - 1) . '">Previous</a>' : '')
        . (count($rows) > 20 && $page < 100000 ? '<a href="' . $url . '?page=' . ($page + 1) . '">Next</a>' : '') . '</nav>';
}
renderDoctorPage('profile', 'Correction notifications', 'Review the outcomes of your correction requests.', '', $content . '</div>');
