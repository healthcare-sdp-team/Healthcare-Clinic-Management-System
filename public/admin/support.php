<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth-guard.php';

$account = requireAccount('admin');
header('Cache-Control: private, no-store');

require_once __DIR__ . '/../../app/services/admin-support-service.php';
require_once __DIR__ . '/../../app/views/admin/support.php';

// Server-side gate: system administrators only (page, details, replies and status changes).
if (!adminSupportIsSystemAdmin()) {
    http_response_code(403);
    renderAdminSupportPage($account, 'denied');
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    AuthService::verifyCsrf();
    header('Location: ' . adminSupportHandlePost(), true, 303);
    exit;
}

renderAdminSupportPage($account, 'page');