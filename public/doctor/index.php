<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth-guard.php';

requireAccount('doctor');
require_once __DIR__ . '/../../app/views/doctor/shell.php';

renderDoctorPage(
    'dashboard',
    'Dashboard',
    'View your daily appointments, upcoming consultations and schedule overview.',
    'Your schedule overview will be available when Doctor dashboard features are released.'
);

