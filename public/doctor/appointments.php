<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth-guard.php';
requireAccount('doctor');
header('Cache-Control: private, no-store');
header('Referrer-Policy: no-referrer');
require_once __DIR__ . '/../../app/views/availability-shared.php';
require_once __DIR__ . '/../../app/views/doctor/appointments.php';

$path = '/doctor/appointments.php';
$labels = doctorAppointmentStatuses();
$view = availabilityQuery('view') === 'calendar' ? 'calendar' : 'table';
$calendarView = availabilityQuery('calendarView', 'dayGridMonth');
$now = doctorLocalTime();
$today = doctorCalendarDate(null, $now);
$date = calendarDate(availabilityQuery('date'), true);
preg_match('/\A.{0,100}/us', trim(availabilityQuery('q')), $search);
$month = doctorCalendarDate(calendarDate(availabilityQuery('month'), true) ?? $date, $now)->modify('first day of this month');
if ($view === 'calendar' && ($date === null || substr($date, 0, 7) !== $month->format('Y-m'))) {
    $date = $month->format('Y-m') === $today->format('Y-m') ? $today->format('Y-m-d') : $month->format('Y-m-d');
}
$query = [
    'view' => $view,
    'q' => $search[0] ?? '',
    'status' => isset($labels[availabilityQuery('status')]) ? availabilityQuery('status') : '',
    'clinic' => availabilityUuid(availabilityQuery('clinic')) ?? '',
    'type' => availabilityUuid(availabilityQuery('type')) ?? '',
    'date' => $date ?? '',
    'month' => $view === 'calendar' ? $month->format('Y-m-d') : '',
    'calendarView' => $view === 'calendar' && in_array($calendarView, ['dayGridMonth', 'dayGridWeek', 'dayGridDay'], true)
        ? $calendarView : '',
    'sort' => in_array(availabilityQuery('sort'), ['code', 'patient'], true) ? availabilityQuery('sort') : 'date',
    'direction' => availabilityQuery('direction') === 'asc' ? 'asc' : 'desc',
    'page' => max(1, (int) availabilityQuery('page', '1')),
    'pageSize' => (int) availabilityQuery('pageSize', '10'),
];
if (!in_array($query['pageSize'], [10, 25, 50], true)) {
    $query['pageSize'] = 10;
}
$url = static fn(array $changes = []): string => $path . '?' . http_build_query(
    array_filter(array_replace($query, $changes), static fn($value) => $value !== '' && $value !== null)
);
$id = availabilityUuid(availabilityQuery('appointment'));
$error = null;
$confirm = availabilityQuery('confirm');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    AuthService::verifyCsrf();
    $action = availabilityField('action');
    $reason = availabilityField('reason');
    $version = filter_var(availabilityField('version'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($id === null || $version === false || !isset(doctorAppointmentActionLabels()[$action])
        || ($action === 'cancelled' && (!preg_match('/\S/u', $reason) || !preg_match('/\A.{1,500}\z/us', $reason)))) {
        $error = 'Check the appointment and enter a cancellation reason of up to 500 characters when cancelling.';
    } else {
        try {
            availabilityRpc('change_doctor_appointment_status', [
                'appointment' => $id, 'expected_version' => $version, 'next_status' => $action,
                'reason' => $action === 'cancelled' ? $reason : null,
            ]);
            $_SESSION['availability_notice'] = match ($action) {
                'confirmed' => 'Appointment confirmed.',
                'cancelled' => 'Appointment cancelled.',
                'no_show' => 'Appointment marked as no-show.',
            };
            authRedirect($url(['appointment' => $id]));
        } catch (SupabaseException $failure) {
            $error = match ($failure->apiCode) {
                '42501' => 'Appointment unavailable.',
                '40001' => 'This appointment has changed. Review the latest details before trying again.',
                '22023', '23514' => 'This action is no longer available. Review the current appointment details.',
                default => 'The appointment could not be updated. Please try again.',
            };
        }
    }
}

ob_start();
try {
    if ($id !== null) {
        $appointment = availabilityRpc('get_doctor_appointment_details', ['appointment' => $id]);
        if (!$appointment) {
            http_response_code(404);
            echo renderCard(['content' => '<h2>Appointment unavailable</h2><p><a href="' . dashboardEscape($url())
                . '">Back to appointments</a></p>']);
        } else {
            $history = [];
            $historyError = false;
            try {
                $history = array_filter(availabilityRpc('list_doctor_care_history', ['appointment' => $id]),
                    static fn(array $visit): bool => $visit['consultation_code'] !== $appointment['consultation_code']);
            } catch (SupabaseException) {
                $historyError = true;
            }
            renderDoctorAppointmentDetails($appointment, $history, $historyError, $url, $confirm, $now);
        }
    } else {
        $data = availabilityRpc('list_doctor_appointments', [
            'search_text' => $query['q'] === '' ? null : $query['q'], 'status_filter' => $query['status'] ?: null,
            'clinic_filter' => $query['clinic'] ?: null, 'type_filter' => $query['type'] ?: null,
            'date_filter' => $date, 'calendar_month' => $query['month'] ?: null,
            'sort_key' => $query['sort'], 'descending' => $query['direction'] === 'desc',
            'page_number' => $query['page'], 'page_size' => $query['pageSize'],
        ]);
        renderDoctorAppointments($data, $query, $url, $month, $today, $now);
    }
} catch (SupabaseException) {
    ob_clean();
    http_response_code(503);
    $error = 'Appointment information is currently unavailable.';
    echo renderCard(['content' => '<p><a href="' . dashboardEscape($url(['appointment' => $id]))
        . '">Reload appointment information</a></p>']);
}

availabilityShell('doctor', 'appointments', 'Appointments', 'Review your bookings and manage patient attendance.',
    ob_get_clean(), $error, $id === null && $query['view'] === 'calendar' ? ['calendar-js'] : []);
