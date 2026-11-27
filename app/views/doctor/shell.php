<?php

require_once __DIR__ . '/../../components/layout/dashboard-layout.php';
require_once __DIR__ . '/../../components/ui/card.php';
require_once __DIR__ . '/../../components/ui/chart-assets.php';

function renderDoctorPage(
    string $activePage,
    string $title,
    string $description,
    string $placeholder,
    ?string $content = null,
    array $user = [],
    array $dashboardOptions = []
): void {
    $passwordChanged = $_SESSION['password_change_notice'] ?? false;
    unset($_SESSION['password_change_notice']);
    $notice = $passwordChanged
        ? '<p role="status">Your password has been updated successfully.</p>'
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
    <title><?= dashboardEscape($title) ?> | Doctor | Healthcare Clinic</title>
    <link rel="stylesheet" href="/assets/css/theme.css">
    <link rel="stylesheet" href="/assets/css/components.css">
    <link rel="stylesheet" href="/assets/css/layout.css">
    <?php if ($activePage === 'profile'): ?>
    <link rel="stylesheet" href="/assets/css/doctor-profile.css">
    <script defer src="/assets/js/doctor-profile.js"></script>
    <?php elseif ($activePage === 'dashboard'): ?>
    <link rel="stylesheet" href="/assets/css/doctor-dashboard.css">
    <?= renderChartAssets('/assets') ?>
    <?php endif; ?>
    <script defer src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js"></script>
    <script defer src="/assets/js/layout.js"></script>
</head>
<body>
<?= renderDashboardLayout([
    'role' => 'doctor',
    'activePage' => $activePage,
    'pageTitle' => $title,
    'pageDescription' => $description,
    'className' => match ($activePage) {
        'profile' => 'doctor-profile-dashboard',
        'dashboard' => 'doctor-overview',
        default => '',
    },
    'user' => $user + ['roleLabel' => 'Doctor', 'initials' => 'D'],
    'settingsUrl' => '/doctor/settings.php',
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
