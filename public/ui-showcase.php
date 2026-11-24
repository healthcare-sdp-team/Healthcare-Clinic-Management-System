<?php

require_once __DIR__ . '/../app/components/layout/dashboard-layout.php';
require_once __DIR__ . '/../app/components/ui/button.php';
require_once __DIR__ . '/../app/components/ui/card.php';
require_once __DIR__ . '/../app/components/ui/stat-card.php';
require_once __DIR__ . '/../app/components/ui/badge.php';
require_once __DIR__ . '/../app/components/ui/table.php';
require_once __DIR__ . '/../app/components/ui/calendar.php';
require_once __DIR__ . '/../app/components/ui/pie-chart.php';
require_once __DIR__ . '/../app/components/ui/line-chart.php';
require_once __DIR__ . '/../app/components/ui/bar-chart.php';

/** Build a local component-library URL from a configured route key. */
function showcaseUrl(string $component): string
{
    return 'ui-showcase.php?component=' . rawurlencode($component);
}

$routes = require __DIR__ . '/../app/config/showcase.php';
$requested = $_GET['component'] ?? 'overview';
// Resolve the view through the allowlist, including when PHP receives an array parameter.
$current = is_string($requested) && isset($routes[$requested]) ? $requested : 'overview';
$selected = $routes[$current];
$components = array_filter($routes, static fn(array $entry): bool => isset($entry['group']));
$groups = [];
$navigation = [];
foreach ($routes as $key => $entry) {
    $item = ['id' => $key, 'label' => $entry['name'], 'icon' => $entry['icon'], 'url' => showcaseUrl($key)];
    if (isset($entry['group'])) {
        $groups[$entry['group']][$key] = $entry;
        continue;
    }
    $navigation[] = $item;
}
foreach ($groups as $group => $entries) {
    $items = [];
    foreach ($entries as $key => $entry) {
        $items[] = ['id' => $key, 'label' => $entry['name'], 'icon' => $entry['icon'], 'url' => showcaseUrl($key)];
    }
    $navigation[] = ['label' => $group, 'children' => $items];
}

$title = $current === 'overview' ? 'Component Library' : $selected['name'];
$e = 'dashboardEscape';
ob_start();
require __DIR__ . '/../app/views/showcase/' . $selected['view'];
if (isset($selected['code'])):
    ?>
    <!-- Usage documentation for the selected reusable component. -->
    <section class="showcase-preview" data-showcase-snippet aria-labelledby="usage-heading">
        <h2 id="usage-heading">PHP usage</h2>
        <p><code><?= $e($selected['file']) ?></code></p>
        <?php if (!empty($selected['properties'])): ?>
            <h3>Configuration</h3>
            <dl class="showcase-properties">
                <?php foreach ($selected['properties'] as $property => $meaning): ?>
                    <dt><code><?= $e($property) ?></code></dt>
                    <dd><?= $e($meaning) ?></dd>
                <?php endforeach; ?>
            </dl>
        <?php endif; ?>
        <pre tabindex="0" aria-label="PHP example"><code><?= $e($selected['code']) ?></code></pre>
        <button type="button" class="ui-btn ui-btn--small ui-btn--secondary" data-showcase-copy>Copy Code</button>
        <span class="showcase-copy-status" role="status"></span>
    </section>
    <?php
endif;
$content = ob_get_clean();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $e($current === 'overview' ? $title : $title . ' | Component Library') ?></title>
    <link rel="stylesheet" href="assets/css/theme.css">
    <link rel="stylesheet" href="assets/css/components.css">
    <link rel="stylesheet" href="assets/css/layout.css">
    <?php if ($current === 'typography'): ?><link rel="stylesheet" href="assets/css/auth.css"><?php endif; ?>
    <link rel="stylesheet" href="assets/css/showcase.css">
    <script defer src="assets/js/button.js"></script>
    <script defer src="assets/js/layout.js"></script>
    <script defer src="assets/js/table.js"></script>
    <script defer src="assets/js/showcase.js"></script>
    <script defer src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js"></script>
    <?php if ($current === 'calendar'): ?><?= renderCalendarAssets() ?><?php endif; ?>
    <?php if (in_array($current, ['pie-chart', 'line-chart', 'bar-chart'], true)): ?><?= renderChartAssets() ?><?php endif; ?>
</head>
<body>
<?= renderDashboardLayout([
    'role' => 'admin',
    'appName' => 'Healthcare Clinic',
    'className' => 'showcase-dashboard',
    'pageTitle' => $title,
    'pageDescription' => $selected['description'] ?? 'Shared PHP components and live examples for the Healthcare Clinic application.',
    'navigation' => $navigation,
    'activePage' => $current,
    'breadcrumbs' => $current === 'overview' ? [] : [['label' => 'Component Library', 'url' => showcaseUrl('overview')]],
    'profileMenu' => false,
    'notifications' => false,
    'content' => $content,
]) ?>
<script>
    document.addEventListener("DOMContentLoaded", () => window.lucide?.createIcons());
</script>
</body>
</html>
