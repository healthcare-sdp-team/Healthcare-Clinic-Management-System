<?php

declare(strict_types=1);

require_once __DIR__ . '/../components/ui/calendar.php';

const DOCTOR_CLINIC_TIME_ZONE = 'Asia/Colombo';

function doctorLocalTime(string $timestamp = 'now'): DateTimeImmutable
{
    $zone = new DateTimeZone(DOCTOR_CLINIC_TIME_ZONE);
    return (new DateTimeImmutable($timestamp, $zone))->setTimezone($zone);
}

function doctorCalendarDate(?string $day, DateTimeImmutable $now): DateTimeImmutable
{
    $date = calendarDate($day, true);
    return ($date === null ? $now->setTimezone(new DateTimeZone(DOCTOR_CLINIC_TIME_ZONE)) : doctorLocalTime($date))
        ->setTime(0, 0);
}
