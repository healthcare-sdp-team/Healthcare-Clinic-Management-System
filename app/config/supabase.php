<?php

declare(strict_types=1);

$defaults = [
    'SUPABASE_URL' => '',
    'SUPABASE_PUBLISHABLE_KEY' => '',
    'SUPABASE_ANON_KEY' => '',
    'SUPABASE_CONNECT_TIMEOUT_SECONDS' => '5',
    'SUPABASE_TIMEOUT_SECONDS' => '15',
    'CLINIC_PASSWORD_CHANGE_SECRET' => '',
    'CLINIC_PATIENT_PROVISIONING_SECRET' => '',
    'CLINIC_PATIENT_AUTH_CALLBACK_URL' => '',
    'CLINIC_PATIENT_AUTH_CALLBACK_ALLOWED_ORIGINS' => '',
];

$envFile = dirname(__DIR__, 2) . '/.env';
$localValues = [];
if (is_file($envFile)) {
    $lines = @file($envFile, FILE_IGNORE_NEW_LINES);
    if ($lines === false) {
        throw new RuntimeException('Unable to read the local environment file.');
    }

    foreach ($lines as $line) {
        $parts = explode('=', $line, 2);
        $name = trim($parts[0]);
        if (count($parts) === 2 && array_key_exists($name, $defaults)) {
            $localValues[$name] = trim($parts[1]);
        }
    }
}

foreach ($defaults as $name => $default) {
    $value = getenv($name);
    $defaults[$name] = $value === false ? ($localValues[$name] ?? $default) : trim($value);
}

return $defaults;
