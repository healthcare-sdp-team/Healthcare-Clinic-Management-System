<?php

// Navigation links for each application role.

return [

    // Admin navigation
    'admin' => [
        ['id' => 'dashboard', 'label' => 'System Activity', 'url' => '/admin/index.php', 'icon' => 'layout-dashboard'],
        ['id' => 'users', 'label' => 'Manage Users', 'url' => '/admin/users.php', 'icon' => 'users'],
        ['id' => 'insights', 'label' => 'Operational Insights', 'url' => '/admin/reports.php', 'icon' => 'clipboard-list'],
        ['id' => 'support', 'label' => 'Support Inbox', 'url' => '/admin/support.php', 'icon' => 'inbox'],
        ['id' => 'notifications', 'label' => 'Notifications', 'url' => '/admin/notifications.php', 'icon' => 'bell'],
        ['id' => 'profile', 'label' => 'My Profile', 'url' => '/admin/profile.php', 'icon' => 'user-round'],
    ],

    // Doctor navigation
    'doctor' => [
        [
            'id' => 'dashboard',
            'label' => 'Dashboard',
            'url' => '/doctor/index.php',
            'icon' => 'layout-dashboard',
        ],
        [
            'id' => 'appointments',
            'label' => 'Appointments',
            'url' => '/doctor/appointments.php',
            'icon' => 'calendar-days',
        ],
        [
            'id' => 'availability',
            'label' => 'Availability',
            'url' => '/doctor/availability.php',
            'icon' => 'clock',
        ],
        [
            'id' => 'consultations',
            'label' => 'Consultations',
            'url' => '/doctor/consultations.php',
            'icon' => 'clipboard-list',
        ],
        [
            'id' => 'profile',
            'label' => 'My Profile',
            'url' => '/doctor/profile.php',
            'icon' => 'user-round',
        ],
    ],

    // Patient navigation
    'patient' => [
        [
            'label' => 'Patient Portal',
            'children' => [
                [
                    'id' => 'dashboard',
                    'label' => 'Dashboard',
                    'url' => '/patient/index.php',
                    'icon' => 'layout-dashboard',
                ],
                [
                    'id' => 'doctors',
                    'label' => 'Find Doctors',
                    'url' => '/patient/doctors.php',
                    'icon' => 'stethoscope',
                ],
                [
                    'id' => 'appointments',
                    'label' => 'My Appointments',
                    'url' => '/patient/appointments.php',
                    'icon' => 'calendar',
                ],
            ],
        ],
    ],

    // Receptionist navigation
    'receptionist' => [],

];
