<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth-guard.php';

requireAccount('doctor');
require_once __DIR__ . '/../../app/views/doctor/shell.php';

renderDoctorPage(
    'profile',
    'My Profile',
    'View and manage your personal and professional profile information.',
    'Profile management is not available yet.'
);
