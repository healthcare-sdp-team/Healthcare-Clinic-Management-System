<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth-guard.php';

$account = requireAccount('admin');
header('Cache-Control: private, no-store');

require_once __DIR__ . '/../../app/services/admin-profile-service.php';
require_once __DIR__ . '/../../app/views/admin/profile.php';

// Server-side gate: system administrators only, and only their own profile.
if (!adminUsersIsSystemAdmin()) {
    http_response_code(403);
    renderAdminProfilePage($account, 'denied');
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    AuthService::verifyCsrf();
    header('Location: ' . adminProfileHandlePost($account), true, 303);
    exit;
}

renderAdminProfilePage($account, 'page');