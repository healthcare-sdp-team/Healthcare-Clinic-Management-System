<?php

return [
    [
        'label' => 'Patient Portal',
        'children' => [
            ['id' => 'dashboard', 'label' => 'Dashboard', 'icon' => 'layout-dashboard', 'url' => '/patient/index.php'],
            ['id' => 'services', 'label' => 'Healthcare Services', 'icon' => 'heart-pulse', 'url' => '/patient/services.php'],
            ['id' => 'doctors', 'label' => 'Find Doctors', 'icon' => 'stethoscope', 'url' => '/patient/doctors.php'],
            ['id' => 'appointments', 'label' => 'My Appointments', 'icon' => 'calendar-days', 'url' => '/patient/appointments.php'],
            ['id' => 'notifications', 'label' => 'Notifications', 'icon' => 'bell', 'url' => '/patient/notifications.php'],
            ['id' => 'consultations', 'label' => 'Consultations', 'icon' => 'clipboard-list', 'url' => '/patient/consultations.php'],
            ['id' => 'profile', 'label' => 'My Profile', 'icon' => 'user-round', 'url' => '/patient/profile.php'],
            ['id' => 'support', 'label' => 'Support Centre', 'icon' => 'circle-help', 'url' => '/patient/support.php', 'children' => [
                ['id' => 'submit-support-request', 'label' => 'Submit Support Request', 'icon' => 'message-square-plus', 'url' => '/patient/submit-support-request.php'],
                ['id' => 'my-support-requests', 'label' => 'My Support Requests', 'icon' => 'folder-open', 'url' => '/patient/my-support-requests.php'],
            ]],
        ],
    ],
];
