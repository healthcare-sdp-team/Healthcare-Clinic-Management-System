<?php

declare(strict_types=1);

// Operational Insights PDF export (FPDF). Requires the FPDF library:
//   Option A (no Composer): copy fpdf.php and the font/ folder to app/lib/fpdf/
//   Option B (Composer):    composer require setasign/fpdf
// FPDF core fonts support Western (Latin-1) text only; other characters print as "?".
// No remote fonts or images are loaded.

require_once __DIR__ . '/admin-report-service.php';

function adminReportLoadFpdf(): void
{
    if (class_exists('FPDF')) {
        return;
    }
    foreach ([__DIR__ . '/../lib/fpdf/fpdf.php', __DIR__ . '/../../vendor/autoload.php'] as $file) {
        if (is_file($file)) {
            require_once $file;
            if (class_exists('FPDF')) {
                return;
            }
        }
    }
    throw new RuntimeException('The PDF library (FPDF) is not installed. See docs/operational-insights-setup.md.');
}

adminReportLoadFpdf();

final class AdminReportPdf extends FPDF
{
    private const NAVY = [31, 56, 100];

    public function __construct(string $orientation, private string $reportTitle, private string $generated)
    {
        parent::__construct($orientation, 'mm', 'A4');
        $this->SetMargins(12, 18, 12);
        $this->SetAutoPageBreak(true, 16);
        $this->AliasNbPages();
        $this->SetTitle(self::t($reportTitle));
        $this->SetCreator('Healthcare Clinic Management System');
    }

    public static function t(string $text): string
    {
        $text = preg_replace('/[\x00-\x08\x0B-\x1F\x7F]/', '', $text) ?? '';
        $text = str_replace(["\u{2013}", "\u{2014}", "\u{2018}", "\u{2019}", "\u{201C}", "\u{201D}", "\u{2026}", "\u{00A0}"],
            ['-', '-', "'", "'", '"', '"', '...', ' '], $text);
        $converted = @iconv('UTF-8', 'windows-1252//TRANSLIT//IGNORE', $text);
        return $converted === false ? (string) preg_replace('/[^\x20-\x7E]/', '?', $text) : $converted;
    }

    public function Header(): void
    {
        $this->SetFillColor(...self::NAVY);
        $this->Rect(0, 0, $this->w, 12, 'F');
        $this->SetFont('Helvetica', 'B', 10);
        $this->SetTextColor(255, 255, 255);
        $this->SetXY($this->lMargin, 3.5);
        $this->Cell(0, 5, self::t('Healthcare Clinic Network  |  Operational Insights'), 0, 0, 'L');
        $this->SetTextColor(0, 0, 0);
        $this->SetY(18);
    }

    public function Footer(): void
    {
        $this->SetY(-11);
        $this->SetFont('Helvetica', '', 8);
        $this->SetTextColor(100, 100, 100);
        $half = ($this->w - $this->lMargin - $this->rMargin) / 2;
        $this->Cell($half, 5, self::t($this->reportTitle . '  |  Generated ' . $this->generated . ' (Asia/Colombo)'), 0, 0, 'L');
        $this->Cell($half, 5, 'Page ' . $this->PageNo() . ' of {nb}', 0, 0, 'R');
        $this->SetTextColor(0, 0, 0);
    }

    private function usable(): float
    {
        return $this->w - $this->lMargin - $this->rMargin;
    }

    private function need(float $height): void
    {
        if ($this->GetY() + $height > $this->PageBreakTrigger) {
            $this->AddPage($this->CurOrientation);
        }
    }

    private function fit(string $text, float $width): string
    {
        $text = self::t($text);
        if ($this->GetStringWidth($text) <= $width - 2) {
            return $text;
        }
        while ($text !== '' && $this->GetStringWidth($text . '...') > $width - 2) {
            $text = substr($text, 0, -1);
        }
        return $text . '...';
    }

    public function heading(string $title, string $sub): void
    {
        $this->SetFont('Helvetica', 'B', 17);
        $this->SetTextColor(...self::NAVY);
        $this->Cell(0, 9, self::t($title), 0, 1);
        $this->SetFont('Helvetica', '', 9);
        $this->SetTextColor(90, 90, 90);
        $this->Cell(0, 5, self::t($sub), 0, 1);
        $this->SetTextColor(0, 0, 0);
        $this->Ln(2);
    }

    public function section(string $title): void
    {
        $this->need(18);
        $this->Ln(3);
        $this->SetFont('Helvetica', 'B', 11);
        $this->SetTextColor(...self::NAVY);
        $this->Cell(0, 6, self::t($title), 0, 1);
        $this->SetDrawColor(...self::NAVY);
        $this->Line($this->lMargin, $this->GetY(), $this->w - $this->rMargin, $this->GetY());
        $this->SetTextColor(0, 0, 0);
        $this->Ln(2);
    }

    public function note(string $text): void
    {
        $this->SetFont('Helvetica', 'I', 8.5);
        $this->SetTextColor(90, 90, 90);
        $this->MultiCell(0, 4.2, self::t($text));
        $this->SetTextColor(0, 0, 0);
    }

    /** @param list<array{0:string,1:string}> $pairs */
    public function pairs(array $pairs): void
    {
        foreach ($pairs as [$label, $value]) {
            $this->need(6);
            $this->SetFont('Helvetica', 'B', 9);
            $this->Cell(48, 4.8, self::t($label), 0, 0);
            $this->SetFont('Helvetica', '', 9);
            $this->MultiCell(0, 4.8, self::t($value));
        }
    }

    public function bullets(array $items): void
    {
        $this->SetFont('Helvetica', '', 8.5);
        foreach ($items as $item) {
            $this->need(8);
            $this->MultiCell(0, 4.3, self::t('- ' . $item));
        }
    }

    /** @param list<array{0:string,1:string}> $cards */
    public function metrics(array $cards): void
    {
        $perRow = $this->CurOrientation === 'L' ? 5 : 3;
        $gap = 3;
        $width = ($this->usable() - $gap * ($perRow - 1)) / $perRow;
        foreach (array_chunk($cards, $perRow) as $line) {
            $this->need(17);
            $y = $this->GetY();
            foreach ($line as $i => [$label, $value]) {
                $x = $this->lMargin + $i * ($width + $gap);
                $this->SetDrawColor(200, 205, 215);
                $this->SetFillColor(246, 248, 252);
                $this->Rect($x, $y, $width, 15, 'DF');
                $this->SetXY($x + 1.5, $y + 1.5);
                $this->SetFont('Helvetica', '', 7.5);
                $this->SetTextColor(90, 90, 90);
                $this->Cell($width - 3, 4, $this->fit($label, $width - 3), 0, 2);
                $this->SetFont('Helvetica', 'B', 11);
                $this->SetTextColor(0, 0, 0);
                $this->Cell($width - 3, 7, $this->fit($value, $width - 3), 0, 0);
            }
            $this->SetY($y + 17);
        }
    }

    /**
     * @param list<array{0:string,1:float,2:string}> $cols [label, width fraction, align L|R|C]
     * @param list<list<string>> $rows
     */
    public function table(array $cols, array $rows, string $empty = 'No records for this selection.'): void
    {
        $widths = array_map(fn($c) => $c[1] * $this->usable(), $cols);
        $header = function () use ($cols, $widths): void {
            $this->SetFont('Helvetica', 'B', 8);
            $this->SetFillColor(...self::NAVY);
            $this->SetTextColor(255, 255, 255);
            $this->SetDrawColor(...self::NAVY);
            foreach ($cols as $i => $col) {
                $this->Cell($widths[$i], 6.5, $this->fit($col[0], $widths[$i]), 1, 0, $col[2], true);
            }
            $this->Ln();
            $this->SetTextColor(0, 0, 0);
            $this->SetDrawColor(200, 205, 215);
        };
        $this->need(16);
        $header();
        if (!$rows) {
            $this->SetFont('Helvetica', 'I', 8.5);
            $this->Cell($this->usable(), 7, self::t($empty), 1, 1, 'L');
            return;
        }
        $this->SetFont('Helvetica', '', 7.8);
        foreach ($rows as $n => $row) {
            if ($this->GetY() + 6 > $this->PageBreakTrigger) {
                $this->AddPage($this->CurOrientation);
                $header();
                $this->SetFont('Helvetica', '', 7.8);
            }
            $this->SetFillColor(...($n % 2 ? [246, 248, 252] : [255, 255, 255]));
            foreach ($cols as $i => $col) {
                $this->Cell($widths[$i], 6, $this->fit((string) ($row[$i] ?? ''), $widths[$i]), 1, 0, $col[2], true);
            }
            $this->Ln();
        }
    }

    /** Horizontal bar chart (also used for distributions). */
    public function hbar(string $title, array $labels, array $values, string $suffix = ''): void
    {
        $this->subheading($title);
        if (!$labels || array_sum($values) <= 0) {
            $this->note('No data for this selection.');
            return;
        }
        $labelW = $this->CurOrientation === 'L' ? 70 : 52;
        $barW = $this->usable() - $labelW - 26;
        $max = max($values);
        foreach ($labels as $i => $label) {
            $this->need(6.5);
            $y = $this->GetY();
            $this->SetFont('Helvetica', '', 8);
            $this->SetXY($this->lMargin, $y);
            $this->Cell($labelW, 5, $this->fit((string) $label, $labelW), 0, 0);
            $this->SetFillColor(37, 99, 235);
            $length = $max > 0 ? max(0.4, $barW * $values[$i] / $max) : 0;
            $this->Rect($this->lMargin + $labelW, $y + 0.7, $length, 3.6, 'F');
            $this->SetXY($this->lMargin + $labelW + $length + 1.5, $y);
            $this->Cell(24, 5, self::t(number_format((float) $values[$i], $values[$i] == (int) $values[$i] ? 0 : 1) . $suffix), 0, 0);
            $this->SetY($y + 5.6);
        }
    }

    /** Column chart over time. */
    public function columns(string $title, array $labels, array $values): void
    {
        $this->subheading($title);
        if (!$labels || max($values ?: [0]) <= 0) {
            $this->note('No data for this selection.');
            return;
        }
        $height = 38;
        $this->need($height + 14);
        $x0 = $this->lMargin + 12;
        $width = $this->usable() - 14;
        $y0 = $this->GetY() + 3;
        $max = max($values);
        $count = count($values);
        $slot = $width / $count;
        $bar = max(0.3, $slot * 0.72);
        $this->SetDrawColor(160, 160, 160);
        $this->Line($x0, $y0 + $height, $x0 + $width, $y0 + $height);
        $this->Line($x0, $y0, $x0, $y0 + $height);
        $this->SetFont('Helvetica', '', 7);
        $this->SetXY($this->lMargin, $y0 - 1);
        $this->Cell(11, 4, (string) $max, 0, 0, 'R');
        $this->SetXY($this->lMargin, $y0 + $height - 4);
        $this->Cell(11, 4, '0', 0, 0, 'R');
        $this->SetFillColor(37, 99, 235);
        foreach ($values as $i => $value) {
            $barH = $height * $value / $max;
            $this->Rect($x0 + $i * $slot + ($slot - $bar) / 2, $y0 + $height - $barH, $bar, $barH, 'F');
        }
        $ticks = min($count, 8);
        for ($t = 0; $t < $ticks; $t++) {
            $i = $ticks === 1 ? 0 : (int) round($t * ($count - 1) / ($ticks - 1));
            $this->SetXY($x0 + $i * $slot - 8 + $slot / 2, $y0 + $height + 1);
            $this->Cell(16, 4, self::t((string) $labels[$i]), 0, 0, 'C');
        }
        $this->SetY($y0 + $height + 7);
    }

    private function subheading(string $title): void
    {
        $this->need(16);
        $this->Ln(1.5);
        $this->SetFont('Helvetica', 'B', 9.5);
        $this->Cell(0, 5.5, self::t($title), 0, 1);
    }
}

// ---------- document builders ----------
function adminReportBuildPdf(array $f): string
{
    $report = $f['report'];
    $pdf = new AdminReportPdf($report === 'services' ? 'P' : 'L', ADMIN_REPORTS[$report], adminReportNow()->format('j M Y, H:i'));
    $generated = adminReportNow()->format('j M Y, H:i') . ' (Asia/Colombo)';
    $pdf->AddPage();
    $pdf->heading(ADMIN_REPORTS[$report] . ' report', 'Generated ' . $generated);
    $pdf->pairs(array_merge(adminReportAppliedFilters($f), [['Timezone', ADMIN_REPORT_TZ], ['Generated', $generated]]));

    match ($report) {
        'bookings' => adminReportPdfBookings($pdf, $f),
        'cancellations' => adminReportPdfCancellations($pdf, $f),
        'clinics' => adminReportPdfClinics($pdf, $f),
        default => adminReportPdfServices($pdf, $f),
    };

    $pdf->section('Metric definitions and data limitations');
    $pdf->bullets(adminReportDefinitions($report));
    return $pdf->Output('S');
}

function adminReportSeries(array $series, string $group): array
{
    return [array_map(static fn($r) => adminReportPeriodLabel((string) $r['period'], $group), $series), array_map(static fn($r) => (int) $r['count'], $series)];
}

function adminReportPdfBookings(AdminReportPdf $pdf, array $f): void
{
    [$data, $rows] = adminReportAllRows($f);
    $by = (array) ($data['by_status'] ?? []);
    $cards = [['Total appointments', number_format((int) $data['total'])], ['Distinct patients', number_format((int) $data['distinct_patients'])]];
    foreach (ADMIN_REPORT_STATUS as $key => $label) {
        $cards[] = [$label . ' (current)', number_format((int) ($by[$key] ?? 0))];
    }
    $pdf->section('Summary' . ($f['status'] ? ' (filtered to status: ' . ADMIN_REPORT_STATUS[$f['status']] . ')' : ''));
    $pdf->metrics($cards);
    [$labels, $values] = adminReportSeries((array) $data['series'], $f['group']);
    $pdf->columns('Appointments over time (' . ($f['basis'] === 'scheduled' ? 'scheduled date' : 'booking date') . ', by ' . $f['group'] . ')', $labels, $values);
    $names = array_values(array_filter(array_map(static fn($k) => isset($by[$k]) ? ADMIN_REPORT_STATUS[$k] : null, array_keys(ADMIN_REPORT_STATUS))));
    $pdf->hbar('Current status distribution', $names, array_map(static fn($k) => (int) $by[$k], array_values(array_filter(array_keys(ADMIN_REPORT_STATUS), static fn($k) => isset($by[$k])))));
    $pdf->section('Appointment records (' . number_format(count($rows)) . ')');
    $pdf->table([['Reference', .09, 'L'], ['Booked', .11, 'L'], ['Scheduled', .11, 'L'], ['Patient', .09, 'L'], ['Doctor', .19, 'L'], ['Clinic', .15, 'L'], ['Service', .17, 'L'], ['Status', .09, 'L']],
        array_map(static fn($r) => [$r['code'], $r['created_at'], $r['scheduled'], $r['patient_code'], $r['doctor'], $r['clinic'], $r['service'], ADMIN_REPORT_STATUS[$r['status']] ?? $r['status']], $rows));
    $pdf->note('Total records: ' . number_format(count($rows)) . '. Status values are current statuses.');
}

function adminReportPdfCancellations(AdminReportPdf $pdf, array $f): void
{
    [$data, $rows] = adminReportAllRows($f);
    $reasons = (array) ($data['reasons'] ?? []);
    $top = $reasons[0]['reason'] ?? 'None';
    $pdf->section('Summary');
    $pdf->metrics([['Cancelled appointments', number_format((int) $data['total'])], ['Patient-initiated', number_format((int) $data['patient'])],
        ['Staff-initiated', number_format((int) $data['staff'])], ['Actor not recorded', number_format((int) $data['unknown_actor'])], ['Most common reason', (string) $top]]);
    [$labels, $values] = adminReportSeries((array) $data['series'], $f['group']);
    $pdf->columns('Cancellations over time (cancellation date, by ' . $f['group'] . ')', $labels, $values);
    $shown = array_slice($reasons, 0, 10);
    $other = array_sum(array_map(static fn($r) => (int) $r['count'], array_slice($reasons, 10)));
    $pdf->hbar('Cancellation reasons (free text, top 10)', array_merge(array_column($shown, 'reason'), $other > 0 ? ['All other reasons'] : []),
        array_merge(array_map(static fn($r) => (int) $r['count'], $shown), $other > 0 ? [$other] : []));
    $clinics = (array) ($data['by_clinic'] ?? []);
    $pdf->hbar('Cancellations by clinic', array_column($clinics, 'clinic'), array_map(static fn($r) => (int) $r['count'], $clinics));
    $pdf->section('Cancelled appointments (' . number_format(count($rows)) . ')');
    $pdf->table([['Reference', .08, 'L'], ['Scheduled', .10, 'L'], ['Cancelled', .10, 'L'], ['Clinic', .12, 'L'], ['Doctor', .15, 'L'], ['Service', .13, 'L'], ['Cancelled by', .09, 'L'], ['Reason', .23, 'L']],
        array_map(static fn($r) => [$r['code'], $r['scheduled'], $r['cancelled_at'], $r['clinic'], $r['doctor'], $r['service'], ADMIN_REPORT_ACTORS[$r['actor_role']] ?? $r['actor_role'], $r['reason']], $rows));
    $pdf->note('Total records: ' . number_format(count($rows)) . '. Long reasons are shortened in the PDF.');
}

function adminReportPdfClinics(AdminReportPdf $pdf, array $f): void
{
    [$data, $rows] = adminReportAllRows($f);
    $o = (array) $data['overall'];
    $total = (int) $o['total'];
    $pdf->section('Summary');
    $pdf->metrics([['Total appointments', number_format($total)], ['Completed', number_format((int) $o['completed'])], ['Cancelled', number_format((int) $o['cancelled'])],
        ['No-show', number_format((int) $o['no_show'])], ['Clinics with appointments', number_format((int) $o['clinics_with_appointments'])], ['Distinct patients (all clinics)', number_format((int) $o['distinct_patients'])],
        ['Completion rate', adminReportPercentText(adminReportPercent((int) $o['completed'], $total))], ['Cancellation rate', adminReportPercentText(adminReportPercent((int) $o['cancelled'], $total))],
        ['No-show rate', adminReportPercentText(adminReportPercent((int) $o['no_show'], $total))]]);
    $clinics = (array) $data['clinics'];
    $pdf->hbar('Appointments by clinic', array_column($clinics, 'name'), array_map(static fn($c) => (int) $c['total'], $clinics));
    $sum = [];
    foreach ((array) $data['series'] as $r) {
        $sum[$r['period']] = ($sum[$r['period']] ?? 0) + (int) $r['count'];
    }
    $pdf->columns('Appointments over time (top clinics combined, by ' . $f['group'] . ')', array_map(static fn($p) => adminReportPeriodLabel((string) $p, $f['group']), array_keys($sum)), array_values($sum));
    $pdf->section('Clinic comparison (status breakdown by clinic, current statuses)');
    $pdf->table([['Clinic', .17, 'L'], ['Total', .06, 'R'], ['Pending', .07, 'R'], ['Confirmed', .08, 'R'], ['In progress', .08, 'R'], ['Completed', .08, 'R'], ['Cancelled', .08, 'R'],
        ['No-show', .07, 'R'], ['Patients', .07, 'R'], ['Doctors', .07, 'R'], ['Completion', .06, 'R'], ['Cancel.', .055, 'R'], ['No-show', .055, 'R']],
        array_map(static fn($c) => [$c['name'], (int) $c['total'], (int) $c['pending'], (int) $c['confirmed'], (int) $c['in_progress'], (int) $c['completed'], (int) $c['cancelled'], (int) $c['no_show'],
            (int) $c['patients'], (int) $c['doctors'], adminReportPercentText(adminReportPercent((int) $c['completed'], (int) $c['total'])),
            adminReportPercentText(adminReportPercent((int) $c['cancelled'], (int) $c['total'])), adminReportPercentText(adminReportPercent((int) $c['no_show'], (int) $c['total']))], $clinics));
    $pdf->note('A stacked status chart is not supported in this PDF; the status counts above carry the same information.');
    if ($f['clinic']) {
        $pdf->section('Appointment records for the selected clinic (' . number_format(count($rows)) . ')');
        $pdf->table([['Reference', .11, 'L'], ['Scheduled', .14, 'L'], ['Patient', .11, 'L'], ['Doctor', .24, 'L'], ['Service', .24, 'L'], ['Status', .16, 'L']],
            array_map(static fn($r) => [$r['code'], $r['scheduled'], $r['patient_code'], $r['doctor'], $r['service'], ADMIN_REPORT_STATUS[$r['status']] ?? $r['status']], $rows));
    }
}

function adminReportPdfServices(AdminReportPdf $pdf, array $f): void
{
    $data = adminReportData($f);
    $services = (array) $data['services'];
    $total = (int) $data['total'];
    $cards = [['Appointments', number_format($total)], ['Most booked service', (string) ($services[0]['name'] ?? 'None')], ['Services with appointments', (string) count(array_filter($services, static fn($s) => $s['total'] > 0))]];
    if ($f['compare']) {
        $cards[] = ['Previous period', number_format((int) $data['previous_total'])];
        $cards[] = ['Change', adminReportChangeText($total, (int) $data['previous_total'])];
    }
    $pdf->section('Summary');
    if ($f['compare']) {
        $pdf->note('Comparison period: ' . $data['previous_from'] . ' to ' . $data['previous_to'] . '.');
    }
    $pdf->metrics($cards);
    $used = array_values(array_filter($services, static fn($s) => $s['total'] > 0));
    $pdf->hbar('Services ranked by appointments (observed usage)', array_column($used, 'name'), array_map(static fn($s) => (int) $s['total'], $used));
    $pdf->section('Service comparison');
    $pdf->table([['Service', .26, 'L'], ['Appts', .10, 'R'], ['Share', .09, 'R'], ['Completed', .12, 'R'], ['Cancelled', .11, 'R'], ['Previous', .10, 'R'], ['Change', .09, 'R'], ['% change', .13, 'R']],
        array_map(static fn($s) => [$s['name'], (int) $s['total'], adminReportPercentText($s['share'] === null ? null : (float) $s['share']), (int) $s['completed'], (int) $s['cancelled'],
            $f['compare'] ? (int) $s['previous'] : '-', $f['compare'] ? sprintf('%+d', (int) $s['total'] - (int) $s['previous']) : '-',
            $f['compare'] ? adminReportChangeText((int) $s['total'], (int) $s['previous']) : '-'], $services));
    $periods = array_values(array_unique(array_column((array) $data['trend'], 'period')));
    $pdf->section('Top five services over time (by ' . $f['group'] . ')');
    if (count($periods) > 12) {
        $pdf->note('The per-service trend table is not shown because there are ' . count($periods) . ' intervals (maximum 12). Narrow the period or group by month to include it.');
        $sum = [];
        foreach ((array) $data['trend'] as $r) {
            $sum[$r['period']] = ($sum[$r['period']] ?? 0) + (int) $r['count'];
        }
        $pdf->columns('Top five services combined', array_map(static fn($p) => adminReportPeriodLabel((string) $p, $f['group']), array_keys($sum)), array_values($sum));
    } else {
        [, $sets] = adminReportMatrix((array) $data['trend'], 'period', 'service');
        $cols = [['Interval', .22, 'L']];
        foreach ($sets as $set) {
            $cols[] = [$set['label'], .78 / max(1, count($sets)), 'R'];
        }
        $rows = [];
        foreach ($periods as $i => $period) {
            $rows[] = array_merge([adminReportPeriodLabel((string) $period, $f['group'])], array_map(static fn($s) => (int) $s['data'][$i], $sets));
        }
        $pdf->table($cols, $rows, 'No appointments for this selection.');
    }
    $pdf->section('Top five services by clinic');
    $pdf->table([['Clinic', .4, 'L'], ['Service', .4, 'L'], ['Appointments', .2, 'R']],
        array_map(static fn($r) => [$r['clinic'], $r['service'], (int) $r['count']], array_slice((array) $data['by_clinic'], 0, 80)));
}
