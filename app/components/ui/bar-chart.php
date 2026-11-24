<?php

require_once __DIR__ . '/chart-assets.php';
require_once __DIR__ . '/cartesian-chart.php';

/**
 * Render grouped or stacked bars. Axis labels are physical X/Y titles.
 * A dataset can opt in to a secondary value axis for a different unit.
 */
function renderBarChart(array $options = []): string
{
    $labels = array_map(static fn($label): string => is_scalar($label) ? (string) $label : '',
        array_values((array) ($options['labels'] ?? [])));
    $palette = ['#2563EB', '#047857', '#DC2626', '#B45309', '#7E22CE'];
    $datasets = [];
    $hasData = false;

    foreach ((array) ($options['datasets'] ?? []) as $series) {
        if (!is_array($series)) {
            continue;
        }
        $data = array_values((array) ($series['data'] ?? []));
        $values = [];
        foreach ($labels as $index => $label) {
            $value = $data[$index] ?? null;
            $value = is_numeric($value) && is_finite((float) $value) ? (float) $value : null;
            $values[] = $value;
            $hasData = $hasData || $value !== null;
        }
        $color = $series['color'] ?? null;
        $thickness = $series['barThickness'] ?? $options['barThickness'] ?? null;
        $radius = $series['borderRadius'] ?? $options['borderRadius'] ?? 6;
        $datasets[] = [
            'label' => is_string($series['label'] ?? null) ? $series['label'] : 'Series ' . (count($datasets) + 1),
            'data' => $values,
            'color' => is_string($color) && preg_match('/\A#(?:[0-9a-f]{3}|[0-9a-f]{6})\z/i', $color)
                ? $color : $palette[count($datasets) % count($palette)],
            'barThickness' => is_int($thickness) && $thickness > 0 ? $thickness : null,
            'borderRadius' => is_int($radius) ? max(0, $radius) : 6,
            'secondary' => ($series['axis'] ?? '') === 'secondary',
        ];
    }

    $config = [
        'type' => 'bar', 'labels' => $labels, 'datasets' => $datasets,
        'horizontal' => ($options['orientation'] ?? '') === 'horizontal',
        'stacked' => ($options['stacked'] ?? false) === true,
        'legend' => ($options['legend'] ?? true) === true,
        'tooltips' => ($options['tooltips'] ?? true) === true,
    ];
    foreach (['xLabel', 'yLabel', 'secondaryLabel', 'valuePrefix'] as $key) {
        $config[$key] = is_string($options[$key] ?? null) ? $options[$key] : '';
    }

    return renderCartesianChart($config, $options + ['title' => 'Distribution'], $hasData);
}
