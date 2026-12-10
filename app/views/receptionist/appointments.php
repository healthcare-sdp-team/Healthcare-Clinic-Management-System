<?php

declare(strict_types=1);

// Appointment list with date, doctor, service and status filters.

require_once __DIR__ . '/shell.php';

receptionPage('appointments', 'Appointments', static function (): void {
    $today = receptionToday();
    $from = receptionDateOr($_GET, 'from', $today->format('Y-m-d'));
    $to = receptionDateOr($_GET, 'to', $today->modify('+6 days')->format('Y-m-d'));
    $status = receptionEnum($_GET, 'status', RECEPTION_STATUSES);
    $doctor = availabilityUuid(receptionText($_GET, 'doctor', 40));
    $service = availabilityUuid(receptionText($_GET, 'service', 40));

    receptionExpireUnconfirmed();
    $data = receptionRpc('reception_list_appointments', [
        'p_from' => $from, 'p_to' => $to, 'p_doctor' => $doctor, 'p_service' => $service, 'p_status' => $status,
    ]);
    $options = static fn(array $items): array => ['' => 'All'] + array_column($items, 'name', 'id');

    ob_start();
    ?>
    <form class="av-card av-toolbar" method="get" action="/receptionist/appointments.php">
        <label>From <input type="date" name="from" value="<?= rcE($from) ?>" required></label>
        <label>To <input type="date" name="to" value="<?= rcE($to) ?>" required></label>
        <label>Doctor <select name="doctor"><?php availabilityOptions($options((array) $data['doctors']), (string) $doctor); ?></select></label>
        <label>Service <select name="service"><?php availabilityOptions($options((array) $data['services']), (string) $service); ?></select></label>
        <label>Status <select name="status"><?php availabilityOptions(['' => 'All'] + RECEPTION_STATUSES, (string) $status); ?></select></label>
        <?= availabilityButton('Filter') ?>
    </form>
    <?php
    $filters = (string) ob_get_clean();

    $rows = array_map(static fn(array $a): array => $a + [
        'date' => receptionLocal($a['starts_at'], 'D j M Y'),
        'time' => receptionLocal($a['starts_at'], 'H:i') . ' – ' . receptionLocal($a['ends_at'], 'H:i'),
    ], (array) $data['rows']);

    $table = renderTable([
        'id' => 'rc-appointments', 'mode' => 'client', 'title' => count($rows) . ' appointment(s)',
        'description' => 'Up to 1000 records. Times are clinic time.',
        'searchable' => true, 'sortable' => true, 'rows' => $rows,
        'pagination' => ['enabled' => true, 'pageSize' => 25, 'pageSizeOptions' => [25, 50, 100]],
        'columns' => [
            ['key' => 'date', 'label' => 'Date', 'sortable' => true], ['key' => 'time', 'label' => 'Time'],
            ['key' => 'code', 'label' => 'Reference', 'render' => static fn($v, array $row): string =>
                '<a href="/receptionist/appointment.php?id=' . rawurlencode((string) $row['id']) . '">' . rcE($row['code']) . '</a>'],
            ['key' => 'patient', 'label' => 'Patient', 'sortable' => true], ['key' => 'doctor', 'label' => 'Doctor', 'sortable' => true],
            ['key' => 'service', 'label' => 'Service', 'sortable' => true],
            ['key' => 'status', 'label' => 'Status', 'render' => static fn($v, array $row): string => rcBadge((string) $row['status'])],
        ],
        'emptyState' => ['title' => 'No appointments', 'description' => 'No bookings match these filters.'],
    ]);

    renderReceptionistPage('appointments', 'Appointments', 'Bookings at your clinic', $filters . $table);
});
