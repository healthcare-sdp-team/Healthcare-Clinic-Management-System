<?php

require_once __DIR__ . '/sidebar.php';
require_once __DIR__ . '/topbar.php';
require_once __DIR__ . '/assets.php';

/** Compose one document from escaped metadata and an already rendered, trusted body. */
function renderDashboardDocument(string $role, string $title, string $body, array $assetKeys = [], string $head = ''): string
{
    $assets = renderDashboardAssets($role, $assetKeys);
    $title = dashboardEscape($title);

    return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{$title}</title>
    {$assets}
    {$head}
</head>
<body>
{$body}
</body>
</html>
HTML;
}

function dashboardEscape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function dashboardUrl(string $url): string
{
    $url = trim($url);
    if ($url === '' || preg_match('/[\x00-\x20\x7f]/', $url)
        || str_contains($url, chr(92)) || str_starts_with($url, '//')) {
        return '';
    }

    if (preg_match('/^[a-z][a-z0-9+.\x2d]*:/i', $url)
        && (!preg_match('~^https?://~i', $url) || !parse_url($url, PHP_URL_HOST))) {
        return '';
    }

    return $url;
}

/** Render a validated logoutAction with a same-origin path and a session CSRF token. */
function renderDashboardLogoutForm(array $action, string $buttonClass): void
{
    ?>
    <form action="<?= dashboardEscape($action['url']) ?>" method="post"<?php if (($action['confirmation'] ?? '') !== ''): ?>
        data-patient-confirm="<?= dashboardEscape($action['confirmation']) ?>"
        data-patient-confirm-title="Sign Out" data-patient-confirm-type="info"
        data-patient-confirm-button="Log out" data-patient-loading="Signing out..."<?php endif; ?>>
        <input type="hidden" name="csrf" value="<?= dashboardEscape($action['csrf']) ?>">
        <button type="submit" class="<?= dashboardEscape($buttonClass) ?>" title="Log out">
            <i data-lucide="log-out" aria-hidden="true"></i>
            <span class="dashboard-nav-label">Log out</span>
        </button>
    </form>
    <?php
}

function renderDashboardLayout(array $options = []): string
{
    static $instance = 0;
    $navigation = require __DIR__ . '/../../config/navigation.php';
    $layout = $options + [
        'role' => 'patient',
        'pageTitle' => 'Dashboard',
        'pageDescription' => '',
        'activePage' => '',
        'user' => [],
        'content' => '',
        'pageActions' => '',
        'footer' => '',
        'className' => '',
        'appName' => 'Healthcare Clinic',
        'logo' => '',
        'settingsUrl' => '',
        'logoutUrl' => '',
        'logoutAction' => null,
        'showSidebarUtility' => true,
        'profileUrl' => '',
        'profileLabel' => 'Profile',
        'profileMenu' => true,
        'breadcrumbs' => [],
        'notifications' => false,
        'showSidebarUser' => false,
    ];
    $role = $layout['role'];
    if (!isset($navigation[$role])) {
        throw new InvalidArgumentException('Unsupported dashboard role.');
    }

    $layout['navigation'] ??= $navigation[$role];
    $action = $layout['logoutAction'];
    $actionUrl = is_string($action['url'] ?? null) ? dashboardUrl($action['url']) : '';
    $csrf = $action['csrf'] ?? null;
    $confirmation = $action['confirmation'] ?? null;
    $layout['logoutAction'] = str_starts_with($actionUrl, '/') && is_string($csrf) && $csrf !== ''
        ? ['url' => $actionUrl, 'csrf' => $csrf, 'confirmation' => is_string($confirmation) ? $confirmation : '']
        : null;
    $layout['user'] += ['name' => '', 'roleLabel' => ucfirst($role), 'avatarUrl' => '', 'initials' => ''];
    $layout['id'] = 'dashboard-' . ++$instance;
    $e = 'dashboardEscape';
    $id = $layout['id'];

    ob_start();
    ?>
    <div class="dashboard <?= $e($layout['className']) ?>" data-dashboard>
        <a class="dashboard-skip" href="#<?= $id ?>-main">Skip to content</a>
        <?= renderDashboardSidebar($layout) ?>
        <div class="dashboard-backdrop" data-dashboard-backdrop hidden></div>
        <div class="dashboard-workspace" data-dashboard-workspace>
            <?= renderDashboardTopbar($layout) ?>
            <main class="dashboard-main" id="<?= $id ?>-main" tabindex="-1">
                <header class="dashboard-page-heading">
                    <div>
                        <h1><?= $e($layout['headingTitle'] ?? $layout['pageTitle']) ?></h1>
                        <?php if ($layout['pageDescription'] !== ''): ?>
                            <p><?= $e($layout['pageDescription']) ?></p>
                        <?php endif; ?>
                    </div>
                    <?php if ($layout['pageActions'] !== ''): ?>
                        <div class="dashboard-actions"><?= $layout['pageActions'] ?></div>
                    <?php endif; ?>
                </header>
                <?= $layout['content'] ?>
            </main>
            <?php if ($layout['footer'] !== ''): ?>
                <footer class="dashboard-footer"><?= $layout['footer'] ?></footer>
            <?php endif; ?>
        </div>
    </div>
    <?php
    return ob_get_clean();
}
