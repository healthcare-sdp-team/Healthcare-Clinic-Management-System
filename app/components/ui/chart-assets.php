<?php

require_once __DIR__ . '/../layout/assets.php';

/** Return the deferred chart assets once for the current page. */
function renderChartAssets(string $assetBase = 'assets'): string
{
    static $loaded = false;
    if ($loaded) {
        return '';
    }
    $loaded = true;
    $source = htmlspecialchars(rtrim($assetBase, '/') . '/js/charts.js', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    return '<script defer src="' . DASHBOARD_CHART_LIBRARY . '"></script>'
        . '<script defer src="' . $source . '"></script>';
}
