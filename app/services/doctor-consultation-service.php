<?php

declare(strict_types=1);

function doctorConsultationUrl(array $query = []): string
{
    $params = http_build_query(array_filter($query, static fn($value): bool => $value !== null && $value !== ''));
    return '/doctor/consultations.php' . ($params === '' ? '' : '?' . $params);
}

function doctorConsultationFields(): array
{
    return [
        'symptoms' => 'Symptoms / chief complaints', 'diagnosis' => 'Diagnosis / clinical assessment',
        'clinical_notes' => 'Internal clinical notes', 'patient_summary' => 'Patient summary',
        'medical_advice' => 'Medical advice',
    ];
}

function doctorConsultationMedicine(): array
{
    return [
        'medicine_name' => 'Medicine name', 'dosage' => 'Dosage', 'frequency' => 'Frequency',
        'duration' => 'Duration', 'instructions' => 'Additional instructions',
    ];
}

function doctorConsultationPayload(bool $publish): array
{
    $payload = [];
    $errors = [];
    foreach (doctorConsultationFields() as $name => $label) {
        $value = availabilityField($name);
        $payload[$name] = $value;
        if ($publish && in_array($name, ['symptoms', 'diagnosis'], true) && !preg_match('/\S/u', $value)) {
            $errors[$name] = 'This field is required to publish.';
        } elseif (!preg_match('/\A.{0,8000}\z/us', $value)) {
            $errors[$name] = 'Enter up to 8,000 characters.';
        }
    }

    $date = availabilityField('follow_up_date');
    $payload['follow_up_date'] = $date === '' ? null : $date;
    if ($date !== '' && calendarDate($date, true) === null) {
        $errors['follow_up_date'] = 'Choose a valid date.';
    }
    if ($publish && availabilityField('publish') !== 'yes') {
        $errors['publish'] = 'Confirm publication before submitting.';
    }

    $payload['prescriptions'] = [];
    $items = $_POST['items'] ?? [];
    if (!is_array($items) || count($items) > 30) {
        $errors['prescriptions'] = 'Enter up to 30 medicines.';
    }
    foreach (array_slice((array) $items, 0, 30) as $raw) {
        if (!is_array($raw)) {
            $errors['prescriptions'] = 'Review the medicine entries.';
            continue;
        }
        $item = [];
        foreach (doctorConsultationMedicine() as $name => $label) {
            $item[$name] = is_string($raw[$name] ?? null) ? trim($raw[$name]) : '';
        }
        if (!array_filter($item, static fn(string $value): bool => $value !== '')) {
            continue;
        }
        $index = count($payload['prescriptions']);
        foreach ($item as $name => $value) {
            $limit = $name === 'instructions' ? 1000 : 200;
            if (in_array($name, ['medicine_name', 'dosage', 'frequency'], true) && !preg_match('/\S/u', $value)) {
                $errors['items'][$index][$name] = 'Enter ' . strtolower(doctorConsultationMedicine()[$name]) . '.';
            } elseif (!preg_match('/\A.{0,' . $limit . '}\z/us', $value)) {
                $errors['items'][$index][$name] = 'Enter up to ' . $limit . ' characters.';
            }
        }
        $payload['prescriptions'][] = $item;
    }
    return [$payload, $errors];
}

function doctorConsultationError(SupabaseException $error): string
{
    return match ($error->apiCode) {
        '42501' => 'Consultation unavailable.',
        '40001', '23505' => 'This consultation or appointment changed. Copy any unsaved changes before reloading.',
        '22023', '22007', '23514', '23502' => 'Review the appointment status and required consultation fields.',
        default => 'The consultation action could not be completed. Please try again.',
    };
}
