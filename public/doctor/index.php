<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth-guard.php';
$account = requireAccount('doctor');
header('Cache-Control: private, no-store');
header('Referrer-Policy: no-referrer');

require_once __DIR__ . '/../../app/views/availability-shared.php';
require_once __DIR__ . '/../../app/views/doctor/shell.php';
require_once __DIR__ . '/../../app/services/doctor-dashboard-service.php';
require_once __DIR__ . '/../../app/components/ui/bar-chart.php';
require_once __DIR__ . '/../../app/components/ui/pie-chart.php';
require_once __DIR__ . '/../../app/views/doctor/appointments.php';

$now = availabilityLocal('now');
$today = $now->format('Y-m-d');
$periods = ['week' => 'This week', 'month' => 'This month', 'custom' => 'Custom date range'];
$period = availabilityQuery('period', 'week');
$period = isset($periods[$period]) ? $period : 'week';
$customStart = calendarDate(availabilityQuery('start'), true) ?? '';
$customEnd = calendarDate(availabilityQuery('end'), true) ?? '';
[$start, $end] = match ($period) {
    'month' => [$now->modify('first day of this month')->format('Y-m-d'), $now->modify('last day of this month')->format('Y-m-d')],
    'custom' => [$customStart, $customEnd],
    default => [$now->modify('monday this week')->format('Y-m-d'), $now->modify('sunday this week')->format('Y-m-d')],
};
$rangeError = $start === '' || $end === '' || $end < $start || availabilityDate($start)->diff(availabilityDate($end))->days > 365;
$dashboardUrl = '/doctor/index.php?' . http_build_query(['period' => $period, 'start' => $customStart, 'end' => $customEnd]);
$notificationError = null;
$notificationQuery = ['recipient_id' => 'eq.' . $account['id'], 'reference_type' => 'eq.appointment'];

$method = $_SERVER['REQUEST_METHOD'];
if (!in_array($method, ['GET', 'HEAD', 'POST'], true)) {
    header('Allow: GET, HEAD, POST', true, 405);
    exit;
}

if ($method === 'POST') {
    AuthService::verifyCsrf();
    try {
        $notification = availabilityUuid(availabilityField('notification'));
        if ($notification === null || !availabilityRequest('GET', 'notifications?' . http_build_query(
            $notificationQuery + ['select' => 'id', 'id' => 'eq.' . $notification, 'limit' => 1]
        ))) {
            throw new SupabaseException('Notification unavailable');
        }
        availabilityRpc('mark_doctor_module_notification_read', ['notification' => $notification]);
        authRedirect($dashboardUrl . '#notifications');
    } catch (SupabaseException $failure) {
        if ($failure->getCode() === 401) {
            AuthService::clear();
            authRedirect(AuthService::LOGIN);
        }
        $notificationError = 'The notification could not be marked as read. Please try again.';
    }
}

$errors = [];
$load = static function (string $section, callable $read) use (&$errors): mixed {
    try {
        return $read();
    } catch (SupabaseException $failure) {
        if ($failure->getCode() === 401) {
            AuthService::clear();
            authRedirect(AuthService::LOGIN);
        }
        $errors[$section] = true;
        return null;
    }
};

$profile = $load('profile', static fn() => availabilityRows('doctor_profiles', [
    'select' => 'id,full_name,specialisations,profile_picture_path', 'account_id' => 'eq.' . $account['id'],
])[0] ?? null);
$appointments = $load('today', static fn() => doctorDashboardToday($now));
$upcoming = $profile === null ? null : $load('upcoming', static fn() => doctorDashboardUpcoming($profile['id'], $now));
$schedules = $profile === null ? null : $load('availability', static fn() => doctorDashboardAvailability($profile['id'], $now));
$analytics = $rangeError ? null : $load('analytics', static fn() => doctorDashboardAnalytics($start, $end));
$notifications = $load('notifications', static fn() => availabilityRequest('GET', 'notifications?' . http_build_query(
    $notificationQuery + ['select' => 'id,title,message,created_at,is_read,reference_id',
        'order' => 'created_at.desc,id.desc', 'limit' => 5]
)));
$unread = $notifications === null ? null : $load('unread', static fn() => doctorDashboardUnread($notificationQuery));

$name = $profile['full_name'] ?? '';
$specialisations = implode(', ', $profile['specialisations'] ?? []);
ob_start();
require __DIR__ . '/../../app/views/doctor/dashboard-content.php';
renderDoctorPage('dashboard', 'Dashboard', '', '', ob_get_clean(), [
    'name' => $name,
    'roleLabel' => $specialisations ?: 'Doctor',
    'initials' => '',
    'avatarUrl' => empty($profile['profile_picture_path']) ? '' : '/doctor/profile-media.php?kind=picture',
], [
    'profileUrl' => '/doctor/profile.php',
    'notificationUrl' => '#notifications',
    'unreadNotifications' => $unread,
]);
