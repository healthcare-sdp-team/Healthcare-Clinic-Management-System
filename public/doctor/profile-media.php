<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth-guard.php';
require_once __DIR__ . '/../../app/services/doctor-profile-service.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    exit;
}
if (($_GET['kind'] ?? '') !== 'picture') {
    http_response_code(404);
    exit;
}
$account = requireAccount('doctor', api: true);
if (!class_exists(finfo::class)) {
    http_response_code(503);
    exit;
}
$uuid = '[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}';
try {
    $service = new DoctorProfileService(SupabaseClient::fromEnvironment(), $_SESSION['auth']['access']);
    $profile = $service->profile($account['id']);
    if ($profile === null) {
        http_response_code(404);
        exit;
    }
    $key = $profile['profile_picture_path'] ?? '';
    if (!preg_match('~\A(?:' . preg_quote($account['id'], '~') . '/)?' . $uuid . '\z~D', $key)) {
        http_response_code(404);
        exit;
    }
    $bytes = $service->media('doctor-profile-pictures', $key, 5242880);
    $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
    if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
        http_response_code(404);
        exit;
    }
} catch (SupabaseException) {
    http_response_code(404);
    exit;
}
header('X-Content-Type-Options: nosniff');
header('Content-Type: ' . $mime);
header('Content-Length: ' . strlen($bytes));
echo $bytes;
