<?php

declare(strict_types=1);

// Doctors at this clinic. "Remove" ends the doctor's services here only; their account and other clinics are untouched.

require_once __DIR__ . '/shell.php';

receptionHandlePost('/receptionist/doctors.php', static function (string $action): string {
    $doctor = receptionUuidOrNull($_POST, 'doctor') ?? throw new ReceptionActionError('The request was not valid.');
    if ($action !== 'remove') {
        throw new ReceptionActionError('The request was not valid.');
    }
    receptionWriteRpc('reception_set_doctor_services', ['p_doctor' => $doctor, 'p_services' => []]);
    return 'Doctor removed from this clinic. Their account and any other clinics are unchanged.';
});

receptionPage('doctors', 'Doctors', static function (): void {
    $data = receptionRpc('reception_list_doctors');
    $rows = array_map(static fn(array $d): array => $d + [
        'service_names' => implode(', ', array_column((array) $d['services'], 'name')),
        'specialities' => implode(', ', (array) $d['specialisations']),
        'here' => $d['services'] ? ($d['account_status'] === 'active' ? 'active' : 'inactive') : 'removed',
    ], (array) $data['doctors']);

    $table = renderTable([
        'id' => 'rc-doctors', 'mode' => 'client', 'title' => 'Doctors at this clinic', 'searchable' => true, 'sortable' => true, 'rows' => $rows,
        'columns' => [
            ['key' => 'full_name', 'label' => 'Doctor', 'sortable' => true],
            ['key' => 'registration_number', 'label' => 'Registration no.'],
            ['key' => 'specialities', 'label' => 'Specialisations'],
            ['key' => 'service_names', 'label' => 'Services here'],
            ['key' => 'here', 'label' => 'Status', 'render' => static fn($v, array $r): string => rcBadge((string) $r['here'],
                ['active' => 'Active', 'inactive' => 'Account disabled', 'removed' => 'Removed'])
            ],
            ['key' => 'visibility', 'label' => 'Patient visibility', 'render' => static fn($v, array $r): string => $r['here'] === 'removed'
                ? '—' : rcVisibilityBadge((string) $r['visibility'])],
            ['key' => 'id', 'label' => 'Actions', 'render' => static function ($v, array $r): string {
                $edit = '<a href="/receptionist/doctor-form.php?id=' . rawurlencode((string) $r['id']) . '">'
                    . ($r['here'] === 'removed' ? 'Re-activate' : 'Edit services') . '</a>';
                if ($r['here'] === 'removed') {
                    return $edit;
                }
                return '<a href="/receptionist/doctor-review.php?id=' . rawurlencode((string) $r['id']) . '">Review</a> '
                    . $edit . ' <form method="post" class="rc-inline" data-confirm="Remove this doctor from your clinic? Future bookings and schedules here must be resolved first.">'
                    . receptionFormFields('remove', ['doctor' => $r['id']]) . availabilityButton('Remove', 'danger') . '</form>';
            }],
        ],
        'emptyState' => ['title' => 'No doctors yet', 'description' => 'Add a doctor to start taking bookings.'],
    ]);

    renderReceptionistPage('doctors', 'Doctors', 'Doctors working at your clinic', $table, [],
        '<a class="ui-btn ui-btn--primary ui-btn--medium" href="/receptionist/doctor-form.php">Add doctor</a>');
});
