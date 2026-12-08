<?php

declare(strict_types=1);

// Clinic reports on screen; the same figures export as PDF from /receptionist/report-export.php.

require_once __DIR__ . '/shell.php';
require_once __DIR__ . '/../../components/ui/stat-card.php';
require_once __DIR__ . '/../../components/ui/bar-chart.php';
require_once __DIR__ . '/../../services/receptionist-report-pdf.php';

receptionPage('reports', 'Reports', static function (): void {
    [$from, $to] = receptionReportRange($_GET);
    $data = receptionReport($from, $to);
    $by = (array) $data['by_status'];
    $daily = (array) $data['daily'];

    ob_start();
    ?>
    <form class="av-card av-toolbar" method="get" action="/receptionist/reports.php">
        <label>From <input type="date" name="from" value="<?= rcE($from) ?>" required></label>
        <label>To <input type="date" name="to" value="<?= rcE($to) ?>" required></label>
        <?= availabilityButton('Run report', 'secondary') ?>
        <a class="ui-btn ui-btn--primary ui-btn--medium" href="/receptionist/report-export.php?<?= rcE(http_build_query(['from' => $from, 'to' => $to])) ?>">Export PDF</a>
    </form>
    <div class="av-stats rc-stats">
        <?= renderStatCard(['label' => 'Appointments', 'value' => (string) (int) $data['total'], 'icon' => 'calendar-days', 'color' => 'blue']) ?>
        <?= renderStatCard(['label' => 'Completed', 'value' => (string) (int) ($by['completed'] ?? 0), 'icon' => 'user-round-check', 'color' => 'green']) ?>
        <?= renderStatCard(['label' => 'Cancelled', 'value' => (string) (int) ($by['cancelled'] ?? 0), 'icon' => 'calendar-x', 'color' => 'red']) ?>
        <?= renderStatCard(['label' => 'No-show', 'value' => (string) (int) ($by['no_show'] ?? 0), 'icon' => 'clock', 'color' => 'orange']) ?>
        <?= renderStatCard(['label' => 'Upcoming (pending or confirmed)', 'value' => (string) ((int) ($by['pending'] ?? 0) + (int) ($by['confirmed'] ?? 0)), 'icon' => 'calendar-check', 'color' => 'purple']) ?>
        <?= renderStatCard(['label' => 'Distinct patients', 'value' => (string) (int) $data['patients'], 'icon' => 'users', 'color' => 'cyan']) ?>
    </div>
    <?= renderBarChart(['title' => 'Appointments per day', 'height' => 280, 'stacked' => true,
        'labels' => array_map(static fn($d) => availabilityDate($d['day'])->format('j M'), $daily),
        'datasets' => [
            ['label' => 'Completed', 'color' => '#047857', 'data' => array_column($daily, 'completed')],
            ['label' => 'Cancelled', 'color' => '#DC2626', 'data' => array_column($daily, 'cancelled')],
            ['label' => 'No-show', 'color' => '#B45309', 'data' => array_column($daily, 'no_show')],
            ['label' => 'Other (upcoming or in progress)', 'color' => '#2563EB',
                'data' => array_map(static fn($d) => (int) $d['total'] - (int) $d['completed'] - (int) $d['cancelled'] - (int) $d['no_show'], $daily)],
        ]]) ?>
    <?= renderBarChart(['title' => 'Cancellations by who cancelled', 'orientation' => 'horizontal', 'legend' => false, 'height' => 220,
        'labels' => array_map(static fn($k) => RECEPTION_ACTORS[$k] ?? $k, array_keys((array) $data['cancelled_by'])),
        'datasets' => [['label' => 'Cancellations', 'color' => '#7E22CE', 'data' => array_values((array) $data['cancelled_by'])]]]) ?>
    <?= renderTable(['id' => 'rc-services', 'mode' => 'client', 'title' => 'Service demand', 'sortable' => true, 'rows' => (array) $data['services'],
        'columns' => [['key' => 'name', 'label' => 'Service', 'sortable' => true], ['key' => 'total', 'label' => 'Appointments', 'type' => 'number', 'sortable' => true],
            ['key' => 'completed', 'label' => 'Completed', 'type' => 'number', 'sortable' => true], ['key' => 'cancelled', 'label' => 'Cancelled', 'type' => 'number', 'sortable' => true]],
        'emptyState' => ['title' => 'No appointments', 'description' => 'No bookings in this date range.']]) ?>
    <?= renderTable(['id' => 'rc-workload', 'mode' => 'client', 'title' => 'Doctor workload', 'sortable' => true, 'rows' => (array) $data['doctors'],
        'columns' => [['key' => 'name', 'label' => 'Doctor', 'sortable' => true], ['key' => 'total', 'label' => 'Appointments', 'type' => 'number', 'sortable' => true],
            ['key' => 'completed', 'label' => 'Completed', 'type' => 'number', 'sortable' => true], ['key' => 'no_show', 'label' => 'No-show', 'type' => 'number', 'sortable' => true],
            ['key' => 'cancelled', 'label' => 'Cancelled', 'type' => 'number', 'sortable' => true]],
        'emptyState' => ['title' => 'No appointments', 'description' => 'No bookings in this date range.']]) ?>
    <p class="rc-muted">Based on appointment date (clinic time) and each appointment's current status.</p>
    <?php
    renderReceptionistPage('reports', 'Reports', (string) $data['clinic'], (string) ob_get_clean(), ['charts-js']);
});
