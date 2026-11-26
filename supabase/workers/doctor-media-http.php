<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/services/doctor-media-worker.php';
require_once __DIR__ . '/../../app/services/doctor-media-gateway.php';

header('Cache-Control: no-store');
header('Content-Type: application/json');
$secret = getenv('DOCTOR_MEDIA_INGRESS_SECRET') ?: '';
if (($_SERVER['REMOTE_ADDR'] ?? '') !== '127.0.0.1'
    || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
    || ($_SERVER['REQUEST_URI'] ?? '') !== '/doctor-media'
    || strlen($secret) < 32 || !hash_equals($secret, $_SERVER['HTTP_X_DOCTOR_MEDIA_KEY'] ?? '')
    || !preg_match('/\ABearer ([A-Za-z0-9_.-]+)\z/', $_SERVER['HTTP_AUTHORIZATION'] ?? '', $auth)) {
    http_response_code(404);
    exit;
}

try {
    $intent = json_decode($_POST['intent'] ?? '', true, 512, JSON_THROW_ON_ERROR);
    $operation = $intent['operation'] ?? '';
    $kind = $intent['kind'] ?? '';
    if (!is_string($operation) || !preg_match('/\A[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\z/', $operation)) {
        throw new InvalidArgumentException();
    }
    if ($kind === 'result') {
        echo json_encode(DoctorMediaWorker::fromEnvironment()->result($auth[1], $operation), JSON_THROW_ON_ERROR);
        exit;
    }
    $evidence = $kind === 'correction';
    $version = $intent['version'] ?? null;
    if (!in_array($kind, ['picture', 'remove_picture', 'correction'], true) || !is_int($version) || $version < 1
        || getenv($evidence ? 'DOCTOR_MEDIA_EVIDENCE_ENABLED' : 'DOCTOR_MEDIA_PICTURE_ENABLED') !== '1'
        || !DoctorMediaGateway::uploadLimitsReady($evidence)) {
        throw new InvalidArgumentException();
    }
    $files = DoctorMediaGateway::files($_FILES['media'] ?? [], $evidence ? 3 : 1, $evidence ? 10485760 : 5242880);
    echo json_encode(DoctorMediaWorker::fromEnvironment()->execute(
        $auth[1], $operation, $kind, $version, $files, $intent['correction'] ?? null
    ), JSON_THROW_ON_ERROR);
} catch (InvalidArgumentException | JsonException) {
    http_response_code(422);
    echo '{}';
} catch (PDOException $failure) {
    $code = (string) $failure->getCode();
    error_log('[doctor-media-worker] database_status=' . (preg_match('/\A[A-Z0-9]{5}\z/', $code) ? $code : 'unknown'));
    http_response_code(match ($code) {
        '40001', '23505' => 409, '42501' => 403, '22023', '23514' => 422, default => 503,
    });
    echo json_encode(['code' => in_array($code, ['40001', '23505'], true) ? $code : null]);
} catch (Throwable $failure) {
    error_log('[doctor-media-worker] failure_type=' . get_class($failure));
    http_response_code(503);
    echo '{}';
}
