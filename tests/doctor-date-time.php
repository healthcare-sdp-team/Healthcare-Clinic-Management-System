<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/services/doctor-dashboard-service.php';
require_once __DIR__ . '/../app/views/doctor/appointments.php';

function expectSame(mixed $expected, mixed $actual): void
{
    if ($expected !== $actual) {
        throw new RuntimeException('Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
}

function availabilityRpc(string $name, array $arguments): array
{
    expectSame('list_doctor_appointments', $name);
    $GLOBALS['requests'][] = $arguments;
    if (isset($arguments['calendar_month'])) {
        // The same adjacent day can appear in both month responses.
        return ['calendar' => [
            ['date' => '2026-12-31', 'status' => 'completed', 'count' => 2],
            ['date' => '2027-01-01', 'status' => 'confirmed', 'count' => 1],
        ]];
    }
    $page = $arguments['page_number'];
    return ['rows' => [['id' => (string) $page, 'appointment_start' => $page === 1
        ? '2027-01-01T00:30:00+05:30' : '2026-12-31T18:45:00Z']], 'page_size' => 1, 'total' => 2];
}

foreach (['UTC', 'Asia/Colombo', 'America/Los_Angeles'] as $environmentZone) {
    date_default_timezone_set($environmentZone);
    $beforeMidnight = doctorLocalTime('2026-12-31T18:29:59Z');
    $midnight = doctorLocalTime('2026-12-31T18:30:00Z');
    expectSame('2026-12-31 23:59:59', $beforeMidnight->format('Y-m-d H:i:s'));
    expectSame('2027-01-01T00:00:00+05:30', $midnight->format(DATE_ATOM));
    foreach (['2026-12-31T18:30:00+00:00', '2027-01-01T00:00:00+05:30', '2026-12-31T10:30:00-08:00'] as $timestamp) {
        expectSame($midnight->format(DATE_ATOM), doctorLocalTime($timestamp)->format(DATE_ATOM));
    }
    expectSame('2027-01-01', doctorCalendarDate(null, $midnight)->format('Y-m-d'));
    expectSame('2027-01-02', doctorCalendarDate(null, $midnight)->modify('+1 day')->format('Y-m-d'));
    expectSame('2027-01-01', doctorCalendarDate('2027-02-30', $midnight)->format('Y-m-d'));
    expectSame('2024-03-01T00:00:00+05:30', doctorCalendarDate('2024-02-29', $midnight)->modify('+1 day')->format(DATE_ATOM));
    expectSame(2, doctorLocalTime('2026-12-31')->diff(doctorLocalTime('2027-01-02'))->days);

    $appointment = ['status' => 'confirmed', 'appointment_start' => '2026-12-31T18:30:00+00:00',
        'grace_elapsed' => false, 'has_consultation' => false];
    expectSame(['cancelled'], doctorAppointmentActions($appointment, $beforeMidnight));
    expectSame([], doctorAppointmentActions($appointment, $midnight));

    $GLOBALS['requests'] = [];
    $today = doctorDashboardToday($midnight);
    expectSame(['2027-01-01', '2027-01-01'], array_column($GLOBALS['requests'], 'date_filter'));
    expectSame([1, 2], array_column($GLOBALS['requests'], 'page_number'));
    expectSame(['2', '1'], array_column($today['rows'], 'id'));
    expectSame('2027-01-01', $today['link_date']);

    $GLOBALS['requests'] = [];
    $analytics = doctorDashboardAnalytics('2026-12-31', '2027-01-02');
    expectSame(['2026-12-01', '2027-01-01'], array_column($GLOBALS['requests'], 'calendar_month'));
    expectSame(['2026-12-31' => 2, '2027-01-01' => 1, '2027-01-02' => 0], $analytics['trend']);
    expectSame(2, $analytics['status']['completed']);
}

foreach (['local', 'UTC', DOCTOR_CLINIC_TIME_ZONE] as $zone) {
    $calendar = renderCalendar(['timeZone' => $zone, 'initialDate' => '2027-01-01',
        'events' => [['title' => 'Appointments', 'start' => '2027-01-01', 'allDay' => true]]]);
    preg_match('~data-calendar-options>([^<]+)</script>~', $calendar, $config);
    $options = json_decode($config[1], true, flags: JSON_THROW_ON_ERROR);
    expectSame($zone, $options['timeZone']);
    expectSame('2027-01-01', $options['initialDate']);
    expectSame('2027-01-01', $options['events'][0]['start']);
}

echo "PASS Doctor dates, offsets, filters, pagination, analytics and calendar options across three time zones.\n";
