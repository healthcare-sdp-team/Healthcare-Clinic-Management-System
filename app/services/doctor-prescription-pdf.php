<?php

declare(strict_types=1);

function doctorPrescriptionPdf(array $appointment, array $consultation, array $version, array $items): string
{
    $reference = $consultation['consultation_code'] . '-V' . (int) $version['version_number'];
    $clinic = $version['clinic_snapshot'];
    $doctor = $version['doctor_snapshot'];
    $header = [
        ['Healthcare Clinic', 12, true],
        ['Prescription ' . $reference, 22, true],
        [(int) $version['version_number'] > 1 ? 'Amended prescription' : 'Original prescription', 11, true],
        ['Patient · ' . $appointment['patient'] . ' (' . $appointment['patient_code'] . ')', 11, false],
        ['Doctor · ' . $doctor['name'] . ' (' . $doctor['code'] . ')', 11, false],
        ['Clinic · ' . $clinic['name'] . ' (' . $clinic['code'] . ')', 11, false],
        ['Consultation · ' . $consultation['consultation_code'] . ' | Appointment · ' . $appointment['appointment_code'], 11, false],
        ['Issued · ' . doctorAppointmentTime(['appointment_start' => $version['published_at'],
            'timezone' => $appointment['timezone']])->format('j M Y, H:i T'), 11, false],
    ];

    $encode = static function (string $text): string {
        $bytes = @iconv('UTF-8', 'Windows-1252', $text);
        if ($bytes === false) {
            throw new UnexpectedValueException('Prescription contains unsupported text.');
        }
        return preg_replace('/[\x00-\x1F\x7F]/', ' ', $bytes);
    };
    $line = static function (string $bytes, int $y, int $size, bool $bold): string {
        $font = $bold ? 'F2' : 'F1';
        return "BT /$font $size Tf 1 0 0 1 48 $y Tm <" . bin2hex($bytes) . "> Tj ET\n";
    };
    $newPage = static function () use ($header, $encode, $line): array {
        $y = 786;
        $content = "0.10 0.18 0.23 rg\n";
        foreach ($header as [$text, $size, $bold]) {
            foreach (explode("\n", wordwrap($encode($text), $size === 22 ? 36 : 76, "\n", true)) as $part) {
                $content .= $line($part, $y, $size, $bold);
                $y -= $size + 7;
            }
        }
        $content .= "0.75 0.80 0.83 RG 48 $y m 547 $y l S\n";
        return [$content, $y - 23];
    };

    $pages = [];
    [$content, $y] = $newPage();
    foreach ($items as $index => $item) {
        $title = ($index + 1) . '. ' . $item['medicine_name'];
        if ($y < 105) {
            $pages[] = $content;
            [$content, $y] = $newPage();
        }
        $fields = [$title];
        foreach (doctorConsultationMedicine() as $key => $label) {
            if ($key !== 'medicine_name' && ($item[$key] ?? '') !== '') {
                $fields[] = $label . ' · ' . $item[$key];
            }
        }
        foreach ($fields as $number => $text) {
            foreach (explode("\n", wordwrap($encode($text), 75, "\n", true)) as $part) {
                if ($y < 65) {
                    $pages[] = $content;
                    [$content, $y] = $newPage();
                    $content .= $line($encode('Medicine ' . ($index + 1) . ' continued'), $y, 11, true);
                    $y -= 16;
                }
                $content .= $line($part, $y, 11, $number === 0);
                $y -= 16;
            }
        }
        $y -= 10;
    }
    $pages[] = $content;

    $objects = [
        1 => '<< /Type /Catalog /Pages 2 0 R >>',
        2 => '',
        3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Courier /Encoding /WinAnsiEncoding >>',
        4 => '<< /Type /Font /Subtype /Type1 /BaseFont /Courier-Bold /Encoding /WinAnsiEncoding >>',
    ];
    $kids = [];
    foreach ($pages as $index => $content) {
        $page = count($objects) + 1;
        $stream = $page + 1;
        $kids[] = "$page 0 R";
        $content .= $line('Page ' . ($index + 1) . ' of ' . count($pages), 37, 9, false);
        $objects[$page] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents $stream 0 R"
            . ' /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> >>';
        $objects[$stream] = '<< /Length ' . strlen($content) . " >>\nstream\n" . $content . 'endstream';
    }
    $objects[2] = '<< /Type /Pages /Count ' . count($kids) . ' /Kids [' . implode(' ', $kids) . '] >>';

    $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
    $xref = "0000000000 65535 f \n";
    foreach ($objects as $id => $object) {
        $xref .= sprintf("%010d 00000 n \n", strlen($pdf));
        $pdf .= "$id 0 obj\n$object\nendobj\n";
    }
    $offset = strlen($pdf);
    return $pdf . "xref\n0 " . (count($objects) + 1) . "\n" . $xref
        . 'trailer << /Root 1 0 R /Size ' . (count($objects) + 1) . " >>\nstartxref\n$offset\n%%EOF\n";
}
