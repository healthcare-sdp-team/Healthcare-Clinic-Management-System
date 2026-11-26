<?php

declare(strict_types=1);

// Temporary appointment information for patient module development.

return [
    [
        'reference' => 'APT-001',
        'doctor_id' => 1,
        'doctor' => 'Sample Doctor A',
        'specialisation' => 'General Medicine',
        'clinic' => 'Central Clinic',
        'date' => '30 Nov 2026',
        'time' => '10:00 AM',
        'fee' => 1500,
        'status' => 'Confirmed',
        'reason' => 'General health consultation.',
    ],
    [
        'reference' => 'APT-002',
        'doctor_id' => 2,
        'doctor' => 'Sample Doctor B',
        'specialisation' => 'Cardiology',
        'clinic' => 'City Clinic',
        'date' => '01 Dec 2026',
        'time' => '11:30 AM',
        'fee' => 2500,
        'status' => 'Pending',
        'reason' => 'Routine heart health consultation.',
    ],
    [
        'reference' => 'APT-003',
        'doctor_id' => 3,
        'doctor' => 'Sample Doctor C',
        'specialisation' => 'Dermatology',
        'clinic' => 'Central Clinic',
        'date' => '19 Nov 2026',
        'time' => '09:00 AM',
        'fee' => 2000,
        'status' => 'Completed',
        'reason' => 'Skin health consultation.',
    ],
    [
        'reference' => 'APT-004',
        'doctor_id' => 1,
        'doctor' => 'Sample Doctor A',
        'specialisation' => 'General Medicine',
        'clinic' => 'Central Clinic',
        'date' => '18 Nov 2026',
        'time' => '10:00 AM',
        'fee' => 1500,
        'status' => 'Completed',
        'reason' => 'Routine medical check-up.',
    ],
    [
        'reference' => 'APT-005',
        'doctor_id' => 4,
        'doctor' => 'Sample Doctor D',
        'specialisation' => 'Paediatrics',
        'clinic' => 'City Clinic',
        'date' => '21 Nov 2026',
        'time' => '03:00 PM',
        'fee' => 1800,
        'status' => 'Cancelled',
        'reason' => 'Routine child health consultation.',
    ],
];
