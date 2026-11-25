<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth-guard.php';

requireAccount('doctor');
require_once __DIR__ . '/../../app/views/doctor/shell.php';

renderDoctorPage(
    'availability',
    'Availability',
    'Manage your working hours, consultation schedules and appointment availability.',
    'Availability management is not available yet.'
);
