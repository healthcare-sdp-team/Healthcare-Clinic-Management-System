<?php

declare(strict_types=1);

require_once __DIR__ . '/supabase-client.php';

final class PatientService
{
    private SupabaseClient $client;

    private string $accessToken;

    private string $accountId;

    public function __construct(array $account)
    {
        $session = $_SESSION['auth'] ?? [];

        if (
            ($account['role'] ?? null) !== 'patient' ||
            ($account['status'] ?? null) !== 'active' ||
            ($account['must_change_password'] ?? true) !== false ||
            empty($account['id']) ||
            !is_string($session['access'] ?? null) ||
            $session['access'] === '' ||
            ($session['id'] ?? null) !== $account['id']
        ) {
            throw new RuntimeException(
                'Patient authentication required.'
            );
        }

        $this->client = SupabaseClient::fromEnvironment();

        $this->accessToken = $session['access'];

        $this->accountId = $account['id'];
    }

    // Get the authenticated patient's profile.
    public function getProfile(): ?array
    {
        $query = http_build_query([
            'select' => implode(',', [
                'id',
                'account_id',
                'patient_code',
                'full_name',
                'contact_number',
            ]),
            'account_id' => 'eq.' . $this->accountId,
            'limit' => 2,
        ], '', '&', PHP_QUERY_RFC3986);

        $profiles = $this->client->request(
            'GET',
            '/rest/v1/patient_profiles?' . $query,
            null,
            $this->accessToken
        );

        if (!is_array($profiles)) {
            throw new SupabaseException(
                'Invalid patient profile response.'
            );
        }

        if (count($profiles) > 1) {
            throw new RuntimeException(
                'Multiple patient profiles were found.'
            );
        }

        return $profiles[0] ?? null;
    }

    // Get the authenticated patient's appointments.
    public function getAppointments(): array
    {
        $profile = $this->getProfile();

        if ($profile === null) {
            return [];
        }

        $query = http_build_query([
            'select' => implode(',', [
                'id',
                'appointment_code',
                'patient_id',
                'doctor_id',
                'clinic_id',
                'clinic_service_id',
                'slot_id',
                'appointment_start',
                'appointment_end',
                'booking_reason',
                'status',
                'version',
                'created_at',
            ]),
            'patient_id' => 'eq.' . $profile['id'],
            'order' => 'appointment_start.desc,id.asc',
        ], '', '&', PHP_QUERY_RFC3986);

        $appointments = $this->client->request(
            'GET',
            '/rest/v1/appointments?' . $query,
            null,
            $this->accessToken
        );

        if (!is_array($appointments)) {
            throw new SupabaseException(
                'Invalid appointment response.'
            );
        }

        return $appointments;
    }

    // Get the patient's recent notifications.
    public function getNotifications(int $limit = 5): array
    {
        $limit = max(1, min($limit, 50));

        $query = http_build_query([
            'select' => implode(',', [
                'id',
                'type',
                'title',
                'message',
                'is_read',
                'created_at',
            ]),
            'recipient_id' => 'eq.' . $this->accountId,
            'order' => 'created_at.desc,id.asc',
            'limit' => $limit,
        ], '', '&', PHP_QUERY_RFC3986);

        $notifications = $this->client->request(
            'GET',
            '/rest/v1/notifications?' . $query,
            null,
            $this->accessToken
        );

        if (!is_array($notifications)) {
            throw new SupabaseException(
                'Invalid notification response.'
            );
        }

        return $notifications;
    }

    // Get doctors available in the patient directory.
    public function getDoctors(): array
    {
        $doctors = [];
        $afterCode = '';
        $pageSize = 100;
        $seenCodes = [];

        do {
            $result = $this->client->request(
                'POST',
                '/rest/v1/rpc/list_public_doctors',
                [
                    'after_code' => $afterCode,
                    'page_size' => $pageSize,
                ],
                $this->accessToken
            );

            if (!is_array($result) || !array_is_list($result)) {
                throw new SupabaseException(
                    'Invalid doctor directory response.'
                );
            }

            if (empty($result)) {
                break;
            }

            $doctors = array_merge($doctors, $result);

            $lastDoctor = $result[count($result) - 1];

            $nextCode = $lastDoctor['doctor_code'] ?? '';

            if (
                !is_string($nextCode) ||
                $nextCode === '' ||
                $nextCode === $afterCode ||
                isset($seenCodes[$nextCode])
            ) {
                throw new RuntimeException(
                    'Invalid doctor directory pagination.'
                );
            }

            $seenCodes[$nextCode] = true;

            $afterCode = $nextCode;

        } while (count($result) === $pageSize);

        return $doctors;
    }

    // Get a single doctor using the doctor code.
    public function getDoctorByCode(string $doctorCode): ?array
    {
        $doctorCode = trim($doctorCode);

        if ($doctorCode === '' || strlen($doctorCode) > 100) {
            return null;
        }

        $doctors = $this->getDoctors();

        foreach ($doctors as $doctor) {

            if (($doctor['doctor_code'] ?? '') === $doctorCode) {

                return $doctor;
            }
        }

        return null;
    }
}