<?php

declare(strict_types=1);

// Doctors' schedules: slots (free, booked, blocked) and leave at this clinic, drawn with the shared calendar (FullCalendar).

require_once __DIR__ . '/shell.php';
require_once __DIR__ . '/../../components/ui/calendar.php';

receptionPage('schedules', 'Doctor schedules', static function (): void {
    $start = availabilityDate(receptionDateOr($_GET, 'week', receptionToday()->format('Y-m-d')));
    $start = $start->modify('-' . ((int) $start->format('N') - 1) . ' days');
    $end = $start->modify('+6 days'); // one week: the calendar's own navigation is off, so it must match the fetched range
    $doctor = availabilityUuid(receptionText($_GET, 'doctor', 40));
    $data = receptionRpc('reception_schedule', ['p_from' => $start->format('Y-m-d'), 'p_to' => $end->format('Y-m-d'), 'p_doctor' => $doctor]);

    $events = [];
    foreach ((array) $data['slots'] as $s) {
        $label = match ($s['status']) {
            'booked' => 'Booked' . ($s['appointment_code'] ? ' ' . $s['appointment_code'] : ''),
            'blocked' => 'Blocked', 'held' => 'Held', default => 'Free',
        };
        $events[] = ['id' => $s['id'], 'title' => ($doctor ? '' : $s['doctor'] . ': ') . $label, 'start' => $s['starts_at'], 'end' => $s['ends_at'],
            'status' => $s['status'], 'info' => $s['appointment_id'] ? ['url' => '/receptionist/appointment.php?id=' . $s['appointment_id']] : null];
    }
    foreach ((array) $data['leave'] as $l) {
        $events[] = ['title' => $l['doctor'] . ': ' . ($l['status'] === 'approved' ? 'On leave' : 'Leave requested'),
            'start' => $l['start_date'], 'end' => availabilityDate($l['end_date'])->modify('+1 day')->format('Y-m-d'),
            'allDay' => true, 'status' => $l['status'] === 'approved' ? 'approved leave' : 'pending leave'];
    }

    ob_start();
    ?>
    <form class="av-card av-toolbar" method="get" action="/receptionist/schedules.php">
        <label>Doctor <select name="doctor"><?php availabilityOptions(['' => 'All doctors'] + array_column((array) $data['doctors'], 'name', 'id'), (string) $doctor); ?></select></label>
        <label>Week of <input type="date" name="week" value="<?= rcE($start->format('Y-m-d')) ?>"></label>
        <?= availabilityButton('Show', 'secondary') ?>
        <span class="av-inline">
            <a href="?<?= rcE(http_build_query(['doctor' => $doctor, 'week' => $start->modify('-7 days')->format('Y-m-d')])) ?>">← Previous week</a>
            <a href="?<?= rcE(http_build_query(['doctor' => $doctor, 'week' => $start->modify('+7 days')->format('Y-m-d')])) ?>">Next week →</a>
        </span>
    </form>
    <section class="av-card rc-schedule">
        <p class="rc-muted"><?= rcE($start->format('j M') . ' – ' . $end->format('j M Y')) ?> (clinic time). Select a booked slot to open the booking.</p>
        <?= renderCalendar(['events' => $events, 'initialDate' => $start->format('Y-m-d'), 'initialView' => 'listWeek',
            'views' => ['listWeek', 'timeGridWeek'], 'timeZone' => 'Asia/Colombo', 'navigation' => false, 'todayButton' => false]) ?>
    </section>
    <?php
    renderReceptionistPage('schedules', 'Doctor schedules', 'Availability, bookings and leave', (string) ob_get_clean(),
        renderCalendarAssets('/assets'));
});
