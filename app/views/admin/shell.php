<?php

declare(strict_types=1);

// Administrator portal shell used by Support Inbox and Notifications. It reuses the patient portal's
// feedback/confirm assets and layout classes so the admin Notifications page looks and behaves like the patient page.

require_once __DIR__ . '/../../components/layout/dashboard-layout.php';
require_once __DIR__ . '/../../services/admin-notification-service.php';
require_once __DIR__ . '/../../services/patient-flash.php';

function renderAdminPortalLayout(array $account, array $page, ?string $name = null, ?AdminNotificationService $service = null): string
{
    if ($name === null) {
        try {
            $service ??= new AdminNotificationService($account);
            $name = $service->getIdentity()['name'];
        } catch (Throwable) {
            // The page stays usable if the header identity cannot be loaded.
        }
    }
    if (!array_key_exists('unreadNotifications', $page)) {
        try {
            $service ??= new AdminNotificationService($account);
            $page['unreadNotifications'] = $service->getUnreadNotificationCount();
        } catch (Throwable) {
            // An unavailable count leaves the bell usable without a badge.
        }
    }
    $name = trim($name ?? '') ?: 'Administrator';
    $words = preg_split('/\s+/u', $name, 3, PREG_SPLIT_NO_EMPTY) ?: [];
    $initials = mb_strtoupper(implode('', array_map(static fn(string $w): string => mb_substr($w, 0, 1), array_slice($words, 0, 2))));

    return '<link rel="stylesheet" href="/assets/css/patient-feedback.css">' . "\n"
        . renderDashboardLayout([
            'role' => 'admin',
            'className' => 'patient-shell admin-portal-shell',
            'user' => ['name' => $name, 'roleLabel' => 'Administrator', 'initials' => $initials],
            'profileUrl' => '/admin/profile.php',
            'notificationUrl' => '/admin/notifications.php',
            'logoutAction' => ['url' => '/auth/logout.php', 'csrf' => AuthService::csrf()],
        ] + $page)
        . "\n" . PatientFlash::renderContainer((string) ($account['id'] ?? '')) . "\n"
        . '<script defer src="/assets/js/patient-feedback.js"></script>' . "\n"
        . <<<'HTML'
<script>
{
    const shell = document.querySelector('.admin-portal-shell');
    shell?.querySelector('.dashboard-sidebar-utility')?.remove();
    const logoutForm = shell?.querySelector('form[action="/auth/logout.php"]');
    if (logoutForm && !logoutForm.hasAttribute('data-patient-confirm')) {
        logoutForm.setAttribute('data-patient-confirm', 'Are you sure you want to sign out of your Administrator session?');
        logoutForm.setAttribute('data-patient-confirm-title', 'Sign Out');
        logoutForm.setAttribute('data-patient-confirm-type', 'info');
        logoutForm.setAttribute('data-patient-confirm-button', 'Log out');
        logoutForm.setAttribute('data-patient-loading', 'Signing out...');
    }
}
</script>
HTML;
}
