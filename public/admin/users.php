<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth-guard.php';

$account = requireAccount('admin');
header('Cache-Control: private, no-store');

require_once __DIR__ . '/../../app/services/admin-user-service.php';
require_once __DIR__ . '/../../app/views/admin/users.php';

// Server-side gate: only system administrators may use this module (page, details and every action).
if (!adminUsersIsSystemAdmin()) {
    http_response_code(403);
    renderAdminUsersPage('denied');
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    AuthService::verifyCsrf();
    $redirect = adminUsersHandlePost($account);
    if ($redirect !== null) {
        header('Location: ' . $redirect, true, 303);
        exit;
    }
    // Validation errors: fall through and show the same form again.
}

renderAdminUsersPage('page');