<?php

declare(strict_types=1);

const DASHBOARD_CHART_LIBRARY = 'https://cdn.jsdelivr.net/npm/chart.js@4.5.1/dist/chart.umd.min.js';
const DASHBOARD_CALENDAR_LIBRARY = 'https://cdn.jsdelivr.net/npm/fullcalendar@6.1.22/index.global.min.js';

/**
 * Resolve code-owned asset keys for one dashboard document.
 * The catalogue controls ordering and places prerequisites before consumers.
 */
function renderDashboardAssets(string $role, array $keys = []): string
{
    $roles = ['patient', 'doctor', 'admin', 'receptionist'];
    if (!in_array($role, $roles, true)) {
        throw new InvalidArgumentException('Unsupported dashboard asset role.');
    }

    $catalogue = [
        'theme' => ['/assets/css/theme.css'],
        'components' => ['/assets/css/components.css'],
        'layout-css' => ['/assets/css/layout.css'],
        'patient-css' => ['/assets/css/patient.css', ['patient', 'admin']],
        'doctor-dashboard-css' => ['/assets/css/doctor-dashboard.css', ['doctor']],
        'doctor-profile-css' => ['/assets/css/doctor-profile.css', ['doctor', 'admin']],
        'availability-css' => ['/assets/css/availability.css', ['doctor', 'receptionist']],
        'doctor-appointments-css' => ['/assets/css/doctor-appointments.css', ['doctor']],
        'doctor-consultations-css' => ['/assets/css/doctor-consultations.css', ['doctor']],
        'admin-dashboard-css' => ['/assets/css/admin_dashboard.css', ['admin']],
        'admin-users-css' => ['/assets/css/admin_users.css', ['admin']],
        'admin-profile-css' => ['/assets/css/admin_profile.css', ['admin']],
        'admin-reports-css' => ['/assets/css/admin_reports.css', ['admin']],
        'admin-support-css' => ['/assets/css/admin_support.css', ['admin']],
        'receptionist-css' => ['/assets/css/receptionist.css', ['receptionist']],
        'feedback-css' => ['/assets/css/patient-feedback.css', ['patient', 'admin']],
        'chart-library' => [DASHBOARD_CHART_LIBRARY],
        'charts-js' => ['/assets/js/charts.js'],
        'patient-dirty-forms-js' => ['/assets/js/patient-dirty-forms.js', ['patient'], true],
        'icons' => ['https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js'],
        'layout-js' => ['/assets/js/layout.js'],
        'button-js' => ['/assets/js/button.js'],
        'table-js' => ['/assets/js/table.js'],
        'feedback-js' => ['/assets/js/patient-feedback.js', ['patient', 'admin']],
        'doctor-profile-js' => ['/assets/js/doctor-profile.js', ['doctor', 'admin']],
        'admin-profile-js' => ['/assets/js/admin-profile.js', ['admin']],
        'doctor-appointments-js' => ['/assets/js/doctor-appointments.js', ['doctor']],
        'availability-js' => ['/assets/js/doctor-availability.js', ['doctor']],
        'receptionist-js' => ['/assets/js/receptionist.js', ['receptionist']],
        // Workspace listeners must be installed before the calendar emits its first dates event.
        'calendar-library' => [DASHBOARD_CALENDAR_LIBRARY],
        'calendar-js' => ['/assets/js/calendar.js'],
    ];

    $selected = array_fill_keys(['theme', 'components', 'layout-css', 'icons', 'layout-js'], true);
    foreach ($keys as $key) {
        if (!is_string($key) || !isset($catalogue[$key])
            || !in_array($role, $catalogue[$key][1] ?? $roles, true)) {
            throw new InvalidArgumentException('Asset is unavailable for this dashboard.');
        }
        $selected[$key] = true;
    }
    foreach (['charts-js' => 'chart-library', 'calendar-js' => 'calendar-library'] as $key => $dependency) {
        if (isset($selected[$key])) {
            $selected[$dependency] = true;
        }
    }

    $tags = [];
    foreach (array_intersect_key($catalogue, $selected) as $asset) {
        $url = $asset[0];
        $defer = ($asset[2] ?? false) ? '' : ' defer';
        $escapedUrl = htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $tags[$url] = str_ends_with($url, '.css')
            ? '<link rel="stylesheet" href="' . $escapedUrl . '">'
            : '<script' . $defer . ' src="' . $escapedUrl . '"></script>';
    }

    return implode("\n", $tags);
}
