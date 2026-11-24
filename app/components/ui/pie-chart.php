<?php

require_once __DIR__ . '/chart-assets.php';

/** Keep existing callers on the shared Chart.js loader. */
function renderPieChartAssets(string $assetBase = 'assets'): string
{
    return renderChartAssets($assetBase);
}

/**
 * Render a responsive chart from parallel labels, data and optional hex colors.
 * Width is a maximum in pixels. Height and diameter control plot and ring size.
 * Legend, tooltips and percentages are enabled by default.
 */
function renderPieChart(array $options = []): string
{
    $escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $title = is_string($options['title'] ?? null) ? $options['title'] : 'Distribution';
    $description = is_string($options['description'] ?? null) ? $options['description'] : '';
    $labels = array_values((array) ($options['labels'] ?? []));
    $palette = array_values((array) ($options['colors'] ?? []));
    $defaults = ['#DC2626', '#047857', '#2563EB', '#A16207', '#C2410C', '#7E22CE', '#0369A1'];
    $values = [];
    $names = [];
    $colors = [];
    foreach (array_values((array) ($options['data'] ?? [])) as $index => $value) {
        $number = is_numeric($value) ? (float) $value : 0;
        $values[] = is_finite($number) && $number > 0 ? $number : 0;
        $names[] = is_string($labels[$index] ?? null) ? $labels[$index] : 'Category ' . ($index + 1);
        $color = $palette[$index] ?? '';
        $colors[] = is_string($color) && preg_match('/\A#(?:[0-9a-f]{3}|[0-9a-f]{6})\z/i', $color)
            ? $color : $defaults[$index % count($defaults)];
    }
    $total = array_sum($values);
    $hasData = $total > 0 && is_finite($total);
    $width = is_int($options['width'] ?? null) ? max(160, $options['width']) . 'px' : '100%';
    $height = is_int($options['height'] ?? null) ? max(120, $options['height']) : 400;
    $diameter = is_int($options['diameter'] ?? null) ? max(40, $options['diameter']) : 224;
    $config = [
        'type' => ($options['type'] ?? '') === 'pie' ? 'pie' : 'doughnut',
        'labels' => $names, 'data' => $values, 'colors' => $colors,
        'tooltips' => ($options['tooltips'] ?? true) === true,
        'percentages' => ($options['percentages'] ?? true) === true,
        'diameter' => $diameter, 'total' => $total,
    ];
    $summary = [];
    foreach ($values as $index => $value) {
        $summary[] = $names[$index] . ': ' . $value;
    }

    ob_start();
    ?>
    <figure class="ui-chart" style="--chart-width:<?= $width ?>;--chart-height:<?= $height ?>px" data-ui-chart>
        <figcaption class="ui-chart__heading">
            <div>
                <strong><?= $escape($title) ?></strong>
                <?php if ($description !== ''): ?><p><?= $escape($description) ?></p><?php endif; ?>
            </div>
            <div class="ui-chart__total"><span>Total</span><strong><?= $escape(is_finite($total) ? (string) $total : 'Unavailable') ?></strong></div>
        </figcaption>
        <?php if ($hasData): ?>
            <div class="ui-chart__plot">
                <canvas role="img" aria-label="<?= $escape($title . '. ' . implode(', ', $summary)) ?>"></canvas>
                <p class="ui-chart__notice" data-chart-notice hidden>Chart preview unavailable.</p>
                <noscript><p class="ui-chart__notice">Chart preview requires JavaScript.</p></noscript>
            </div>
            <!-- Encode script delimiters and preserve accessible values outside canvas tooltips. -->
            <script type="application/json" data-chart-options><?= json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) ?></script>
        <?php else: ?>
            <p class="ui-chart__empty"><?= is_finite($total) ? 'No chart data.' : 'Chart total is out of range.' ?></p>
        <?php endif; ?>
        <?php if ($names && ($options['legend'] ?? true) === true): ?>
            <ul class="ui-chart__legend" aria-label="Chart legend">
                <?php foreach ($names as $index => $name): ?>
                    <li title="<?= $escape($summary[$index]) ?>"><span style="background-color:<?= $colors[$index] ?>" aria-hidden="true"></span><?= $escape($name) ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </figure>
    <?php
    return ob_get_clean();
}
