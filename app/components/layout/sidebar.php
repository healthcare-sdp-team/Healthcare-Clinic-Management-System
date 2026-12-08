<?php

/**
 * Render configured links and heading-only groups, including nested items.
 *
 * @param array $items Navigation items with labels, optional URLs, icons, and children.
 * @param string $activePage Identifier of the current navigation link.
 */
function renderDashboardNavItems(array $items, string $activePage): void
{
    $e = 'dashboardEscape';
    ?>
    <ul class="dashboard-nav-list">
        <?php foreach ($items as $item):
            $url = dashboardUrl($item['url'] ?? '');
            $label = $e($item['label']);
            $children = $item['children'] ?? [];
            $active = $activePage !== '' && ($item['id'] ?? '') === $activePage;
            ?>
            <li<?= $url === '' && $children ? ' class="dashboard-nav-group"' : '' ?>>
                <?php if ($url !== ''): ?>
                    <a class="dashboard-nav-link" href="<?= $e($url) ?>" <?= $active ? 'aria-current="page"' : '' ?> title="<?= $label ?>">
                        <i data-lucide="<?= $e($item['icon'] ?? 'circle') ?>" aria-hidden="true"></i>
                        <span class="dashboard-nav-label"><?= $label ?></span>
                    </a>
                <?php else: ?>
                    <span class="dashboard-nav-heading dashboard-nav-label"><?= $label ?></span>
                <?php endif; ?>
                <?php if ($children): ?>
                    <?php renderDashboardNavItems($children, $activePage); ?>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ul>
    <?php
}

/**
 * Render the shared sidebar from dashboard layout options.
 *
 * @param array $options Branding, navigation, active page, utility URLs, and optional user information.
 * @return string Sidebar HTML for the shared dashboard shell.
 */
function renderDashboardSidebar(array $options): string
{
    $e = 'dashboardEscape';
    $logo = dashboardUrl($options['logo']);
    $navigation = [];
    $links = [];
    foreach ($options['navigation'] as $item) {
        if ($item['utility'] ?? false) {
            $links[] = $item;
        } else {
            $navigation[] = $item;
        }
    }
    $showUtility = $options['showSidebarUtility'] ?? true;
    $logoutAction = $showUtility ? ($options['logoutAction'] ?? null) : null;
    $legacyLinks = [
        ['id' => 'settings', 'label' => 'Settings', 'icon' => 'settings', 'url' => dashboardUrl($options['settingsUrl'])],
        ['label' => 'Log out', 'icon' => 'log-out', 'url' => $logoutAction ? '' : dashboardUrl($options['logoutUrl'])],
    ];
    $links = $showUtility
        ? array_merge($links, array_filter($legacyLinks, static fn(array $link): bool => $link['url'] !== ''))
        : [];
    ob_start();
    ?>
    <aside class="dashboard-sidebar <?= $e($options['sidebarClassName'] ?? '') ?>"
           id="<?= $e($options['id']) ?>-sidebar" data-dashboard-sidebar aria-label="Dashboard sidebar">
        <div class="dashboard-brand">
            <span class="dashboard-logo">
                <?php if ($logo !== ''): ?>
                    <img src="<?= $e($logo) ?>" alt="">
                <?php else: ?>
                    <i data-lucide="heart-pulse" aria-hidden="true"></i>
                <?php endif; ?>
            </span>
            <span class="dashboard-nav-label"><?= $e($options['appName']) ?></span>
            <button class="dashboard-icon-button dashboard-drawer-close" type="button" data-dashboard-close aria-label="Close sidebar">
                <i data-lucide="x" aria-hidden="true"></i><span aria-hidden="true">×</span>
            </button>
        </div>
        <?php if ($navigation || $links || $logoutAction): ?>
            <nav class="dashboard-navigation" aria-label="<?= $e(ucfirst($options['role'])) ?> navigation">
                <?php if ($navigation): ?>
                    <?php renderDashboardNavItems($navigation, $options['activePage']); ?>
                <?php endif; ?>
                <?php if ($links || $logoutAction): ?>
                    <!-- Keep configured utility links below the main navigation groups. -->
                    <div class="dashboard-sidebar-utility">
                        <?php if ($links): ?>
                            <?php renderDashboardNavItems($links, $options['activePage']); ?>
                        <?php endif; ?>
                        <?php if ($logoutAction): ?>
                            <?php renderDashboardLogoutForm($logoutAction, 'dashboard-nav-link dashboard-logout'); ?>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </nav>
        <?php endif; ?>
        <?php if ($options['showSidebarUser'] && $options['user']['name'] !== ''): ?>
            <div class="dashboard-sidebar-user dashboard-nav-label">
                <strong><?= $e($options['user']['name']) ?></strong>
                <span><?= $e($options['user']['roleLabel']) ?></span>
            </div>
        <?php endif; ?>
    </aside>
    <?php
    return ob_get_clean();
}
