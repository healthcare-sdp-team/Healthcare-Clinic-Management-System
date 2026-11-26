<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth-guard.php';
require_once __DIR__ . '/../../app/services/doctor-profile-service.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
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
    $picture = ($_GET['kind'] ?? '') === 'picture';
    if ($picture) {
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
    } else {
        $request = $_GET['request'] ?? null;
        $slot = $_GET['document'] ?? null;
        if (($_GET['kind'] ?? null) !== 'evidence' || !is_string($request) || !preg_match("~\A{$uuid}\z~D", $request)
            || !in_array($slot, ['0', '1', '2'], true)) {
            http_response_code(404);
            exit;
        }
        $detail = $service->correctionDetail($profile['id'], $request);
        $file = $detail['supporting_documents'][(int) $slot] ?? [];
        $key = $file['path'] ?? '';
        $types = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'application/pdf' => 'pdf'];
        $mime = $file['mime_type'] ?? '';
        $size = $file['size_bytes'] ?? 0;
        if (!isset($types[$mime]) || !is_int($size) || $size < 1 || $size > 10485760
            || !preg_match('~\A' . preg_quote($account['id'], '~') . '/' . $uuid . '\z~D', $key)) {
            http_response_code(404);
            exit;
        }
        $bytes = $service->media('profile-correction-documents', $key, $size);
        if (strlen($bytes) !== $size || (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes) !== $mime) {
            http_response_code(404);
            exit;
        }
        header('Content-Disposition: attachment; filename="supporting-document.' . $types[$mime] . '"');
    }
} catch (SupabaseException) {
    http_response_code(404);
    exit;
}
header('X-Content-Type-Options: nosniff');
header('Content-Type: ' . $mime);
header('Content-Length: ' . strlen($bytes));
echo $bytes;
