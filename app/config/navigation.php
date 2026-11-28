<?php

// Add links here as each role's application routes become available.
return [
    'admin' => [
        ['id' => 'dashboard', 'label' => 'System Activity', 'url' => '/admin/index.php', 'icon' => 'layout-dashboard'],
        ['id' => 'profile', 'label' => 'Profile', 'url' => '/admin/profile.php', 'icon' => 'user-round'],
        ['id' => 'users', 'label' => 'Manage Users', 'url' => '/admin/users.php', 'icon' => 'users'],
        ['id' => 'insights', 'label' => 'Operational Insights', 'url' => '/admin/insights.php', 'icon' => 'clipboard-list'],
    ],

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
        [
            'id' => 'settings',
            'label' => 'Settings',
            'url' => '/doctor/settings.php',
            'icon' => 'settings',
            'utility' => true,
        ],
    ],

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
                    'id' => 'booking',
                    'label' => 'Book an Appointment',
                    'url' => '/patient/book-appointment.php',
                    'icon' => 'calendar-plus',
                ],
                [
                    'id' => 'appointments',
                    'label' => 'My Appointments',
                    'url' => '/patient/appointments.php',
                    'icon' => 'calendar-days',
                ],
            ],
        ],
    ],

    'receptionist' => [],
];
