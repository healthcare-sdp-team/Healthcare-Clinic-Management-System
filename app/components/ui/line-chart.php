<?php

require_once __DIR__ . '/chart-assets.php';
require_once __DIR__ . '/cartesian-chart.php';

/**
 * Render a line chart with category labels and independently styled datasets.
 * Null values leave a gap. Each dataset can override smooth, fill and points.
 */
function renderLineChart(array $options = []): string
{
    $labels = array_map(static fn($label): string => is_scalar($label) ? (string) $label : '', array_values((array) ($options['labels'] ?? [])));
    $datasets = [];
    $hasData = false;
    $palette = ['#2563EB', '#047857', '#7E22CE', '#C2410C', '#0369A1'];
    foreach ((array) ($options['datasets'] ?? []) as $dataset) {
        if (!is_array($dataset)) {
            continue;
        }
        $source = array_values((array) ($dataset['data'] ?? []));
        $values = [];
        foreach ($labels as $index => $label) {
            $value = $source[$index] ?? null;
            $value = is_numeric($value) && is_finite((float) $value) ? (float) $value : null;
            $values[] = $value;
            $hasData = $hasData || $value !== null;
        }
        $color = $dataset['color'] ?? null;
        $datasets[] = [
            'label' => is_string($dataset['label'] ?? null) ? $dataset['label'] : 'Series ' . (count($datasets) + 1),
            'data' => $values,
            'color' => is_string($color) && preg_match('/\A#[0-9a-f]{6}\z/i', $color) ? $color : $palette[count($datasets) % count($palette)],
            'smooth' => ($dataset['smooth'] ?? $options['smooth'] ?? true) === true,
            'fill' => ($dataset['fill'] ?? $options['fill'] ?? false) === true,
            'points' => ($dataset['points'] ?? $options['points'] ?? true) === true,
        ];
    }

    $config = [
        'type' => 'line', 'labels' => $labels, 'datasets' => $datasets,
        'legend' => ($options['legend'] ?? true) === true,
        'tooltips' => ($options['tooltips'] ?? true) === true,
        'xLabel' => is_string($options['xLabel'] ?? null) ? $options['xLabel'] : '',
        'yLabel' => is_string($options['yLabel'] ?? null) ? $options['yLabel'] : '',
    ];
    return renderCartesianChart($config, $options, $hasData);
}
