<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/../app/services/patient-service.php';

$cases = [
    'omitted fields' => [[], [], []],
    'explicit null' => [['address' => null], ['address' => null], []],
    'blank clears' => [['address' => '  '], ['address' => null], []],
    'trim' => [['address' => '  Example  '], ['address' => 'Example'], []],
    'protected identity' => [['account_id' => 'fixture'], [], ['_form']],
    'array value' => [['gender' => ['Other']], [], ['gender']],
    'integer value' => [['contact_number' => 712345678], [], ['contact_number']],
    'invalid UTF-8' => [['address' => "\xFF"], [], ['address']],
    'null byte' => [['address' => "text\0"], [], ['address']],
    'date year zero' => [['date_of_birth' => '0000-01-01'], [], ['date_of_birth']],
    'local phone' => [['contact_number' => '0771234567'], ['contact_number' => '0771234567'], []],
];
foreach ($cases as $name => [$input, $values, $errorFields]) {
    $actual = PatientService::validateProfilePatch($input);
    if ($actual['values'] !== $values || array_keys($actual['errors']) !== $errorFields) {
        throw new RuntimeException('Unexpected result: ' . $name);
    }
    echo "PASS $name\n";
}
putenv('CLINIC_PATIENT_PROFILE_EDIT_ENABLED');
if (PatientService::profileEditingEnabled()) {
    throw new RuntimeException('Profile editing must default off.');
}
echo "PASS profile editing defaults off when unset\n";
