<?php

function renderDashboardTopbar(array $options): string
{
    $e = 'dashboardEscape';
    $user = $options['user'];
    $avatar = dashboardUrl($user['avatarUrl']);
    preg_match('/^\s*(\S)/u', $user['name'], $initial);
    $initials = $user['initials'] ?: strtoupper($initial[1] ?? '?');
    $logoutAction = $options['logoutAction'] ?? null;
    $links = array_filter([
        ($options['profileLabel'] ?? 'Profile') => dashboardUrl($options['profileUrl']),
        'Settings' => dashboardUrl($options['settingsUrl']),
        'Log out' => $logoutAction ? '' : dashboardUrl($options['logoutUrl']),
    ]);
    $menu = $options['profileMenu'] && ($links || $logoutAction);
    ob_start();
    ?>
    <header class="dashboard-topbar">
        <button class="dashboard-icon-button" type="button" data-dashboard-toggle
                aria-label="Toggle sidebar" aria-expanded="true" aria-controls="<?= $e($options['id']) ?>-sidebar">
            <i data-lucide="menu" aria-hidden="true"></i><span aria-hidden="true">☰</span>
        </button>
        <div class="dashboard-topbar-heading">
            <?php if ($options['breadcrumbs']): ?>
                <nav class="dashboard-breadcrumbs" aria-label="Breadcrumb">
                    <ol>
                        <?php foreach ($options['breadcrumbs'] as $crumb): ?>
                            <?php $url = dashboardUrl($crumb['url'] ?? ''); ?>
                            <li>
                                <?php if ($url): ?>
                                    <a href="<?= $e($url) ?>"><?= $e($crumb['label']) ?></a>
                                <?php else: ?>
                                    <span><?= $e($crumb['label']) ?></span>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                </nav>
            <?php endif; ?>
            <strong><?= $e($options['pageTitle']) ?></strong>
        </div>
        <?php $notificationUrl = dashboardUrl($options['notificationUrl'] ?? ''); ?>
        <?php if ($notificationUrl !== ''): ?>
            <?php $unread = $options['unreadNotifications'] ?? null; ?>
            <a class="dashboard-icon-button dashboard-notification-link" href="<?= $e($notificationUrl) ?>"
               aria-label="<?= $e($unread === null ? 'Recent notifications' : "Recent notifications, $unread unread") ?>">
                <i data-lucide="bell" aria-hidden="true"></i><span aria-hidden="true">&#128276;</span>
                <?php if ($unread > 0): ?><small aria-hidden="true"><?= $unread > 99 ? '99+' : (int) $unread ?></small><?php endif; ?>
            </a>
        <?php elseif ($options['notifications']): ?>
            <button class="dashboard-icon-button" type="button" disabled title="Notifications unavailable" aria-label="Notifications unavailable">
                <i data-lucide="bell" aria-hidden="true"></i><span aria-hidden="true">♧</span>
            </button>
        <?php endif; ?>
        <?php if ($menu): ?>
            <details class="dashboard-profile" data-dashboard-profile>
                <summary class="dashboard-profile-trigger">
        <?php else: ?>
            <div class="dashboard-profile-trigger">
        <?php endif; ?>
                <span class="dashboard-avatar" aria-hidden="true">
                    <?php if ($avatar !== ''): ?>
                        <img src="<?= $e($avatar) ?>" alt="">
                    <?php else: ?>
                        <?= $e($initials) ?>
                    <?php endif; ?>
                </span>
                <span class="dashboard-profile-text">
                    <strong><?= $e($user['name'] ?: $user['roleLabel']) ?></strong>
                    <?php if ($user['name'] !== ''): ?><small><?= $e($user['roleLabel']) ?></small><?php endif; ?>
                </span>
                <?php if ($menu): ?><i data-lucide="chevron-down" aria-hidden="true"></i><?php endif; ?>
        <?php if ($menu): ?>
                </summary>
                <ul class="dashboard-profile-links">
                    <?php foreach ($links as $label => $url): ?>
                        <li><a href="<?= $e($url) ?>"><?= $e($label) ?></a></li>
                    <?php endforeach; ?>
                    <?php if ($logoutAction): ?>
                        <li><?php renderDashboardLogoutForm($logoutAction, 'dashboard-logout'); ?></li>
                    <?php endif; ?>
                </ul>
            </details>
        <?php else: ?>
            </div>
        <?php endif; ?>
    </header>
    <?php
    return ob_get_clean();
}
