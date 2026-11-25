<?php

// Add links here as each role's application routes become available.
return [
    'admin' => [],
    'doctor' => [
        ['id' => 'dashboard', 'label' => 'Dashboard', 'url' => '/doctor/index.php', 'icon' => 'layout-dashboard'],
        ['id' => 'appointments', 'label' => 'Appointments', 'url' => '/doctor/appointments.php', 'icon' => 'calendar-days'],
        ['id' => 'availability', 'label' => 'Availability', 'url' => '/doctor/availability.php', 'icon' => 'clock'],
        ['id' => 'consultations', 'label' => 'Consultations', 'url' => '/doctor/consultations.php', 'icon' => 'clipboard-list'],
        ['id' => 'profile', 'label' => 'My Profile', 'url' => '/doctor/profile.php', 'icon' => 'user-round'],
        ['id' => 'settings', 'label' => 'Settings', 'url' => '/doctor/settings.php', 'icon' => 'settings', 'utility' => true],
    ],
    'patient' => [],
    'receptionist' => [],
];
