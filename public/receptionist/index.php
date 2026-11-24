<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth-guard.php';

$role = 'receptionist';
require __DIR__ . '/../../app/views/auth/role-destination.php';

