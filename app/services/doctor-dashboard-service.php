<?php

declare(strict_types=1);

function doctorDashboardProfile(string $accountId): ?array
{
    return availabilityRows('doctor_profiles', [
        'select' => 'id,full_name,specialisations,profile_picture_path',
        'account_id' => 'eq.' . $accountId,
    ])[0] ?? null;
}

function doctorDashboardNotificationScope(string $accountId): array
{
    return ['recipient_id' => 'eq.' . $accountId, 'reference_type' => 'eq.appointment'];
}

function doctorDashboardUnread(array $scope): int
{
    $range = null;
    SupabaseClient::fromEnvironment()->request(
        'HEAD', '/rest/v1/notifications?' . http_build_query($scope + ['select' => 'id', 'is_read' => 'eq.false']),
        null, $_SESSION['auth']['access'], 'count=exact', $range
    );
    if (!is_string($range) || !preg_match('~/([0-9]+)$~D', $range, $matches)) {
        throw new SupabaseException('Unread notification count unavailable');
    }
    return (int) $matches[1];
}

function doctorDashboardToday(DateTimeImmutable $now): array
{
    $rows = [];
    $utc = $now->setTimezone(new DateTimeZone('UTC'));
    // A clinic's local date falls between the dates at UTC-12 and UTC+14.
    $firstDate = $utc->modify('-12 hours')->setTime(0, 0);
    $lastDate = $utc->modify('+14 hours')->setTime(0, 0);
    $appDate = $now->format('Y-m-d');
    $linkDate = $appDate;
    for ($day = $firstDate; $day <= $lastDate; $day = $day->modify('+1 day')) {
        $date = $day->format('Y-m-d');
        for ($page = 1; ; $page++) {
            $result = availabilityRpc('list_doctor_appointments', [
                'date_filter' => $date, 'descending' => false, 'page_number' => $page, 'page_size' => 50,
            ]);
            foreach ($result['rows'] as $appointment) {
                $localToday = $now->setTimezone(new DateTimeZone($appointment['timezone']))->format('Y-m-d');
                if ($date === $localToday) {
                    $rows[$appointment['id']] = $appointment;
                }
                if (($date === $localToday) !== ($date === $appDate)) {
                    $linkDate = null;
                }
            }
            if ($page * $result['page_size'] >= $result['total']) {
                break;
            }
        }
    }
    usort($rows, static fn(array $a, array $b): int =>
        [new DateTimeImmutable($a['appointment_start']), $a['id']]
        <=> [new DateTimeImmutable($b['appointment_start']), $b['id']]);
    return ['rows' => $rows, 'link_date' => $linkDate];
}

function doctorDashboardUpcoming(string $doctorId, DateTimeImmutable $now): array
{
    $identities = availabilityRequest('GET', 'appointments?' . http_build_query([
        'select' => 'id,consultations()', 'consultations' => 'is.null',
        'doctor_id' => 'eq.' . $doctorId, 'status' => 'in.(pending,confirmed)',
        'appointment_start' => 'gt.' . $now->format(DATE_ATOM), 'order' => 'appointment_start,id', 'limit' => 5,
    ]));
    $rows = [];
    foreach ($identities as $identity) {
        // Reuse the doctor's booking projection for patient names, which patient-profile RLS protects.
        $result = availabilityRpc('list_doctor_appointments', ['search_text' => $identity['id'], 'page_size' => 1]);
        $row = $result['rows'][0] ?? null;
        if ($row !== null && $row['id'] === $identity['id'] && in_array($row['status'], ['pending', 'confirmed'], true)
            && !$row['has_consultation'] && new DateTimeImmutable($row['appointment_start']) > $now) {
            $rows[] = $row;
        }
    }
    return $rows;
}

function doctorDashboardAnalytics(string $start, string $end): array
{
    $startDate = availabilityDate($start);
    $endDate = availabilityDate($end);
    $trend = [];
    for ($day = $startDate; $day <= $endDate; $day = $day->modify('+1 day')) {
        $trend[$day->format('Y-m-d')] = 0;
    }
    $status = array_fill_keys(array_keys(doctorAppointmentStatuses()), 0);
    for ($month = $startDate->modify('first day of this month');
        $month <= $endDate; $month = $month->modify('+1 month')) {
        $key = $month->format('Y-m');
        $result = availabilityRpc('list_doctor_appointments', [
            'calendar_month' => $month->format('Y-m-d'), 'page_size' => 1,
        ]);
        foreach ($result['calendar'] as $day) {
            // The calendar projection includes adjacent days. Count each date in its own month.
            if (isset($trend[$day['date']]) && str_starts_with($day['date'], $key . '-')) {
                $trend[$day['date']] += (int) $day['count'];
                $status[$day['status']] += (int) $day['count'];
            }
        }
    }
    return ['trend' => $trend, 'status' => $status];
}

function doctorDashboardAvailability(string $doctorId, DateTimeImmutable $now): array
{
    $scope = ['doctor_id' => 'eq.' . $doctorId];
    $clinics = [];
    foreach (availabilityRows('doctor_clinic_assignments', $scope + [
        'select' => 'id,clinic_services!inner(clinics!inner(id,name,timezone),healthcare_services!inner(id))',
        'status' => 'eq.active', 'clinic_services.status' => 'eq.active',
        'clinic_services.clinics.status' => 'eq.active', 'clinic_services.healthcare_services.status' => 'eq.active',
    ]) as $assignment) {
        $clinic = $assignment['clinic_services']['clinics'];
        $clinics[$clinic['id']] = $clinic;
    }
    if (!$clinics) {
        return [];
    }

    $schedules = [];
    foreach (availabilityRows('doctor_schedules', $scope + [
        'select' => 'id,clinic_id,schedule_date,day_of_week,start_time,end_time,is_working',
        'is_active' => 'eq.true', 'order' => 'start_time,id',
        'or' => '(schedule_date.is.null,and(schedule_date.gte.' . $now->modify('-1 day')->format('Y-m-d')
            . ',schedule_date.lte.' . $now->modify('+1 day')->format('Y-m-d') . '))',
    ]) as $schedule) {
        $schedules[$schedule['clinic_id']][$schedule['schedule_date'] ?? $schedule['day_of_week']][] = $schedule;
    }
    $leaves = availabilityRows('doctor_leaves', $scope + [
        'select' => 'id,clinic_id,start_date,end_date', 'status' => 'in.(active,approved)',
        'start_date' => 'lte.' . $now->modify('+1 day')->format('Y-m-d'),
        'end_date' => 'gte.' . $now->modify('-1 day')->format('Y-m-d'),
    ]);
    $windows = [];
    foreach ($clinics as $id => &$clinic) {
        $local = $now->setTimezone(new DateTimeZone($clinic['timezone']));
        $date = $local->format('Y-m-d');
        $hours = $schedules[$id][$date] ?? $schedules[$id][$local->format('N')] ?? [];
        $clinic['hours'] = array_values(array_filter($hours, static fn(array $row): bool => $row['is_working']));
        $clinic['date'] = $date;
        $localTime = $local->format('H:i:s');
        $clinic['status'] = match (true) {
            !$clinic['hours'] => 'Not scheduled',
            max(array_column($clinic['hours'], 'end_time')) <= $localTime => 'Working hours ended',
            default => 'Scheduled',
        };
        foreach ($leaves as $leave) {
            if (($leave['clinic_id'] === null || $leave['clinic_id'] === $id)
                && $leave['start_date'] <= $date && $leave['end_date'] >= $date) {
                $clinic['status'] = 'On leave';
                break;
            }
        }
        $clinic['counts'] = array_fill_keys(['available', 'booked', 'held', 'blocked', 'expired'], 0);
        $midnight = $local->setTime(0, 0);
        $windows[] = 'and(clinic_id.eq.' . $id . ',start_at.gte.' . $midnight->format(DATE_ATOM)
            . ',start_at.lt.' . $midnight->modify('+1 day')->format(DATE_ATOM) . ')';
    }
    unset($clinic);
    foreach (availabilityRows('appointment_slots', $scope + [
        'select' => 'id,clinic_id,start_at,status,hold_expires_at',
        'or' => '(' . implode(',', $windows) . ')', 'order' => 'start_at,id',
    ]) as $slot) {
        $status = $slot['status'];
        if (($status === 'available' && new DateTimeImmutable($slot['start_at']) <= $now)
            || ($status === 'held' && (new DateTimeImmutable($slot['start_at']) <= $now
                || new DateTimeImmutable($slot['hold_expires_at']) <= $now))) {
            $status = 'expired';
        }
        $clinics[$slot['clinic_id']]['counts'][$status]++;
    }
    uasort($clinics, static fn(array $a, array $b): int => strcasecmp($a['name'], $b['name']));
    return $clinics;
}
