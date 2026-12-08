<?php

declare(strict_types=1);

// Receptionist dashboard. Included by public/receptionist/index.php after receptionGuard().

require_once __DIR__ . '/shell.php';
require_once __DIR__ . '/../../components/ui/stat-card.php';

receptionHandlePost('/receptionist/index.php', static function (string $action): string {
    $appointment = receptionUuidOrNull($_POST, 'appointment');
    if ($action !== 'remind' || $appointment === null) {
        throw new ReceptionActionError('The request was not valid.');
    }
    receptionWriteRpc('reception_remind_doctor', ['p_appointment' => $appointment]);
    return 'Reminder sent to the doctor.';
});

receptionPage('dashboard', 'Dashboard', static function (): void {
    receptionExpireUnconfirmed();
    $data = receptionDashboard();
    $counts = (array) ($data['counts'] ?? []);
    $count = static fn(string ...$statuses): string => (string) array_sum(array_map(static fn($s) => (int) ($counts[$s] ?? 0), $statuses));
    $needs = (array) $data['needs_action'];
    // Counted from the Inquiries list's own Open filter so the card and that list always agree.
    $openInquiries = count((array) receptionRpc('reception_list_inquiries', ['p_status' => 'open']));

    $cards = '<div class="av-stats rc-stats">'
        . renderStatCard(['label' => 'Today\'s bookings', 'value' => (string) count((array) $data['appointments']), 'icon' => 'calendar-days', 'color' => 'blue', 'href' => '/receptionist/appointments.php'])
        . renderStatCard(['label' => 'Confirmed today', 'value' => $count('confirmed'), 'icon' => 'calendar-check', 'color' => 'green'])
        . renderStatCard(['label' => 'Pending today', 'value' => $count('pending'), 'icon' => 'clock', 'color' => 'orange'])
        . renderStatCard(['label' => 'Cancelled or no-show today', 'value' => $count('cancelled', 'no_show'), 'icon' => 'calendar-x', 'color' => 'red'])
        . renderStatCard(['label' => 'Pending leave requests', 'value' => (string) (int) $data['pending_leave'], 'icon' => 'calendar-clock', 'color' => 'purple', 'href' => '/receptionist/time-off.php'])
        . renderStatCard(['label' => 'Open inquiries', 'value' => (string) $openInquiries, 'icon' => 'bell', 'color' => 'cyan', 'href' => '/receptionist/inquiries.php?status=open'])
        . '</div>';

    $openLink = static fn($v, array $row): string => '<a href="/receptionist/appointment.php?id=' . rawurlencode((string) $row['id']) . '">' . rcE($row['code']) . '</a>';

    $needsTable = $needs ? renderTable([
        'id' => 'rc-needs', 'mode' => 'client', 'title' => 'Needs action',
        'description' => 'Upcoming bookings whose doctor no longer offers the service here or is on approved leave: reschedule or cancel them. '
            . 'Bookings the doctor did not confirm before their start time were cancelled automatically: contact the patient to rebook.',
        'rows' => array_map(static fn(array $n): array => $n + ['when' => receptionLocal($n['starts_at'])], $needs),
        'columns' => [
            ['key' => 'code', 'label' => 'Reference', 'render' => $openLink],
            ['key' => 'when', 'label' => 'Appointment time'], ['key' => 'doctor', 'label' => 'Doctor'], ['key' => 'issue', 'label' => 'Issue'],
            // No receptionist booking flow exists: the link opens the doctor's free slots; the reference opens the patient's contact details.
            ['key' => 'kind', 'label' => 'Action', 'render' => static fn($v, array $n): string => ($n['kind'] ?? '') === 'expired'
                ? '<a href="/receptionist/schedules.php?doctor=' . rawurlencode((string) $n['doctor_id']) . '">Help patient rebook</a>' : ''],
        ],
    ]) : '';

    // Only the doctor can confirm; the clinic can only remind (one reminder per booking every 2 hours).
    $awaiting = (array) ($data['awaiting_confirmation'] ?? []);
    $awaitingTable = $awaiting ? renderTable([
        'id' => 'rc-awaiting', 'mode' => 'client', 'title' => 'Needs action: awaiting doctor confirmation',
        'description' => 'Pending bookings starting within 24 hours that the doctor has not confirmed yet.',
        'rows' => array_map(static fn(array $w): array => $w + ['when' => receptionLocal($w['starts_at'])], $awaiting),
        'columns' => [
            ['key' => 'code', 'label' => 'Reference', 'render' => $openLink],
            ['key' => 'when', 'label' => 'Appointment time'], ['key' => 'patient', 'label' => 'Patient'], ['key' => 'doctor', 'label' => 'Doctor'],
            ['key' => 'id', 'label' => 'Action', 'render' => static function ($v, array $w): string {
                $reminded = $w['reminded_at'] ? 'Reminded at ' . rcE(receptionLocal($w['reminded_at'], 'H:i')) : '';
                if (!$w['can_remind']) {
                    return '<span class="rc-muted">' . $reminded . '</span>';
                }
                return '<form method="post" class="rc-inline">' . receptionFormFields('remind', ['appointment' => $w['id']])
                    . availabilityButton('Remind doctor', 'secondary') . '</form>'
                    . ($reminded ? ' <span class="rc-muted">' . $reminded . '</span>' : '');
            }],
        ],
    ]) : '';

    $rows = array_map(static fn(array $a): array => [
        'id' => $a['id'],
        'time' => receptionLocal($a['starts_at'], 'H:i') . ' – ' . receptionLocal($a['ends_at'], 'H:i'),
        'code' => $a['code'], 'patient' => $a['patient'], 'doctor' => $a['doctor'], 'service' => $a['service'], 'status' => $a['status'],
    ], (array) $data['appointments']);

    $table = renderTable([
        'id' => 'rc-today', 'mode' => 'client', 'title' => 'Today\'s appointments',
        'description' => availabilityDate((string) $data['today'])->format('l, j F Y') . ' (clinic time)',
        'searchable' => true, 'sortable' => true, 'rows' => $rows,
        'columns' => [
            ['key' => 'time', 'label' => 'Time', 'sortable' => true],
            ['key' => 'code', 'label' => 'Reference', 'render' => $openLink],
            ['key' => 'patient', 'label' => 'Patient', 'sortable' => true],
            ['key' => 'doctor', 'label' => 'Doctor', 'sortable' => true],
            ['key' => 'service', 'label' => 'Service'],
            ['key' => 'status', 'label' => 'Status', 'render' => static fn($v, array $row): string => rcBadge((string) $row['status'])],
        ],
        'emptyState' => ['title' => 'No appointments today', 'description' => 'Bookings for today at this clinic will appear here.'],
    ]);

    renderReceptionistPage('dashboard', 'Dashboard', 'Today at ' . $data['clinic']['name'], $cards . $needsTable . $awaitingTable . $table);
});
