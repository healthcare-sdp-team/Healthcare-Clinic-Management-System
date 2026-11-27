<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/auth-guard.php';
requireAccount('doctor');
header('Cache-Control: private, no-store');
require_once __DIR__ . '/../../app/views/availability-shared.php';
require_once __DIR__ . '/../../app/views/doctor/appointments.php';

$error = null;
ob_start();
try {
    $data = availabilityRpc('list_doctor_appointments', ['summary_only' => true]);
    renderDoctorAppointmentStatistics($data['statistics']);
    echo '<p><a href="/doctor/appointments.php">View appointments</a></p>';
} catch (SupabaseException) {
    ob_clean();
    $error = 'Appointment summary is currently unavailable.';
    echo '<p><a href="/doctor/appointments.php">View appointments</a></p>';
}

availabilityShell('doctor', 'dashboard', 'Dashboard', 'View your daily appointments, upcoming consultations and schedule overview.', ob_get_clean(), $error);
