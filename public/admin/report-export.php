<?php

declare(strict_types=1);

// PDF export endpoint: same authentication, validation and report service as the HTML page.
require_once __DIR__ . '/../../app/middleware/auth-guard.php';

requireAccount('admin');

function reportExportFail(int $status, string $message): never
{
    http_response_code($status);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: private, no-store');
    echo '<!doctype html><meta charset="utf-8"><title>Export unavailable</title><p>'
        . htmlspecialchars($message, ENT_QUOTES, 'UTF-8')
        . '</p><p><a href="/admin/reports.php">Back to Operational Insights</a></p>';
    exit;
}

try {
    require_once __DIR__ . '/../../app/services/admin-report-pdf.php';
    $filters = adminReportFilters($_GET);
    $pdf = adminReportBuildPdf($filters);
} catch (InvalidArgumentException | LengthException $exception) {
    reportExportFail(422, $exception->getMessage());
} catch (SupabaseException) {
    reportExportFail(502, 'The report could not be generated because the data query failed. Nothing was exported.');
} catch (Throwable $exception) {
    error_log('Report export failed: ' . $exception::class);
    reportExportFail(500, $exception instanceof RuntimeException ? $exception->getMessage() : 'The PDF could not be generated.');
}

$name = adminReportFileName($filters);
header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . $name . '"; filename*=UTF-8\'\'' . rawurlencode($name));
header('Content-Length: ' . strlen($pdf));
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
echo $pdf;
