<?php

declare(strict_types=1);

// Clinic report PDF: same role check, clinic scoping and figures as the on-screen report.
// Buffer from the start: an included shared file emits a stray newline that would precede %PDF.
ob_start();
require_once __DIR__ . '/../../app/middleware/auth-guard.php';
require_once __DIR__ . '/../../app/views/receptionist/shell.php';

receptionGuard();

function receptionExportFail(int $status, string $message): never
{
    ob_end_clean();
    http_response_code($status);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><meta charset="utf-8"><title>Export unavailable</title><p>' . rcE($message)
        . '</p><p><a href="/receptionist/reports.php">Back to reports</a></p>';
    exit;
}

try {
    require_once __DIR__ . '/../../app/services/receptionist-report-pdf.php';
    [$from, $to] = receptionReportRange($_GET);
    $pdf = receptionReportPdf(receptionReport($from, $to), $from, $to);
} catch (ReceptionActionError | ReceptionUnavailable $error) {
    receptionExportFail(422, $error->getMessage());
} catch (Throwable $error) {
    error_log('[reception] report export failed: ' . $error::class);
    receptionExportFail(500, 'The PDF could not be generated. Nothing was exported.');
}

ob_end_clean();
$name = 'clinic-report-' . $from . '-to-' . $to . '.pdf';
header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . $name . '"');
header('Content-Length: ' . strlen($pdf));
header('X-Content-Type-Options: nosniff');
echo $pdf;
