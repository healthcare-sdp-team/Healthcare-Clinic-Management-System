<?php

declare(strict_types=1);

require_once __DIR__ . '/../../components/layout/dashboard-layout.php';
require_once __DIR__ . '/../../services/patient-service.php';

function renderPatientLayout(
    array $account,
    array $page,
    ?string $patientName = null,
    ?PatientService $service = null
): string {
    if ($patientName === null) {
        try {
            $service ??= new PatientService($account);
            $patientName = $service->getProfile()['full_name'] ?? null;
        } catch (Exception) {
            // The portal stays usable if the header identity cannot be loaded.
        }
    }

    if (!array_key_exists('unreadNotifications', $page)) {
        try {
            $service ??= new PatientService($account);
            $page['unreadNotifications'] = $service->getUnreadNotificationCount();
        } catch (Exception) {
            // An unavailable count leaves the inbox link usable without a badge.
        }
    }

    $name = trim($patientName ?? '') ?: 'Patient';
    $words = preg_split('/\s+/u', $name, 3, PREG_SPLIT_NO_EMPTY) ?: [];
    $initials = mb_strtoupper(implode('', array_map(
        static fn(string $word): string => mb_substr($word, 0, 1),
        array_slice($words, 0, 2)
    )));

    return renderDashboardLayout([
        'role' => 'patient',
        'className' => 'patient-shell',
        'navigation' => require __DIR__ . '/../../config/patient-navigation.php',
        'user' => ['name' => $name, 'roleLabel' => 'Patient', 'initials' => $initials],
        'profileUrl' => '/patient/profile.php',
        'notificationUrl' => '/patient/notifications.php',
        'logoutAction' => ['url' => '/auth/logout.php', 'csrf' => AuthService::csrf()],
    ] + $page) . <<<'HTML'
<script>
{
    const shell = document.querySelector('.patient-shell');
    // The shared layout also puts its logout form in the sidebar. Remove it
    // from the drawer's keyboard focus list while keeping the topbar form.
    shell?.querySelector('.dashboard-sidebar-utility')?.remove();
    const profileLink = shell?.querySelector('.dashboard-profile-links a[href="/patient/profile.php"]');
    if (profileLink) profileLink.textContent = 'My Profile';
}
</script>
HTML;
}
