<?php

// Reference pages are excluded from component counts.
return [
    'overview' => ['name' => 'Overview', 'icon' => 'layout-grid', 'view' => 'overview.php'],
    'theme' => ['name' => 'Theme', 'icon' => 'palette', 'view' => 'theme.php',
        'description' => 'Healthcare blue, semantic colours, typography, spacing and surface tokens.'],
    'typography' => ['name' => 'Typography', 'icon' => 'type', 'view' => 'typography.php',
        'description' => 'Inter, responsive headings and text styles used across the application.'],
    'buttons' => ['name' => 'Buttons', 'icon' => 'mouse-pointer-2', 'view' => 'buttons.php', 'group' => 'Shared UI',
        'properties' => ['variant' => 'default, primary, secondary, ghost, danger, success, outline (default: default)', 'size' => 'small, medium, large, xl (default: medium)', 'loading / disabled' => 'Boolean state flags (default: false)'],
        'description' => 'Actions with consistent variants, spacing and feedback states.', 'file' => 'app/components/ui/button.php',
        'code' => "echo renderButton(['text' => 'Book appointment', 'variant' => 'primary', 'size' => 'medium']);"],
    'cards' => ['name' => 'Cards', 'icon' => 'panels-top-left', 'view' => 'cards.php', 'group' => 'Shared UI',
        'properties' => ['variant' => 'default, gradient, minimal (default: default)', 'padding' => 'none, small, medium, large (default: large)', 'shadow' => 'none, md, lg, xl, 2xl (default: xl)'],
        'description' => 'Flexible containers for grouping related information and actions.', 'file' => 'app/components/ui/card.php',
        'code' => "echo renderCard(['variant' => 'default', 'padding' => 'medium', 'content' => '<p>Clinic information</p>']);"],
    'stat-cards' => ['name' => 'Stat Cards', 'icon' => 'chart-no-axes-column', 'view' => 'stat-cards.php', 'group' => 'Shared UI',
        'properties' => ['value' => 'Displayed metric (default: 0)', 'trend' => 'Optional numeric trend (default: null)', 'icon' => 'Supported Lucide icon name (default: activity)'],
        'description' => 'Display key metrics with icons, descriptions and optional trends.', 'file' => 'app/components/ui/stat-card.php',
        'code' => "echo renderStatCard(['label' => 'Appointments', 'value' => 24, 'icon' => 'calendar', 'trend' => 5]);"],
    'badges' => ['name' => 'Badges', 'icon' => 'tag', 'view' => 'badges.php', 'group' => 'Shared UI',
        'properties' => ['variant' => 'soft, solid, outline (default: soft)', 'size' => 'small, medium, large (default: medium)', 'rounded' => 'small, medium, full (default: full)'],
        'description' => 'Compact labels for statuses and semantic categories.', 'file' => 'app/components/ui/badge.php',
        'code' => "echo renderBadge(['status' => 'confirmed', 'icon' => 'circle-check', 'dot' => true]);"],
    'tables' => ['name' => 'Tables', 'icon' => 'table-2', 'view' => 'tables.php', 'group' => 'Shared UI',
        'properties' => ['mode' => 'client or server (default: client)', 'selectable' => 'Show row selection (default: false)', 'pagination.enabled' => 'Show pagination controls (default: false)'],
        'description' => 'Structured records with optional sorting, filtering, pagination and selection.', 'file' => 'app/components/ui/table.php',
        'code' => <<<'PHP'
echo renderTable([
    'columns' => [
        ['key' => 'name', 'label' => 'Name', 'sortable' => true],
        ['key' => 'status', 'label' => 'Status', 'type' => 'badge'],
    ],
    'rows' => [['id' => 'demo-1', 'name' => 'Demo Patient', 'status' => 'confirmed']],
    'searchable' => true,
]);
PHP
    ],
    'calendar' => ['name' => 'Calendar', 'icon' => 'calendar-days', 'view' => 'calendar.php', 'group' => 'Shared UI',
        'description' => 'Responsive appointment and availability views using FullCalendar Standard.',
        'file' => 'app/components/ui/calendar.php',
        'properties' => [
            'title / events' => 'Calendar accessible label and caller-provided event array. Event fields: id, title, start, end, status, backgroundColor, textColor, allDay, info.',
            'views / initialView / mobileView' => 'Allowed views: dayGridMonth, timeGridWeek, timeGridDay, listWeek. Defaults: Month desktop, List below 540px of available space.',
            'initialDate / height / timeZone' => 'ISO date (default: today), auto or positive pixel height, and local or UTC time.',
            'businessHours' => 'Boolean, day-and-time rules or an array of rules. Hours highlight the working schedule.',
            'navigation / todayButton / viewSwitcher' => 'Toolbar switches (default: true).',
            'interactive / selectable' => 'Enable date selection. Interactive mode defaults to false. Selectable defaults to true within interactive mode.',
            'eventClickable / draggable / resizable' => 'Clicks are enabled by default. Drag and resize default to false and require interactive mode.',
        ],
        'code' => <<<'PHP'
require_once __DIR__ . '/../../app/components/ui/calendar.php';

echo renderCalendarAssets('../assets');
echo renderCalendar([
    'title' => 'Clinic appointments',
    'initialDate' => '2026-11-24',
    'initialView' => 'timeGridWeek',
    'mobileView' => 'listWeek',
    'interactive' => true,
    'businessHours' => true,
    'events' => [
        ['id' => 'demo-1', 'title' => 'Consultation', 'start' => '2026-11-24T09:00',
         'end' => '2026-11-24T10:00', 'status' => 'confirmed'],
    ],
]);
PHP
    ],
    'pie-chart' => ['name' => 'Pie Chart', 'icon' => 'chart-pie', 'view' => 'pie-chart.php', 'group' => 'Shared UI',
        'description' => 'Pie and doughnut charts for category distributions.',
        'file' => 'app/components/ui/pie-chart.php',
        'properties' => [
            'type' => 'doughnut (default) or pie.',
            'title / description' => 'Optional heading and supporting text.',
            'labels / data / colors' => 'Parallel arrays of labels, non-negative values, and optional hex colours.',
            'width / height / diameter' => 'Maximum card width, plot height, and maximum chart diameter in pixels.',
            'legend / tooltips / percentages' => 'Boolean display options (enabled by default).',
        ],
        'code' => "echo renderPieChart(['type' => 'doughnut', 'title' => 'Booking Status', 'labels' => ['Confirmed', 'Cancelled'], 'data' => [8, 2]]);"],
    'line-chart' => ['name' => 'Line Chart', 'icon' => 'chart-line', 'view' => 'line-chart.php', 'group' => 'Shared UI',
        'description' => 'Compare trends across multiple datasets.',
        'file' => 'app/components/ui/line-chart.php',
        'properties' => [
            'labels / datasets' => 'Category labels and series with label, data and optional six-digit hex color. Null creates a gap.',
            'smooth / fill / points' => 'Boolean chart defaults or per-series overrides.',
            'xLabel / yLabel / legend / tooltips' => 'Optional axis titles and display controls.',
            'width / height' => 'Maximum card width and plot height in pixels.',
        ],
        'code' => "echo renderLineChart(['title' => 'Visits', 'labels' => ['October', 'November'], 'datasets' => [['label' => 'Visits', 'data' => [14, 20]]]]);"],
    'bar-chart' => ['name' => 'Bar Chart', 'icon' => 'chart-column', 'view' => 'bar-chart.php', 'group' => 'Shared UI',
        'description' => 'Compare categories with grouped or stacked bars.',
        'file' => 'app/components/ui/bar-chart.php',
        'properties' => [
            'labels / datasets' => 'Category labels and series with label, data and optional hex color.',
            'orientation / stacked' => 'Vertical or horizontal bars. Grouped by default.',
            'barThickness / borderRadius' => 'Maximum bar width and corner radius in pixels, with per-series overrides.',
            'xLabel / yLabel / secondaryLabel / valuePrefix' => 'Axis titles and primary value prefix. Set a series axis to secondary for different units.',
            'legend / tooltips / width / height' => 'Display options and card dimensions.',
        ],
        'code' => "echo renderBarChart(['title' => 'Clinic visits', 'labels' => ['October', 'November'], 'datasets' => [['label' => 'Visits', 'data' => [14, 20]]]]);"],
    'layouts' => ['name' => 'Shared Layouts', 'icon' => 'panels-top-left', 'view' => 'layouts.php', 'group' => 'Dashboard layout',
        'properties' => ['role' => 'admin, doctor, patient, receptionist (default: patient)', 'content' => 'Trusted page markup', 'footer' => 'Optional trusted footer markup'],
        'description' => 'A shared shell for Admin, Doctor, Patient and Receptionist pages.', 'file' => 'app/components/layout/dashboard-layout.php',
        'code' => "echo renderDashboardLayout(['role' => 'doctor', 'pageTitle' => 'Schedule', 'content' => '<p>Example schedule</p>']);"],
    'sidebar' => ['name' => 'Sidebar', 'icon' => 'panel-left', 'view' => 'sidebar.php', 'group' => 'Dashboard layout',
        'properties' => ['navigation' => 'Navigation items and optional groups', 'activePage' => 'Active navigation identifier', 'showSidebarUser' => 'Show the user summary (default: false)'],
        'description' => 'Grouped navigation with active links, desktop collapse and a mobile drawer.', 'file' => 'app/components/layout/sidebar.php',
        'code' => <<<'PHP'
echo renderDashboardLayout([
    'role' => 'doctor',
    'navigation' => [
        ['label' => 'Clinic', 'children' => [
            ['id' => 'overview', 'label' => 'Overview', 'icon' => 'layout-grid', 'url' => '?page=overview'],
        ]],
    ],
    'activePage' => 'overview',
]);
PHP
    ],
    'topbar' => ['name' => 'Topbar', 'icon' => 'panel-top', 'view' => 'topbar.php', 'group' => 'Dashboard layout',
        'properties' => ['breadcrumbs' => 'Optional array of labels and URLs', 'profileMenu' => 'Enable profile links when configured (default: true)', 'notifications' => 'Show the notification placeholder (default: false)'],
        'description' => 'Page title, breadcrumbs, sidebar toggle and optional user actions.', 'file' => 'app/components/layout/topbar.php',
        'code' => <<<'PHP'
echo renderDashboardLayout([
    'role' => 'doctor',
    'pageTitle' => 'Schedule',
    'breadcrumbs' => [['label' => 'Overview', 'url' => '?page=overview'], ['label' => 'Schedule']],
    'profileMenu' => false,
    'notifications' => false,
]);
PHP
    ],
];
