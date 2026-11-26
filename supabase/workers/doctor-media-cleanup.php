<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../../app/services/doctor-media-worker.php';

try {
    $count = DoctorMediaWorker::fromEnvironment()->cleanup();
    fwrite(STDOUT, "Media cleanup candidates processed: {$count}.\n");
} catch (Throwable) {
    fwrite(STDERR, "Media cleanup failed. Check restricted worker and service health.\n");
    exit(1);
}
