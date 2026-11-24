<?php

/** Render the shared chart card and accessible data table for charts with axes. */
function renderCartesianChart(array $config, array $options, bool $hasData): string
{
    $escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $title = is_string($options['title'] ?? null) ? $options['title'] : 'Trend';
    $description = is_string($options['description'] ?? null) ? $options['description'] : '';
    $labels = $config['labels'];
    $datasets = $config['datasets'];
    $categoryLabel = !empty($config['horizontal']) ? $config['yLabel'] : $config['xLabel'];
    $width = is_int($options['width'] ?? null) ? max(160, $options['width']) . 'px' : '100%';
    $height = is_int($options['height'] ?? null) ? max(160, $options['height']) : 360;
    ob_start();
    ?>
    <figure class="ui-chart" style="--chart-width:<?= $width ?>;--chart-height:<?= $height ?>px" data-ui-chart>
        <figcaption class="ui-chart__heading">
            <div>
                <strong><?= $escape($title) ?></strong>
                <?php if ($description !== ''): ?><p><?= $escape($description) ?></p><?php endif; ?>
            </div>
        </figcaption>
        <?php if ($hasData): ?>
            <div class="ui-chart__plot">
                <canvas role="img" aria-label="<?= $escape($title) ?>"></canvas>
                <p class="ui-chart__notice" data-chart-notice hidden>Chart preview unavailable.</p>
                <noscript><p class="ui-chart__notice">Chart preview requires JavaScript.</p></noscript>
            </div>
            <details class="ui-chart__data">
                <summary>Chart data</summary>
                <div class="ui-chart__data-scroll">
                    <table>
                        <thead><tr><th scope="col"><?= $escape($categoryLabel ?: 'Category') ?></th>
                            <?php foreach ($datasets as $series): ?><th scope="col"><?= $escape($series['label']) ?></th><?php endforeach; ?>
                        </tr></thead>
                        <tbody>
                            <?php foreach ($labels as $index => $label): ?>
                                <tr><th scope="row"><?= $escape($label) ?></th>
                                    <?php foreach ($datasets as $series): ?><td><?= $escape((string) ($series['data'][$index] ?? '—')) ?></td><?php endforeach; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </details>
            <!-- Encode the data separately from the script that initializes the canvas. -->
            <script type="application/json" data-chart-options><?= json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) ?></script>
        <?php else: ?>
            <p class="ui-chart__empty">No chart data.</p>
        <?php endif; ?>
    </figure>
    <?php
    return ob_get_clean();
}
