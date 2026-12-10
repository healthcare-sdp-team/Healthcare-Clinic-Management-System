<?php

declare(strict_types=1);

require_once __DIR__ . '/../../components/layout/dashboard-layout.php';
require_once __DIR__ . '/../../components/ui/card.php';
require_once __DIR__ . '/../../components/ui/badge.php';
require_once __DIR__ . '/../../components/ui/table.php';
require_once __DIR__ . '/../../services/receptionist-service.php';

// Module navigation lives here so the shared navigation config is left untouched.
const RECEPTION_NAVIGATION = [
    ['id' => 'dashboard', 'label' => 'Dashboard', 'url' => '/receptionist/index.php', 'icon' => 'layout-dashboard'],
    ['id' => 'appointments', 'label' => 'Appointments', 'url' => '/receptionist/appointments.php', 'icon' => 'calendar-days'],
    ['id' => 'schedules', 'label' => 'Doctor schedules', 'url' => '/receptionist/schedules.php', 'icon' => 'calendar-range'],
    ['id' => 'doctors', 'label' => 'Doctors', 'url' => '/receptionist/doctors.php', 'icon' => 'stethoscope'],
    ['id' => 'time-off', 'label' => 'Leave requests', 'url' => '/receptionist/time-off.php', 'icon' => 'calendar-x'],
    ['id' => 'inquiries', 'label' => 'Inquiries', 'url' => '/receptionist/inquiries.php', 'icon' => 'message-square'],
    ['id' => 'reports', 'label' => 'Reports', 'url' => '/receptionist/reports.php', 'icon' => 'chart-column'],
    ['id' => 'clinic', 'label' => 'Clinic profile', 'url' => '/receptionist/clinic-profile.php', 'icon' => 'building-2'],
];

function rcE(mixed $value): string
{
    return dashboardEscape((string) $value);
}

function rcBadge(string $status, array $labels = RECEPTION_STATUSES): string
{
    return renderBadge(['status' => $status, 'label' => $labels[$status] ?? ucfirst(str_replace('_', ' ', $status))]);
}

function rcVisibilityBadge(string $state): string
{
    $colors = ['awaiting_sign_in' => 'neutral', 'incomplete' => 'warning', 'ready' => 'info', 'public' => 'success'];
    return renderBadge(['label' => RECEPTION_VISIBILITY[$state] ?? $state, 'color' => $colors[$state] ?? 'neutral']);
}

/** @param list<string> $featureAssets Additional registered page assets. */
function renderReceptionistPage(string $activePage, string $title, string $description, string $content, array $featureAssets = [], string $actions = ''): void
{
    $feedback = '';
    if ($_SESSION['password_change_notice'] ?? false) {
        $feedback .= '<p class="av-message" role="status">Your password has been updated successfully.</p>';
    }
    unset($_SESSION['password_change_notice']);
    if ($flash = receptionFlash()) {
        $error = ($flash['type'] ?? '') === 'error';
        $feedback .= '<p class="av-message' . ($error ? ' av-error' : '') . '" role="' . ($error ? 'alert' : 'status') . '">'
            . rcE($flash['message'] ?? '') . '</p>';
        // A new account's temporary password is shown once here and never stored.
        if (is_string($flash['secret'] ?? null)) {
            $feedback .= '<div class="av-card rc-secret"><strong>Temporary password (shown once):</strong> <code>' . rcE($flash['secret'])
                . '</code><p>Give it to the doctor in person or through a secure channel. They must change it at first sign-in.</p></div>';
        }
    }
    $body = renderDashboardLayout([
        'role' => 'receptionist',
        'navigation' => RECEPTION_NAVIGATION,
        'activePage' => $activePage,
        'pageTitle' => $title,
        'pageDescription' => $description,
        'pageActions' => $actions,
        'className' => 'reception-shell',
        'user' => ['name' => 'Reception desk', 'roleLabel' => 'Receptionist', 'initials' => 'R'],
        'logoutAction' => ['url' => '/auth/logout.php', 'csrf' => AuthService::csrf()],
        'content' => '<div class="av-layout">' . $feedback . $content . '</div>',
    ]);
    $assets = array_merge(['availability-css', 'receptionist-css', 'table-js', 'receptionist-js'], $featureAssets);
    echo renderDashboardDocument('receptionist', $title . ' | Reception | Healthcare Clinic', $body, $assets);
}

/** Full page shown when the module cannot load clinic data (not deployed, no clinic link, or record not found). */
function renderReceptionistUnavailable(string $activePage, string $title, RuntimeException $error): void
{
    if ($error instanceof ReceptionActionError && $error->getCode() === 404) {
        http_response_code(404);
    }
    renderReceptionistPage($activePage, $title, '', renderCard([
        'content' => '<h2 class="type-card">' . ($error instanceof ReceptionActionError ? 'Not available' : 'Clinic data unavailable')
            . '</h2><p>' . rcE($error->getMessage()) . '</p>',
    ]));
}

/** Runs a page body; data errors render the unavailable card instead of a PHP error. */
function receptionPage(string $activePage, string $title, callable $render): void
{
    try {
        $render();
    } catch (ReceptionUnavailable | ReceptionActionError $error) {
        renderReceptionistUnavailable($activePage, $title, $error);
    }
}

/** Entry for every page: role guard, no-store, then the view. */
function receptionGuard(): array
{
    $account = requireAccount('receptionist');
    header('Cache-Control: private, no-store');
    return $account;
}
