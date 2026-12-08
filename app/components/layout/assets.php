<?php

declare(strict_types=1);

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
        'patient-css' => ['/assets/css/patient.css', ['patient']],
        'doctor-dashboard-css' => ['/assets/css/doctor-dashboard.css', ['doctor']],
        'doctor-profile-css' => ['/assets/css/doctor-profile.css', ['doctor']],
        'admin-dashboard-css' => ['/assets/css/admin_dashboard.css', ['admin']],
        'feedback-css' => ['/assets/css/patient-feedback.css', ['patient', 'admin']],
        'icons' => ['https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js'],
        'layout-js' => ['/assets/js/layout.js'],
        'button-js' => ['/assets/js/button.js'],
        'table-js' => ['/assets/js/table.js'],
        'feedback-js' => ['/assets/js/patient-feedback.js', ['patient', 'admin']],
        'doctor-profile-js' => ['/assets/js/doctor-profile.js', ['doctor']],
    ];

    $selected = array_fill_keys(['theme', 'components', 'layout-css', 'icons', 'layout-js'], true);
    foreach ($keys as $key) {
        if (!is_string($key) || !isset($catalogue[$key])
            || !in_array($role, $catalogue[$key][1] ?? $roles, true)) {
            throw new InvalidArgumentException('Asset is unavailable for this dashboard.');
        }
        $selected[$key] = true;
    }

    $tags = [];
    foreach (array_intersect_key($catalogue, $selected) as [$url]) {
        $escapedUrl = htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $tags[$url] = str_ends_with($url, '.css')
            ? '<link rel="stylesheet" href="' . $escapedUrl . '">'
            : '<script defer src="' . $escapedUrl . '"></script>';
    }

    return implode("\n", $tags);
}
