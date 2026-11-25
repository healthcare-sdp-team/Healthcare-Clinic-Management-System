<?php

declare(strict_types=1);

// Loopback-only Storage/Auth shim. Never deploy this fixture.
$port = filter_var(getenv('DOCTOR_MEDIA_TEST_PORT'), FILTER_VALIDATE_INT);
$directory = getenv('DOCTOR_MEDIA_TEST_OBJECTS');
if (PHP_SAPI !== 'cli-server' || ($_SERVER['REMOTE_ADDR'] ?? '') !== '127.0.0.1'
    || !$port || !$directory || !is_dir($directory) || !str_starts_with(basename($directory), 'doctor-media-test-')) {
    http_response_code(404);
    exit;
}
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
header('Content-Type: application/json');
if ($path === '/auth/v1/user') {
    echo '{"id":"00000000-0000-4000-8000-000000000001"}';
    return;
}

if (($_SERVER['HTTP_APIKEY'] ?? '') !== 'sb_secret_disposable_fixture'
    || !preg_match('~/storage/v1/object/(?:authenticated/)?doctor-profile-pictures(?:/([0-9a-f-]{36}))?\z~', $path, $matches)) {
    http_response_code(404);
    return;
}
$db = pg_connect("host=127.0.0.1 port={$port} dbname=postgres user=postgres connect_timeout=3");
$key = $matches[1] ?? '';
switch ($_SERVER['REQUEST_METHOD']) {
    case 'POST':
        if ($key === '' || file_exists($directory . '/' . $key)) {
            http_response_code(409);
            return;
        }
        $content = file_get_contents('php://input');
        file_put_contents($directory . '/' . $key, $content);
        pg_query_params($db, "insert into storage.objects(bucket_id,name,metadata) values ('doctor-profile-pictures',$1,$2)",
            [$key, json_encode(['mimetype' => $_SERVER['CONTENT_TYPE'], 'size' => strlen($content)])]);
        // Persist the upload, then simulate an ambiguous failure response.
        http_response_code(503);
        return;
    case 'GET':
        if ($key === '' || !is_file($directory . '/' . $key)) {
            http_response_code(404);
            return;
        }
        header('Content-Type: image/png');
        readfile($directory . '/' . $key);
        return;
    case 'DELETE':
        $key = json_decode(file_get_contents('php://input'), true)['prefixes'][0] ?? '';
        if (!is_string($key) || !preg_match('/\A[0-9a-f-]{36}\z/', $key)) {
            http_response_code(422);
            return;
        }
        if (is_file($directory . '/' . $key)) {
            unlink($directory . '/' . $key);
        }
        pg_query_params($db, "delete from storage.objects where bucket_id='doctor-profile-pictures' and name=$1", [$key]);
        echo '[]';
        return;
}
http_response_code(405);
