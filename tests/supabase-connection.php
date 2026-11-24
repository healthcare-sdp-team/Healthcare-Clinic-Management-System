<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../app/services/supabase-client.php';

$mode = $argv[1] ?? '';
if ($argc > 2 || !in_array($mode, ['', '--config-only'], true)) {
    fwrite(STDERR, "Usage: php tests/supabase-connection.php [--config-only]\n");
    exit(2);
}

try {
    $client = SupabaseClient::fromEnvironment();
    if ($mode === '--config-only') {
        fwrite(STDOUT, "Supabase configuration passed local checks. No HTTP request was made.\n");
        exit(0);
    }

    $settings = $client->request('GET', '/auth/v1/settings');
    if (!is_array($settings) || !isset($settings['external']) || !is_array($settings['external'])) {
        throw new SupabaseException('Supabase returned an unexpected API settings response.');
    }
    fwrite(STDOUT, "Supabase API connectivity verified. Authenticated database CRUD and RLS were not tested.\n");
} catch (RuntimeException $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(1);
}
