<?php

require_once __DIR__ . '/../../components/layout/dashboard-layout.php';
require_once __DIR__ . '/../../components/ui/card.php';
require_once __DIR__ . '/../../components/ui/chart-assets.php';
require_once __DIR__ . '/../availability-shared.php';
require_once __DIR__ . '/../../services/doctor-dashboard-service.php';

function renderDoctorPage(
    string $activePage,
    string $title,
    string $description,
    string $placeholder,
    ?string $content = null,
    ?array $profile = null,
    array $dashboardOptions = []
): void {
    $accountId = $_SESSION['auth']['id'];
    if ($profile === null && $activePage !== 'dashboard') {
        try {
            $profile = doctorDashboardProfile($accountId);
        } catch (SupabaseException) {
            // Keep the page usable when header profile data is unavailable.
        }
    }
    if (!array_key_exists('unreadNotifications', $dashboardOptions)) {
        try {
            $dashboardOptions['unreadNotifications'] = doctorDashboardUnread(['recipient_id' => 'eq.' . $accountId]);
        } catch (SupabaseException) {
            // Keep notification navigation available during a count failure.
        }
    }
    $unread = $dashboardOptions['unreadNotifications'] ?? null;
    $navigation = (require __DIR__ . '/../../config/navigation.php')['doctor'];
    $navigation[] = [
        'id' => 'notifications',
        'label' => $unread > 0 ? 'Notifications (' . ($unread > 99 ? '99+' : $unread) . ')' : 'Notifications',
        'url' => '/doctor/notifications.php',
        'icon' => 'bell',
    ];
    $workspacePage = in_array($activePage, ['appointments', 'availability', 'consultations'], true);
    $passwordChanged = $_SESSION['password_change_notice'] ?? false;
    unset($_SESSION['password_change_notice']);
    $notice = $passwordChanged
        ? '<p data-alert-feedback="success" data-alert-title="Password updated" role="status">Your password has been updated successfully.</p>'
        : '';
    $content ??= renderCard([
        'content' => '<h2 class="type-card">Coming soon</h2><p>' . dashboardEscape($placeholder) . '</p>',
    ]);
    ?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= dashboardEscape($title) ?><?= $workspacePage ? '' : ' | Doctor' ?> | Healthcare Clinic</title>
    <?php if ($activePage === 'availability'): ?>
    <?= renderDashboardAssets('doctor', ['doctor-dashboard-css', 'availability-css', 'availability-js', 'calendar-js']) ?>
    <?php else: ?>
    <link rel="stylesheet" href="/assets/css/theme.css">
    <link rel="stylesheet" href="/assets/css/components.css">
    <link rel="stylesheet" href="/assets/css/layout.css">
    <link rel="stylesheet" href="/assets/css/doctor-dashboard.css">
    <?php endif; ?>
    <?php require __DIR__ . '/../alert-assets.php'; ?>
    <?php if ($activePage === 'notifications'): ?>
    <link rel="stylesheet" href="/assets/css/doctor-notifications.css">
    <script defer src="/assets/js/doctor-notifications.js"></script>
    <?php elseif ($activePage === 'profile'): ?>
    <link rel="stylesheet" href="/assets/css/doctor-profile.css">
    <script defer src="/assets/js/doctor-profile.js?v=<?= (int) filemtime(__DIR__ . '/../../../public/assets/js/doctor-profile.js') ?>"></script>
    <?php elseif ($activePage === 'dashboard'): ?>
    <?= renderChartAssets('/assets') ?>
    <script defer src="/assets/js/table.js"></script>
    <?php elseif ($workspacePage && $activePage !== 'availability'): ?>
    <link rel="stylesheet" href="/assets/css/availability.css">
    <link rel="stylesheet" href="/assets/css/doctor-appointments.css">
    <?php endif; ?>
    <?php if ($activePage !== 'availability'): ?>
    <script defer src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js"></script>
    <script defer src="/assets/js/layout.js"></script>
    <?php if ($workspacePage): ?>
    <script defer src="/assets/js/doctor-<?= $activePage ?>.js"></script>
    <?php endif; ?>
    <?php endif; ?>
</head>
<body>
<?= renderDashboardLayout([
    'role' => 'doctor',
    'activePage' => $activePage,
    'pageTitle' => $title,
    'pageDescription' => $description,
    'className' => 'doctor-shell ' . match ($activePage) {
        'profile' => 'doctor-profile-dashboard',
        'dashboard' => 'doctor-overview',
        default => '',
    },
    'user' => [
        'name' => $profile['full_name'] ?? '',
        'roleLabel' => implode(', ', $profile['specialisations'] ?? []) ?: 'Doctor',
        'initials' => '',
        'avatarUrl' => empty($profile['profile_picture_path']) ? '' : '/doctor/profile-media.php?kind=picture',
    ],
    'profileUrl' => '/doctor/profile.php',
    'settingsUrl' => '/doctor/settings.php',
    'navigation' => $navigation,
    'notificationUrl' => '/doctor/notifications.php',
    'logoutAction' => ['url' => '/auth/logout.php', 'csrf' => AuthService::csrf()],
    'content' => $notice . $content,
] + $dashboardOptions) ?>
<script>
    document.addEventListener("DOMContentLoaded", () => window.lucide?.createIcons());
</script>
</body>
</html>
    <?php
}

function renderDoctorWorkspace(string $page, string $title, string $description, string $content, ?string $error): void
{
    $notice = $_SESSION['availability_notice'] ?? '';
    unset($_SESSION['availability_notice']);
    $important = in_array($notice, ['Consultation completed.', 'Amendment published.'], true);
    $feedback = $error !== null
        ? '<p class="av-message av-error" role="alert" data-alert-feedback="error" data-alert-title="Unable to complete the request">'
            . dashboardEscape($error) . '</p>'
        : ($notice ? '<p class="av-message" role="status" data-alert-feedback="' . ($important ? 'success' : 'toast') . '">'
            . dashboardEscape($notice) . '</p>' : '');
    renderDoctorPage($page, $title, $description, '', '<div class="av-layout">' . $feedback . $content . '</div>');
}
