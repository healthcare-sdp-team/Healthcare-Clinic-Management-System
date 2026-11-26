<?php

declare(strict_types=1);

// Temporary doctor information for patient module development.

return [
    [
        'id' => 1,
        'name' => 'Sample Doctor A',
        'specialisation' => 'General Medicine',
        'clinic' => 'Central Clinic',
        'qualification' => 'MBBS',
        'experience' => 5,
        'fee' => 1500,
        'about' => 'Provides general medical consultations and healthcare services for patients.',
        'sessions' => [
            [
                'day' => 'Monday',
                'time' => '09:00 AM - 12:00 PM',
            ],
            [
                'day' => 'Wednesday',
                'time' => '09:00 AM - 12:00 PM',
            ],
            [
                'day' => 'Friday',
                'time' => '02:00 PM - 05:00 PM',
            ],
        ],
    ],
    [
        'id' => 2,
        'name' => 'Sample Doctor B',
        'specialisation' => 'Cardiology',
        'clinic' => 'City Clinic',
        'qualification' => 'MBBS, MD',
        'experience' => 8,
        'fee' => 2500,
        'about' => 'Provides specialist consultations related to heart health and cardiovascular conditions.',
        'sessions' => [
            [
                'day' => 'Tuesday',
                'time' => '09:00 AM - 12:00 PM',
            ],
            [
                'day' => 'Thursday',
                'time' => '02:00 PM - 05:00 PM',
            ],
            [
                'day' => 'Saturday',
                'time' => '09:00 AM - 12:00 PM',
            ],
        ],
    ],
    [
        'id' => 3,
        'name' => 'Sample Doctor C',
        'specialisation' => 'Dermatology',
        'clinic' => 'Central Clinic',
        'qualification' => 'MBBS, MD',
        'experience' => 6,
        'fee' => 2000,
        'about' => 'Provides consultations for skin conditions and general dermatological healthcare.',
        'sessions' => [
            [
                'day' => 'Monday',
                'time' => '02:00 PM - 05:00 PM',
            ],
            [
                'day' => 'Thursday',
                'time' => '09:00 AM - 12:00 PM',
            ],
        ],
    ],
    [
        'id' => 4,
        'name' => 'Sample Doctor D',
        'specialisation' => 'Paediatrics',
        'clinic' => 'City Clinic',
        'qualification' => 'MBBS, MD',
        'experience' => 7,
        'fee' => 1800,
        'about' => 'Provides medical consultations and healthcare services for infants and children.',
        'sessions' => [
            [
                'day' => 'Wednesday',
                'time' => '09:00 AM - 12:00 PM',
            ],
            [
                'day' => 'Friday',
                'time' => '09:00 AM - 12:00 PM',
            ],
            [
                'day' => 'Saturday',
                'time' => '02:00 PM - 05:00 PM',
            ],
        ],
    ],
];