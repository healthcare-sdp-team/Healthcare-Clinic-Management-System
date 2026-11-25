<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth-guard.php';
require_once __DIR__ . '/../../app/components/layout/dashboard-layout.php';
require_once __DIR__ . '/../../app/components/ui/stat-card.php';

// Allow only authenticated patients.
$account = requireAccount('patient');

// Temporary sample data.
$upcomingAppointments = 2;
$completedAppointments = 5;
$unreadNotifications = 3;

ob_start();
?>

<div class="dashboard-grid">

    <?= renderStatCard([
        'label' => 'Upcoming Appointments',
        'value' => $upcomingAppointments,
        'icon' => 'calendar',
    ]) ?>

    <?= renderStatCard([
        'label' => 'Completed Appointments',
        'value' => $completedAppointments,
        'icon' => 'calendar-check',
    ]) ?>

    <?= renderStatCard([
        'label' => 'Unread Notifications',
        'value' => $unreadNotifications,
        'icon' => 'bell',
    ]) ?>

</div>

<p>Sample dashboard data for development.</p>

<form action="/auth/logout.php" method="post">
    <input type="hidden" name="csrf"
           value="<?= dashboardEscape(AuthService::csrf()) ?>">

    <button type="submit">Log out</button>
</form>

<?php
$content = ob_get_clean();
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1">

    <title>Patient Dashboard | Healthcare Clinic</title>

    <link rel="stylesheet" href="/assets/css/theme.css">
    <link rel="stylesheet" href="/assets/css/components.css">
    <link rel="stylesheet" href="/assets/css/layout.css">

    <script defer
        src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js">
    </script>

    <script defer src="/assets/js/layout.js"></script>
</head>

<body>

<?= renderDashboardLayout([
    'role' => 'patient',
    'activePage' => 'dashboard',
    'pageTitle' => 'Patient Dashboard',
    'pageDescription' =>
        'Welcome back! Manage your healthcare appointments.',
    'breadcrumbs' => [
        ['label' => 'Patient Portal'],
        ['label' => 'Dashboard'],
    ],
    'user' => [
        'name' => 'Patient',
        'roleLabel' => 'Patient',
    ],
    'showSidebarUser' => true,
    'notifications' => true,
    'content' => $content,
]) ?>

<script>
    document.addEventListener('DOMContentLoaded', () => {
        window.lucide?.createIcons();
    });
</script>

</body>
</html>