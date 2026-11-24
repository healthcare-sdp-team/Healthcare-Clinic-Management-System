<?php

/** Return the deferred chart assets once for the current page. */
function renderChartAssets(string $assetBase = 'assets'): string
{
    static $loaded = false;
    if ($loaded) {
        return '';
    }
    $loaded = true;
    $source = htmlspecialchars(rtrim($assetBase, '/') . '/js/charts.js', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    return '<script defer src="https://cdn.jsdelivr.net/npm/chart.js@4.5.1/dist/chart.umd.min.js"></script>'
        . '<script defer src="' . $source . '"></script>';
}
