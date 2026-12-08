<?php

declare(strict_types=1);

$checks = 0;
function check(bool $condition, string $label): void
{
    global $checks;
    if (!$condition) {
        throw new RuntimeException($label);
    }
    ++$checks;
    echo "PASS {$label}\n";
}

$components = __DIR__ . '/../app/components';
foreach (['layout/dashboard-layout.php', 'ui/stat-card.php', 'ui/card.php',
    'ui/button.php', 'ui/badge.php', 'ui/table.php'] as $file) {
    ob_start();
    require_once $components . '/' . $file;
    check(ob_get_clean() === '', "silent import of {$file}");
}

$assets = renderDashboardAssets('patient', ['table-js', 'patient-css', 'theme', 'table-js']);
check(substr_count($assets, '/assets/js/table.js') === 1, 'duplicate registration emits once');
check($assets === renderDashboardAssets('patient', ['patient-css', 'table-js']), 'asset order is independent of input order');
check(strpos($assets, '/assets/css/theme.css') < strpos($assets, '/assets/css/layout.css')
    && strpos($assets, '/assets/css/layout.css') < strpos($assets, '/assets/css/patient.css'), 'shared styles precede role styles');
check(strpos($assets, 'lucide.min.js') < strpos($assets, '/assets/js/layout.js')
    && strpos($assets, '/assets/js/layout.js') < strpos($assets, '/assets/js/table.js'), 'scripts follow prerequisite order');
check(substr_count(renderDashboardAssets('doctor', ['doctor-profile-js', 'doctor-profile-js']),
    '/assets/js/doctor-profile.js') === 1, 'Doctor profile asset key emits once');
$calendar = renderDashboardAssets('doctor', ['calendar-js', 'doctor-appointments-js', 'calendar-js']);
check(substr_count($calendar, '/assets/js/calendar.js') === 1
    && strpos($calendar, '/assets/js/doctor-appointments.js') < strpos($calendar, 'fullcalendar@')
    && strpos($calendar, 'fullcalendar@') < strpos($calendar, '/assets/js/calendar.js'),
    'workspace events and calendar dependency load before calendar boot');
foreach ([['doctor', 'patient-css'], ['patient', 'doctor-profile-js'], ['admin', '/assets/js/table.js'],
    ['receptionist', 'unknown'], ['unsupported', 'theme']] as [$role, $key]) {
    $rejected = false;
    try {
        renderDashboardAssets($role, [$key]);
    } catch (InvalidArgumentException) {
        $rejected = true;
    }
    check($rejected, "{$role} rejects {$key}");
}

foreach (['patient', 'doctor', 'admin', 'receptionist'] as $role) {
    $content = renderStatCard(['label' => '<b>First</b>', 'href' => 'javascript:alert(1)'])
        . renderStatCard(['label' => 'Second', 'href' => '/fixture']);
    $shell = renderDashboardLayout(['role' => $role, 'pageTitle' => '<Fixture>', 'content' => $content]);
    $document = renderDashboardDocument($role, '<Fixture>', $shell);
    check(substr_count($document, '<!DOCTYPE html>') === 1
        && substr_count($document, '<main ') === 1
        && str_contains($document, '<title>&lt;Fixture&gt;</title>'), "{$role} uses the shared document and shell");
    check(substr_count($document, 'ui-stat-card__layout') === 2
        && str_contains($document, '&lt;b&gt;First&lt;/b&gt;')
        && !str_contains($document, 'javascript:alert')
        && str_contains($document, 'href="/fixture"'), "{$role} renders multiple cards with escaped text and validated links");
}

echo "{$checks} checks passed\n";
