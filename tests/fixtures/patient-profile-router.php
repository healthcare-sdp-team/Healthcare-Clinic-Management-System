<?php

declare(strict_types=1);

$origin = getenv('CLINIC_PATIENT_PROFILE_MOCK_ORIGIN');
$config = require __DIR__ . '/../../app/config/supabase.php';
if (PHP_SAPI !== 'cli-server'
    || ($_SERVER['REMOTE_ADDR'] ?? '') !== '127.0.0.1'
    || !is_string($origin)
    || preg_match('~\Ahttp://127\.0\.0\.1:[0-9]{1,5}\z~', $origin) !== 1
    || $config['SUPABASE_URL'] !== $origin
    || $config['SUPABASE_PUBLISHABLE_KEY'] !== 'sb_publishable_profile_mock'
    || is_file(__DIR__ . '/../../.env')) {
    http_response_code(503);
    exit('Isolated profile regression configuration required.');
}
header("Content-Security-Policy: connect-src 'self'; form-action 'self'; base-uri 'self'");
return false;
