<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth-guard.php';

requireAccount('doctor');
require_once __DIR__ . '/../../app/views/doctor/shell.php';

renderDoctorPage(
    'appointments',
    'Appointments',
    'View and manage appointments assigned to you.',
    'Appointment management is not available yet.'
);
