<?php

// Add links here as each role's application routes become available.
return [
    'admin' => [],
    'doctor' => [],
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
            ],
        ],
    ],
    'receptionist' => [],
];
