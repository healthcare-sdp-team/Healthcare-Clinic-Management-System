<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth-guard.php';

requireAccount('doctor');
require_once __DIR__ . '/../../app/views/doctor/shell.php';

renderDoctorPage(
    'consultations',
    'Consultations',
    'Manage patient consultations and review authorised consultation records.',
    'Consultation management is not available yet.'
);
