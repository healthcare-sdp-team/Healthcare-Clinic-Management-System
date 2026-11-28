<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth-guard.php';

requireAccount('admin');
header('Cache-Control: private, no-store');

require __DIR__ . '/../../app/views/admin/admin_dashboard.php';
