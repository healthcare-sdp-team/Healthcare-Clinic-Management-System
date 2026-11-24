<?php

require_once __DIR__ . '/../app/components/layout/dashboard-layout.php';
require_once __DIR__ . '/../app/components/ui/button.php';
require_once __DIR__ . '/../app/components/ui/card.php';
require_once __DIR__ . '/../app/components/ui/stat-card.php';

$roles = [
    'admin' => ['Clinic overview', 'Team example', 'users'],
    'doctor' => ['Doctor overview', 'Schedule example', 'calendar'],
    'patient' => ['Patient overview', 'Visit example', 'heart-pulse'],
    'receptionist' => ['Reception overview', 'Check-in example', 'clipboard-list'],
];
$requestedRole = $_GET['role'] ?? '';
$role = is_string($requestedRole) && isset($roles[$requestedRole]) ? $requestedRole : 'admin';
[$overview, $example, $icon] = $roles[$role];
$roleLabel = ucfirst($role);
$base = '?role=' . $role;
$pages = [
    'overview' => $overview,
    'example' => $example,
    'settings' => 'Settings preview',
];
$requestedPage = $_GET['page'] ?? '';
$page = is_string($requestedPage) && isset($pages[$requestedPage]) ? $requestedPage : 'overview';
$title = $pages[$page];
$navigation = [
    [
        'label' => 'Example navigation',
        'children' => [
            ['id' => 'overview', 'label' => $overview, 'url' => $base, 'icon' => 'layout-dashboard'],
            ['id' => 'example', 'label' => $example, 'url' => $base . '&page=example', 'icon' => $icon],
        ],
    ],
];

ob_start();
?>
<div class="dashboard-grid">
    <?= renderStatCard(['label' => 'Sample appointments', 'value' => 24, 'icon' => 'calendar']) ?>
    <?= renderStatCard(['label' => 'Sample completed visits', 'value' => 12, 'icon' => 'calendar-check']) ?>
    <?= renderStatCard(['label' => 'Sample waiting list', 'value' => 5, 'icon' => 'clock']) ?>
</div>
<?php ob_start(); ?>
<h2 id="preview">Layout preview</h2>
<p>Role switching changes this demonstration only. Profile, settings and log out links preview the interface.</p>
<form method="get" class="dashboard-actions">
    <label for="preview-role">Preview role</label>
    <select id="preview-role" name="role">
        <?php foreach (array_keys($roles) as $choice): ?>
            <option value="<?= dashboardEscape($choice) ?>" <?= $choice === $role ? 'selected' : '' ?>>
                <?= dashboardEscape(ucfirst($choice)) ?>
            </option>
        <?php endforeach; ?>
    </select>
    <?= renderButton(['text' => 'Switch preview', 'type' => 'submit', 'variant' => 'primary']) ?>
</form>
<?php
echo renderCard(['content' => ob_get_clean()]);
$content = ob_get_clean();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= dashboardEscape($title) ?> | Dashboard layout showcase</title>
    <link rel="stylesheet" href="assets/css/theme.css">
    <link rel="stylesheet" href="assets/css/components.css">
    <link rel="stylesheet" href="assets/css/layout.css">
    <script defer src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js"></script>
    <script defer src="assets/js/layout.js"></script>
</head>
<body>
<?= renderDashboardLayout([
    'role' => $role,
    'navigation' => $navigation,
    'activePage' => $page,
    'pageTitle' => $title,
    'pageDescription' => 'Shared dashboard layout demonstration with sample data.',
    'breadcrumbs' => [['label' => 'Layout showcase', 'url' => $base], ['label' => $title]],
    'user' => ['name' => $roleLabel . ' Demo'],
    'showSidebarUser' => true,
    'notifications' => true,
    'profileUrl' => $base . '#preview',
    'settingsUrl' => $base . '&page=settings',
    'logoutUrl' => $base . '#preview',
    'content' => $content,
    'footer' => '<a href="ui-showcase.php">Shared UI showcase</a>',
]) ?>
<script>
    document.addEventListener("DOMContentLoaded", () => window.lucide?.createIcons());
</script>
</body>
</html>
