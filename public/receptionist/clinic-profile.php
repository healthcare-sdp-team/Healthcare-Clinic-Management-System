<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth-guard.php';
require_once __DIR__ . '/../../app/views/receptionist/shell.php';

receptionGuard();

require __DIR__ . '/../../app/views/receptionist/clinic-profile.php';
