<?php

declare(strict_types=1);

// Clinic report PDF. Reuses the admin module's FPDF layout class (AdminReportPdf) unchanged.
// Contains counts and service/doctor names only: no patient names or medical details.

require_once __DIR__ . '/receptionist-service.php';
require_once __DIR__ . '/admin-report-pdf.php';

const RECEPTION_ACTORS = ['patient' => 'Patient', 'doctor' => 'Doctor', 'receptionist' => 'Reception', 'admin' => 'Administrator', 'unknown' => 'Not recorded'];

/** Validated report range, at most 366 days; defaults to the last 30 days. @return array{0:string,1:string} */
function receptionReportRange(array $input): array
{
    $today = receptionToday();
    $from = receptionDateOr($input, 'from', $today->modify('-29 days')->format('Y-m-d'));
    $to = receptionDateOr($input, 'to', $today->format('Y-m-d'));
    if ($from > $to || (new DateTimeImmutable($from))->diff(new DateTimeImmutable($to))->days > 365) {
        throw new ReceptionActionError('Choose a start date on or before the end date, at most 366 days apart.');
    }
    return [$from, $to];
}

function receptionReport(string $from, string $to): array
{
    return (array) receptionRpc('reception_report', ['p_from' => $from, 'p_to' => $to]);
}

function receptionReportPdf(array $data, string $from, string $to): string
{
    $generated = (new DateTimeImmutable('now', new DateTimeZone('Asia/Colombo')))->format('j M Y, H:i');
    $range = availabilityDate($from)->format('j M Y') . ' – ' . availabilityDate($to)->format('j M Y');
    $pdf = new AdminReportPdf('P', 'Clinic report', $generated);
    $pdf->AddPage();
    $pdf->heading((string) $data['clinic'] . ' – clinic report', $range . ' (appointment date, clinic time)');

    $by = (array) $data['by_status'];
    $pdf->section('Summary');
    $cards = [['Appointments', number_format((int) $data['total'])], ['Distinct patients', number_format((int) $data['patients'])]];
    foreach (RECEPTION_STATUSES as $key => $label) {
        $cards[] = [$label, number_format((int) ($by[$key] ?? 0))];
    }
    $pdf->metrics($cards);

    $daily = (array) $data['daily'];
    if ($daily) {
        $pdf->columns('Appointments per day', array_map(static fn($d) => availabilityDate($d['day'])->format('j M'), $daily),
            array_map(static fn($d) => (int) $d['total'], $daily));
    }

    $cancelled = (array) $data['cancelled_by'];
    if ($cancelled) {
        $pdf->hbar('Cancellations by who cancelled', array_map(static fn($k) => RECEPTION_ACTORS[$k] ?? $k, array_keys($cancelled)), array_values(array_map('intval', $cancelled)));
    }

    $pdf->section('Service demand');
    $pdf->table([['Service', .55, 'L'], ['Appointments', .15, 'R'], ['Completed', .15, 'R'], ['Cancelled', .15, 'R']],
        array_map(static fn($s) => [(string) $s['name'], (string) $s['total'], (string) $s['completed'], (string) $s['cancelled']], (array) $data['services']));

    $pdf->section('Doctor workload');
    $pdf->table([['Doctor', .44, 'L'], ['Appointments', .14, 'R'], ['Completed', .14, 'R'], ['No-show', .14, 'R'], ['Cancelled', .14, 'R']],
        array_map(static fn($d) => [(string) $d['name'], (string) $d['total'], (string) $d['completed'], (string) $d['no_show'], (string) $d['cancelled']], (array) $data['doctors']));

    $pdf->note('Counts use each appointment\'s current status. No patient names or medical details are included.');
    return $pdf->Output('S');
}
