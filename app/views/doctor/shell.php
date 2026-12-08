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
            $dashboardOptions['unreadNotifications'] = doctorDashboardUnread(doctorDashboardNotificationScope($accountId));
        } catch (SupabaseException) {
            // The bell can still link to the dashboard when the count is unavailable.
        }
    }
    $workspacePage = in_array($activePage, ['appointments', 'availability', 'consultations'], true);
    $passwordChanged = $_SESSION['password_change_notice'] ?? false;
    unset($_SESSION['password_change_notice']);
    $notice = $passwordChanged
        ? '<p role="status">Your password has been updated successfully.</p>'
        : '';
    $content ??= renderCard([
        'content' => '<h2 class="type-card">Coming soon</h2><p>' . dashboardEscape($placeholder) . '</p>',
    ]);
    $assets = ['doctor-dashboard-css'];
    if ($activePage === 'profile') {
        $assets = array_merge($assets, ['doctor-profile-css', 'doctor-profile-js']);
    } elseif ($activePage === 'dashboard') {
        $assets[] = 'charts-js';
    } elseif ($workspacePage) {
        $assets[] = 'availability-css';
        if ($activePage !== 'availability') {
            $assets[] = 'doctor-appointments-css';
        }
        if ($activePage === 'consultations') {
            $assets[] = 'doctor-consultations-css';
        }
        $assets[] = $activePage === 'appointments' ? 'doctor-appointments-js' : 'availability-js';
    }
    $assets = array_merge($assets, $dashboardOptions['assetKeys'] ?? []);
    unset($dashboardOptions['assetKeys']);

    $body = renderDashboardLayout([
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
        'notificationUrl' => $activePage === 'dashboard' ? '#notifications' : '/doctor/index.php#notifications',
        'logoutAction' => ['url' => '/auth/logout.php', 'csrf' => AuthService::csrf()],
        'content' => $notice . $content,
    ] + $dashboardOptions);
    $documentTitle = $title . ($workspacePage ? '' : ' | Doctor') . ' | Healthcare Clinic';
    echo renderDashboardDocument('doctor', $documentTitle, $body, $assets);
}
