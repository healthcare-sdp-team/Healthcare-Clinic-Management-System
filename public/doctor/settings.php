<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth-guard.php';

requireAccount('doctor');
require_once __DIR__ . '/../../app/views/doctor/shell.php';

renderDoctorPage(
    'settings',
    'Settings',
    'Manage your account preferences and supported security settings.',
    'Account settings are not available yet.'
);
