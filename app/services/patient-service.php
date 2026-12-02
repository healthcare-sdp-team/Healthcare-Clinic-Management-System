<?php

declare(strict_types=1);

require_once __DIR__ . '/supabase-client.php';

final class PatientService
{
    private const APPOINTMENT_LABELS_RPC = 'rpc/list_scheduling_patient_appointments';
    private const APPOINTMENT_LABELS_COLUMNS = 'appointment_code,doctor_name,clinic_name,service_name';
    private const RESCHEDULE_COLUMNS = 'reschedule_id,proposed_start,expires_at,reschedule_reason';
    private const CONSULTATION_HISTORY_RPC = 'rpc/list_patient_consultations';
    private const DOCTOR_CODE_BATCH_SIZE = 100;

    private SupabaseClient $client;

    private string $accessToken;

    private string $accountId;

    private ?array $cachedProfile = null;

    private bool $cachedProfileLoaded = false;

    private bool $cachedProfileIncludesPersonal = false;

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
    public function getProfile(bool $includePersonalDetails = false): ?array
    {
        if ($this->cachedProfileLoaded && (!$includePersonalDetails || $this->cachedProfileIncludesPersonal)) {
            return $this->cachedProfile;
        }
        $columns = ['id', 'account_id', 'patient_code', 'full_name', 'contact_number'];
        if ($includePersonalDetails) {
            $columns = array_merge($columns, ['date_of_birth', 'gender', 'address']);
        }

        $query = http_build_query([
            'select' => implode(',', $columns),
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

        $this->cachedProfile = $profiles[0] ?? null;
        $this->cachedProfileLoaded = true;
        $this->cachedProfileIncludesPersonal = $includePersonalDetails;

        return $this->cachedProfile;
    }

    public const PROFILE_EDIT_FIELDS = ['date_of_birth', 'gender', 'contact_number', 'address'];
    public const PROFILE_GENDERS = ['Male', 'Female', 'Other'];

    public static function profileEditingEnabled(): bool
    {
        return getenv('CLINIC_PATIENT_PROFILE_EDIT_ENABLED') === '1';
    }

    /** Missing fields are left out of the patch. Null and blank clear nullable fields. */
    public static function validateProfilePatch(array $patch): array
    {
        $values = [];
        $errors = [];
        $today = new DateTimeImmutable('today', new DateTimeZone('Asia/Colombo'));
        foreach ($patch as $field => $value) {
            if (!in_array($field, self::PROFILE_EDIT_FIELDS, true)) {
                $errors['_form'] = 'The request contains an unsupported field.';
                continue;
            }
            if ($value !== null && (!is_string($value) || !mb_check_encoding($value, 'UTF-8')
                || str_contains($value, "\0"))) {
                $errors[$field] = 'Enter a valid text value.';
                continue;
            }
            $value = $value === null ? null : trim($value);
            if ($value === '' || $value === null) {
                $values[$field] = null;
                continue;
            }
            $error = match ($field) {
                'date_of_birth' => self::birthDateError($value, $today),
                'gender' => in_array($value, self::PROFILE_GENDERS, true) ? null : 'Choose Male, Female or Other.',
                'contact_number' => preg_match('/\A\+?[0-9]{9,15}\z/', $value) ? null : 'Enter 9 to 15 digits, with an optional leading +.',
                'address' => mb_strlen($value, 'UTF-8') <= 500 ? null : 'Enter at most 500 characters.',
            };
            if ($error !== null) {
                $errors[$field] = $error;
            } else {
                $values[$field] = $value;
            }
        }
        return ['values' => $values, 'errors' => $errors];
    }

    private static function birthDateError(string $value, DateTimeImmutable $today): ?string
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, $today->getTimezone());
        if ($date === false || $date->format('Y-m-d') !== $value || $date->format('Y') === '0000') {
            return 'Enter a valid date in YYYY-MM-DD format.';
        }
        return $date > $today ? 'Date of birth cannot be in the future.' : null;
    }

    public static function getProfileEditSnapshot(array $profile): array
    {
        $snapshot = array_intersect_key($profile, array_flip(self::PROFILE_EDIT_FIELDS));
        if (count($snapshot) !== count(self::PROFILE_EDIT_FIELDS)) {
            throw new RuntimeException('Incomplete profile edit snapshot.');
        }
        foreach ($snapshot as $value) {
            if ($value !== null && !is_string($value)) {
                throw new RuntimeException('Invalid profile edit snapshot.');
            }
        }
        return $snapshot;
    }

    public function updateProfile(array $patch, array $expected): array
    {
        if (!self::profileEditingEnabled()) {
            return ['status' => 'unauthorized'];
        }
        $validated = self::validateProfilePatch($patch);
        if ($validated['errors'] !== []) {
            return ['status' => 'validation', 'errors' => $validated['errors']];
        }
        $this->cachedProfile = null;
        $this->cachedProfileLoaded = false;
        $this->cachedProfileIncludesPersonal = false;
        try {
            $response = $this->client->request('POST', '/rest/v1/rpc/update_patient_profile', [
                'p_patch' => (object) $validated['values'],
                'p_expected' => (object) self::getProfileEditSnapshot($expected),
            ], $this->accessToken);
        } catch (SupabaseException $error) {
            return ['status' => match (true) {
                $error->apiCode === '42501' || in_array($error->getCode(), [401, 403], true) => 'unauthorized',
                $error->apiCode === '22023' => 'validation',
                in_array($error->apiCode, ['PGRST202', '42883'], true) => 'backend_unavailable',
                default => 'uncertain',
            }];
        }

        if (!is_array($response) || array_keys($response) !== ['status']
            || !is_string($response['status'])
            || !in_array($response['status'], ['updated', 'unchanged', 'profile_unavailable', 'stale'], true)) {
            return ['status' => 'malformed'];
        }
        return ['status' => $response['status']];
    }

    // Get the authenticated patient's appointments.
    public function getAppointments(): array
    {
        $profile = $this->getProfile();

        if ($profile === null) {
            return [];
        }

        $appointments = $this->getAppointmentPages('appointments', [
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
                'cancelled_at',
                'created_at',
            ]),
            'patient_id' => 'eq.' . $profile['id'],
        ]);

        usort($appointments, static fn(array $a, array $b): int =>
            new DateTimeImmutable($b['appointment_start']) <=> new DateTimeImmutable($a['appointment_start'])
            ?: strcmp($a['id'], $b['id'])
        );

        return $appointments;
    }

    public function getAppointmentHistory(): array
    {
        $appointments = $this->getAppointments();
        if ($appointments === []) {
            return [];
        }

        $labels = $this->getAppointmentPages(self::APPOINTMENT_LABELS_RPC, [
            'select' => self::APPOINTMENT_LABELS_COLUMNS,
        ]);

        foreach ($appointments as &$appointment) {
            $appointment += $labels[$appointment['appointment_code']] ?? [];
        }
        unset($appointment);

        return $appointments;
    }

    public static function isAppointmentReference(string $reference): bool
    {
        return preg_match('/\AAPT[0-9]{3,19}\z/', $reference) === 1;
    }

    /** @return array<string, string> Public doctor codes keyed by appointment UUID. */
    public function resolveAppointmentDoctorCodes(array $appointmentIds): array
    {
        $uniqueIds = [];
        foreach ($appointmentIds as $id) {
            if (is_string($id) && preg_match('/\A[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\z/i', $id)) {
                $uniqueIds[strtolower($id)] = true;
            }
        }

        $codes = [];
        foreach (array_chunk($uniqueIds, self::DOCTOR_CODE_BATCH_SIZE, true) as $batch) {
            try {
                $rows = $this->client->request(
                    'POST',
                    '/rest/v1/rpc/resolve_patient_appointment_doctor_codes',
                    ['appointment_ids' => array_keys($batch)],
                    $this->accessToken
                );
                if (!is_array($rows) || !array_is_list($rows)) {
                    throw new SupabaseException('Invalid appointment doctor response.');
                }

                $batchCodes = [];
                foreach ($rows as $row) {
                    $id = $row['appointment_id'] ?? null;
                    $code = $row['doctor_code'] ?? null;
                    if (!is_string($id) || !isset($batch[$id]) || isset($batchCodes[$id])
                        || !is_string($code) || $code === '' || $code !== trim($code)
                        || strlen($code) > 100 || preg_match('/[[:cntrl:]]/', $code)) {
                        throw new SupabaseException('Invalid appointment doctor mapping.');
                    }
                    $batchCodes[$id] = $code;
                }

                $codes += $batchCodes;
            } catch (SupabaseException $error) {
                error_log('[patient_appointments] Unable to resolve appointment doctor profiles.');
            }
        }

        return $codes;
    }

    public function getAppointmentReferenceById(string $appointmentId): ?string
    {
        if (!preg_match('/\A[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\z/i', $appointmentId)) {
            throw new InvalidArgumentException('Invalid appointment ID.');
        }
        $appointmentId = strtolower($appointmentId);

        $profile = $this->getProfile();
        if ($profile === null) {
            return null;
        }

        $rows = $this->requestAppointmentRows('appointments', [
            'select' => 'id,patient_id,appointment_code',
            'id' => 'eq.' . $appointmentId,
            'patient_id' => 'eq.' . $profile['id'],
            'limit' => 1,
        ]);
        $appointment = $rows[0] ?? null;
        $reference = $appointment['appointment_code'] ?? null;

        if (($appointment['id'] ?? null) !== $appointmentId
            || ($appointment['patient_id'] ?? null) !== $profile['id']
            || !is_string($reference)
            || !self::isAppointmentReference($reference)) {
            return null;
        }

        return $reference;
    }

    /**
     * Resolve owned appointment UUIDs to safe appointment reference codes in a single batched query.
     *
     * @param array<int, mixed> $appointmentIds
     * @return array<string, string> Map of lowercase appointment UUID => appointment_code
     */
    public function resolveAppointmentReferencesByIds(array $appointmentIds): array
    {
        $validIds = [];
        foreach ($appointmentIds as $id) {
            if (!is_string($id)) {
                continue;
            }
            $normalized = strtolower(trim($id));
            if (preg_match('/\A[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\z/', $normalized) === 1) {
                $validIds[$normalized] = $normalized;
            }
            if (count($validIds) >= 50) {
                break;
            }
        }

        if ($validIds === []) {
            return [];
        }

        $profile = $this->getProfile();
        if ($profile === null) {
            return [];
        }

        $rows = $this->requestAppointmentRows('appointments', [
            'select' => 'id,patient_id,appointment_code',
            'id' => 'in.(' . implode(',', array_values($validIds)) . ')',
            'patient_id' => 'eq.' . $profile['id'],
            'limit' => count($validIds),
        ]);

        $references = [];
        foreach ($rows as $row) {
            $id = is_string($row['id'] ?? null) ? strtolower($row['id']) : null;
            $reference = $row['appointment_code'] ?? null;
            if ($id !== null
                && isset($validIds[$id])
                && ($row['patient_id'] ?? null) === $profile['id']
                && is_string($reference)
                && self::isAppointmentReference($reference)) {
                $references[$id] = $reference;
            }
        }

        return $references;
    }

    public function getAppointmentDetails(string $reference): ?array
    {
        $profile = $this->getProfile();
        $appointment = $this->getOwnedAppointment($reference, $profile);
        if ($appointment === null) {
            return null;
        }

        $labels = $this->requestAppointmentRows(self::APPOINTMENT_LABELS_RPC, [
            'select' => self::APPOINTMENT_LABELS_COLUMNS . ',' . self::RESCHEDULE_COLUMNS,
            'appointment_code' => 'eq.' . $reference,
            'limit' => 1,
        ]);

        $appointmentId = $appointment['id'] ?? '';
        $doctorCodes = $this->resolveAppointmentDoctorCodes([$appointmentId]);

        return $appointment + [
            'patient_name' => $profile['full_name'],
            'doctor_code' => $doctorCodes[$appointmentId] ?? null,
            'reschedule' => self::getPendingReschedule($appointment, $labels[0] ?? []),
        ] + ($labels[0] ?? []);
    }

    private static function getPendingReschedule(array $appointment, array $row): ?array
    {
        $id = $row['reschedule_id'] ?? null;
        if (!is_string($id) || !preg_match('/\A[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\z/i', $id)
            || !is_string($row['proposed_start'] ?? null) || $row['proposed_start'] === ''
            || !is_string($row['expires_at'] ?? null) || $row['expires_at'] === ''
            || !is_int($appointment['version'] ?? null)) {
            return null;
        }

        try {
            return [
                'id' => $id,
                'version' => $appointment['version'],
                'proposed_start' => (new DateTimeImmutable($row['proposed_start']))->format('U.u'),
                'expires_at' => (new DateTimeImmutable($row['expires_at']))->format('U.u'),
                'reason' => is_string($row['reschedule_reason'] ?? null) ? $row['reschedule_reason'] : '',
            ];
        } catch (Exception $error) {
            return null;
        }
    }

    public static function canRespondToReschedule(array $appointment, array $proposal): bool
    {
        $now = new DateTimeImmutable('now');
        return in_array($appointment['status'] ?? null, ['pending', 'confirmed'], true)
            && (new DateTimeImmutable($appointment['appointment_start'])) > $now
            && $proposal['proposed_start'] > $now->format('U.u')
            && $proposal['expires_at'] > $now->format('U.u');
    }

    public function respondToAppointmentReschedule(string $reference, array $reviewed, bool $accept): string
    {
        $appointment = $this->getOwnedAppointment($reference, $this->getProfile());
        if ($appointment === null) {
            return 'unavailable';
        }
        if ($appointment['version'] !== $reviewed['version']) {
            return 'changed';
        }
        if ($reviewed['expires_at'] <= (new DateTimeImmutable('now'))->format('U.u')) {
            return 'expired';
        }

        $rows = $this->requestAppointmentRows(self::APPOINTMENT_LABELS_RPC, [
            'select' => self::RESCHEDULE_COLUMNS,
            'appointment_code' => 'eq.' . $reference,
            'limit' => 1,
        ]);
        $proposal = self::getPendingReschedule($appointment, $rows[0] ?? []);
        if ($proposal === null) {
            return $reviewed['expires_at'] <= (new DateTimeImmutable('now'))->format('U.u')
                ? 'expired'
                : 'unavailable';
        }
        if ($proposal !== $reviewed || !self::canRespondToReschedule($appointment, $proposal)) {
            return 'changed';
        }

        try {
            $response = $this->client->request(
                'POST',
                '/rest/v1/rpc/respond_to_doctor_appointment_reschedule',
                ['request' => $proposal['id'], 'accept' => $accept],
                $this->accessToken
            );
            return in_array($response, [$accept ? 'accepted' : 'rejected', 'expired'], true)
                ? $response
                : 'unconfirmed';
        } catch (SupabaseException $error) {
            return match ($error->apiCode) {
                '40001' => 'changed',
                '42501', '22023' => 'unavailable',
                default => 'unconfirmed',
            };
        }
    }

    public static function canRequestAppointmentCancellation(array $appointment): bool
    {
        return is_int($appointment['version'] ?? null)
            && in_array($appointment['status'] ?? null, ['pending', 'confirmed'], true)
            && (new DateTimeImmutable($appointment['appointment_start'])) > new DateTimeImmutable('now');
    }

    public function cancelAppointment(string $reference, int $expectedVersion, string $reason): string
    {
        $reason = preg_replace('/\A[[:space:]]+|[[:space:]]+\z/u', '', $reason);
        if ($reason === null || $reason === '' || str_contains($reason, "\0") || mb_strlen($reason, 'UTF-8') > 500) {
            return 'invalid_reason';
        }

        $appointment = $this->getOwnedAppointment($reference, $this->getProfile());
        if ($appointment === null || !self::canRequestAppointmentCancellation($appointment)) {
            return 'unavailable';
        }
        if ($appointment['version'] !== $expectedVersion) {
            return 'changed';
        }

        try {
            $response = $this->client->request(
                'POST',
                '/rest/v1/rpc/cancel_patient_appointment',
                ['appointment' => $appointment['id'], 'expected_version' => $appointment['version'], 'reason' => $reason],
                $this->accessToken
            );

            if ($response !== null) {
                throw new SupabaseException('Unexpected appointment cancellation response.');
            }
            return 'cancelled';
        } catch (SupabaseException $error) {
            return match ($error->apiCode) {
                '40001' => 'changed',
                '42501', '22023' => 'unavailable',
                default => 'unconfirmed',
            };
        }
    }

    private function getOwnedAppointment(string $reference, ?array $profile): ?array
    {
        if (!self::isAppointmentReference($reference)) {
            throw new InvalidArgumentException('Invalid appointment reference.');
        }
        if ($profile === null) {
            return null;
        }

        $rows = $this->requestAppointmentRows('appointments', [
            'select' => 'id,appointment_code,patient_id,appointment_start,appointment_end,status,booking_reason,created_at,version',
            'patient_id' => 'eq.' . $profile['id'],
            'appointment_code' => 'eq.' . $reference,
            'limit' => 1,
        ]);
        $appointment = $rows[0] ?? null;
        if (($appointment['patient_id'] ?? null) !== $profile['id']
            || ($appointment['appointment_code'] ?? null) !== $reference) {
            return null;
        }

        return $appointment;
    }

    private function requestAppointmentRows(string $resource, array $query): array
    {
        $rows = $this->client->request(
            'GET',
            '/rest/v1/' . $resource . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986),
            null,
            $this->accessToken
        );
        if (!is_array($rows) || !array_is_list($rows)) {
            throw new SupabaseException('Invalid appointment response.');
        }

        return $rows;
    }

    private function getAppointmentPages(string $resource, array $query): array
    {
        $query += ['order' => 'appointment_code.asc', 'limit' => 100];
        $rows = [];

        // Continue until an empty page, even if PostgREST caps pages below the requested limit.
        do {
            $page = $this->requestAppointmentRows($resource, $query);

            foreach ($page as $row) {
                $code = $row['appointment_code'] ?? null;
                if (!is_string($code) || $code === '' || isset($rows[$code])) {
                    throw new SupabaseException('Invalid appointment pagination.');
                }
                $rows[$code] = $row;
                $query['appointment_code'] = 'gt.' . $code;
            }
        } while ($page !== []);

        return $rows;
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
                'reference_type',
                'reference_id',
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

    public static function isConsultationId(string $id): bool
    {
        return preg_match('/\A[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\z/i', $id) === 1;
    }

    public function getConsultationHistory(): array
    {
        $history = [];
        $query = ['order' => 'completed_at.desc,consultation_id.asc', 'limit' => 100, 'offset' => 0];
        do {
            $rows = $this->getConsultationHistoryRows($query);
            foreach ($rows as $row) {
                $id = $row['consultation_id'];
                if (isset($history[$id])) {
                    throw new SupabaseException('Invalid consultation pagination.');
                }
                $history[$id] = $row;
            }
            $query['offset'] += count($rows);
        } while ($rows !== []);

        return array_values($history);
    }

    public function getPublishedConsultation(string $id): ?array
    {
        if (!self::isConsultationId($id)) {
            throw new InvalidArgumentException('Invalid consultation identifier.');
        }
        $id = strtolower($id);
        $history = $this->getConsultationHistoryRows(['consultation_id' => 'eq.' . $id, 'limit' => 1]);
        if ($history === [] || $history[0]['consultation_id'] !== $id) {
            return null;
        }

        $summary = $this->client->request(
            'POST',
            '/rest/v1/rpc/get_patient_consultation_summary',
            ['consultation' => $id],
            $this->accessToken
        );
        if ($summary === null) {
            return null;
        }
        if (!is_array($summary) || ($summary['consultation_code'] ?? null) !== $history[0]['consultation_code']
            || !is_int($summary['version'] ?? null) || $summary['version'] < 1
            || !is_array($summary['prescriptions'] ?? null) || !array_is_list($summary['prescriptions'])) {
            throw new SupabaseException('Invalid published consultation response.');
        }

        $prescriptions = [];
        foreach ($summary['prescriptions'] as $item) {
            if (!is_array($item)) {
                throw new SupabaseException('Invalid published prescription response.');
            }
            $medication = [];
            foreach (['medicine_name', 'dosage', 'frequency', 'duration', 'instructions'] as $field) {
                $medication[$field] = self::consultationText($item, $field);
            }
            if (trim($medication['medicine_name'] ?? '') === '') {
                throw new SupabaseException('Invalid published prescription response.');
            }
            $prescriptions[] = $medication;
        }

        $followUp = self::consultationText($summary, 'follow_up_date');
        $followUpDate = null;
        if ($followUp !== null) {
            $followUpDate = DateTimeImmutable::createFromFormat('!Y-m-d', $followUp, new DateTimeZone('Asia/Colombo'));
            if ($followUpDate === false || $followUpDate->format('Y-m-d') !== $followUp) {
                throw new SupabaseException('Invalid consultation follow-up date.');
            }
        }

        return [
            'consultation' => $history[0],
            'summary' => [
                'version' => $summary['version'],
                'published_at' => self::consultationTimestamp($summary['published_at'] ?? null),
                'patient_summary' => self::consultationText($summary, 'patient_summary'),
                'medical_advice' => self::consultationText($summary, 'medical_advice'),
                'follow_up_date' => $followUpDate,
                'prescriptions' => $prescriptions,
            ],
        ];
    }

    private function getConsultationHistoryRows(array $query): array
    {
        $query['select'] = 'consultation_id,consultation_code,completed_at,published_at';
        $rows = $this->requestAppointmentRows(self::CONSULTATION_HISTORY_RPC, $query);
        $history = [];
        foreach ($rows as $row) {
            $id = $row['consultation_id'] ?? null;
            $code = $row['consultation_code'] ?? null;
            if (!is_string($id) || !self::isConsultationId($id) || !is_string($code) || trim($code) === '') {
                throw new SupabaseException('Invalid consultation history response.');
            }
            $history[] = [
                'consultation_id' => strtolower($id),
                'consultation_code' => $code,
                'completed_at' => self::consultationTimestamp($row['completed_at'] ?? null),
                'published_at' => self::consultationTimestamp($row['published_at'] ?? null),
            ];
        }

        return $history;
    }

    private static function consultationText(array $record, string $field): ?string
    {
        $value = $record[$field] ?? null;
        if ($value !== null && (!is_string($value) || str_contains($value, "\0"))) {
            throw new SupabaseException('Invalid published consultation field.');
        }
        return $value;
    }

    private static function consultationTimestamp(mixed $value): DateTimeImmutable
    {
        if (!is_string($value)
            || !preg_match('/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,6})?(?:Z|[+-]\d{2}:\d{2})\z/', $value)) {
            throw new SupabaseException('Invalid consultation timestamp.');
        }
        $timestamp = new DateTimeImmutable($value);
        if (DateTimeImmutable::getLastErrors() !== false) {
            throw new SupabaseException('Invalid consultation timestamp.');
        }
        return $timestamp->setTimezone(new DateTimeZone('Asia/Colombo'));
    }

    public static function isNotificationId(string $id): bool
    {
        return preg_match('/\A[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\z/i', $id) === 1;
    }

    public function markNotificationAsRead(string $id): string
    {
        if (!self::isNotificationId($id)) {
            return 'invalid';
        }
        $id = strtolower($id);

        try {
            $isRead = $this->getOwnedNotificationReadStatus($id);
            if ($isRead === null) {
                return 'unavailable';
            }
            if ($isRead) {
                return 'already_read';
            }

            $result = $this->client->request(
                'POST',
                '/rest/v1/rpc/mark_doctor_module_notification_read',
                ['notification' => $id],
                $this->accessToken
            );

            // A void response alone cannot distinguish an update from a no-op.
            return $result === null && $this->getOwnedNotificationReadStatus($id) === true
                ? 'read'
                : 'unconfirmed';
        } catch (SupabaseException $error) {
            return $error->apiCode === '42501' ? 'unavailable' : 'unconfirmed';
        }
    }

    public function markAllNotificationsAsRead(): int|string
    {
        try {
            $count = $this->client->request(
                'POST',
                '/rest/v1/rpc/mark_patient_notifications_read',
                new stdClass(),
                $this->accessToken
            );
            return is_int($count) && $count >= 0 ? $count : 'unconfirmed';
        } catch (SupabaseException $error) {
            // These errors reject execution. Transport failures could follow a commit.
            return in_array($error->apiCode, ['42501', '42883', 'PGRST202'], true)
                || in_array($error->getCode(), [401, 403], true)
                ? 'unavailable'
                : 'unconfirmed';
        }
    }

    private function getOwnedNotificationReadStatus(string $id): ?bool
    {
        $query = http_build_query([
            'select' => 'id,recipient_id,is_read',
            'id' => 'eq.' . $id,
            'recipient_id' => 'eq.' . $this->accountId,
            'limit' => 1,
        ], '', '&', PHP_QUERY_RFC3986);
        $rows = $this->client->request('GET', '/rest/v1/notifications?' . $query, null, $this->accessToken);
        if ($rows === []) {
            return null;
        }
        if (!is_array($rows) || !array_is_list($rows) || count($rows) !== 1
            || ($rows[0]['id'] ?? null) !== $id
            || ($rows[0]['recipient_id'] ?? null) !== $this->accountId
            || !is_bool($rows[0]['is_read'] ?? null)) {
            throw new SupabaseException('Invalid notification status response.');
        }

        return $rows[0]['is_read'];
    }

    public function getUnreadNotificationCount(): int
    {
        $query = http_build_query([
            'select' => 'id',
            'recipient_id' => 'eq.' . $this->accountId,
            'is_read' => 'eq.false',
            'limit' => 1,
        ], '', '&', PHP_QUERY_RFC3986);

        $range = null;
        $this->client->request(
            'GET',
            '/rest/v1/notifications?' . $query,
            null,
            $this->accessToken,
            'count=exact',
            $range
        );

        if (!preg_match('~/([0-9]+)$~D', $range ?? '', $matches)) {
            throw new SupabaseException('Unread notification count unavailable.');
        }

        return (int) $matches[1];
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

    // Get eligible clinic services for patient booking.
    public function getEligibleClinicServices(): array
    {
        $services = $this->client->request(
            'POST',
            '/rest/v1/rpc/list_eligible_clinic_services',
            new stdClass(),
            $this->accessToken
        );

        if (!is_array($services) || !array_is_list($services)) {
            throw new SupabaseException(
                'Invalid clinic services response.'
            );
        }

        return $services;
    }

    // Get available booking slots for a selected doctor.
    public function getAvailableBookingDates(
        string $clinicServiceId,
        string $doctorCode
    ): array {
        $clinicServiceId = trim($clinicServiceId);
        $doctorCode = trim($doctorCode);

        // Validate clinic service UUID.
        if (!preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD',
            $clinicServiceId
        )) {
            throw new InvalidArgumentException(
                'Invalid clinic service ID.'
            );
        }

        // Validate doctor code.
        if ($doctorCode === '' || strlen($doctorCode) > 100) {
            throw new InvalidArgumentException(
                'Invalid doctor code.'
            );
        }

        // Use the clinic's local timezone.
        $timezone = new DateTimeZone('Asia/Colombo');

        $today = new DateTimeImmutable('today', $timezone);

        $maximumDate = $today->modify('+30 days');

        $now = new DateTimeImmutable('now', $timezone);
        $maximumDateString = $maximumDate->format('Y-m-d');
        $seenSlots = [];
        $slots = [];

        $cursorAt = null;
        $cursorSlot = null;

        $pageSize = 100;

        $seenCursors = [];

        do {
            $result = $this->client->request(
                'POST',
                '/rest/v1/rpc/list_doctor_booking_slots',
                [
                    'clinic_service' => $clinicServiceId,
                    'cursor_at' => $cursorAt,
                    'cursor_slot' => $cursorSlot,
                    'page_size' => $pageSize,
                ],
                $this->accessToken
            );

            if (!is_array($result) || !array_is_list($result)) {
                throw new SupabaseException(
                    'Invalid booking slots response.'
                );
            }

            if (empty($result)) {
                break;
            }

            foreach ($result as $slot) {

                if (
                    !is_array($slot) ||
                    !is_string($slot['start_at'] ?? null) ||
                    !is_string($slot['end_at'] ?? null) ||
                    !is_string($slot['slot_id'] ?? null) ||
                    !is_string($slot['doctor_code'] ?? null)
                ) {
                    throw new SupabaseException(
                        'Invalid booking slot information.'
                    );
                }

                $start = new DateTimeImmutable(
                    $slot['start_at']
                );

                $start = $start->setTimezone($timezone);

                $slotDate = $start->format('Y-m-d');

                if ($slot['doctor_code'] === $doctorCode &&
                    $slotDate <= $maximumDateString && $start > $now &&
                    !isset($seenSlots[$slot['slot_id']])) {
                    $seenSlots[$slot['slot_id']] = true;
                    $slots[$slotDate][] = $slot;
                }
            }

            $lastSlot = $result[count($result) - 1];

            $nextAt = $lastSlot['start_at'] ?? null;

            $nextSlot = $lastSlot['slot_id'] ?? null;

            if (
                !is_string($nextAt) ||
                $nextAt === '' ||
                !is_string($nextSlot) ||
                $nextSlot === ''
            ) {
                throw new RuntimeException(
                    'Invalid booking slot pagination.'
                );
            }

            $cursorKey = $nextAt . '|' . $nextSlot;

            if (isset($seenCursors[$cursorKey])) {
                throw new RuntimeException(
                    'Repeated booking slot pagination cursor.'
                );
            }

            $seenCursors[$cursorKey] = true;

            $cursorAt = $nextAt;

            $cursorSlot = $nextSlot;

        } while (count($result) === $pageSize);

        ksort($slots);
        foreach ($slots as &$daySlots) {
            usort($daySlots, static fn(array $a, array $b): int =>
                new DateTimeImmutable($a['start_at']) <=> new DateTimeImmutable($b['start_at']));
        }
        unset($daySlots);
        return $slots;
    }

    // Get available booking slots for a selected doctor.
    public function getBookingSlots(
        string $clinicServiceId,
        string $doctorCode,
        string $appointmentDate
    ): array {
        $clinicServiceId = trim($clinicServiceId);
        $doctorCode = trim($doctorCode);
        $appointmentDate = trim($appointmentDate);

        // Validate clinic service UUID.
        if (!preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD',
            $clinicServiceId
        )) {
            throw new InvalidArgumentException(
                'Invalid clinic service ID.'
            );
        }

        // Validate doctor code.
        if ($doctorCode === '' || strlen($doctorCode) > 100) {
            throw new InvalidArgumentException(
                'Invalid doctor code.'
            );
        }

        // Use the clinic's local timezone.
        $timezone = new DateTimeZone('Asia/Colombo');

        $today = new DateTimeImmutable('today', $timezone);

        $maximumDate = $today->modify('+30 days');

        // Validate the appointment date.
        $selectedDate = DateTimeImmutable::createFromFormat(
            '!Y-m-d',
            $appointmentDate,
            $timezone
        );

        if (
            $selectedDate === false ||
            $selectedDate->format('Y-m-d') !== $appointmentDate
        ) {
            throw new InvalidArgumentException(
                'Invalid appointment date.'
            );
        }

        // Allow bookings only within the next 30 days.
        if (
            $selectedDate < $today ||
            $selectedDate > $maximumDate
        ) {
            throw new InvalidArgumentException(
                'Appointment date must be within the next 30 days.'
            );
        }

        $dates = $this->getAvailableBookingDates($clinicServiceId, $doctorCode);
        return $dates[$appointmentDate] ?? [];
    }

    // Create an appointment using the existing Supabase RPC.
    public function bookAppointment(
        string $requestId,
        string $slotId,
        string $clinicServiceId,
        ?string $reason = null
    ): string {
        $uuidPattern =
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD';

        foreach ([$requestId, $slotId, $clinicServiceId] as $id) {
            if (!preg_match($uuidPattern, $id)) {
                throw new InvalidArgumentException(
                    'Invalid appointment booking information.'
                );
            }
        }

        $reason = trim($reason ?? '');

        if (strlen($reason) > 500) {
            throw new InvalidArgumentException(
                'Reason for visit must not exceed 500 bytes.'
            );
        }

        if ($reason === '') {
            $reason = null;
        }

        // Ensure the patient has a linked profile.
        if ($this->getProfile() === null) {
            throw new RuntimeException(
                'No patient profile is linked to your account.'
            );
        }

        $appointmentId = $this->client->request(
            'POST',
            '/rest/v1/rpc/book_doctor_appointment',
            [
                'request_id' => $requestId,
                'slot' => $slotId,
                'clinic_service' => $clinicServiceId,
                'reason' => $reason,
            ],
            $this->accessToken
        );

        if (
            !is_string($appointmentId) ||
            !preg_match($uuidPattern, $appointmentId)
        ) {
            throw new SupabaseException(
                'Invalid appointment booking response.'
            );
        }

        return $appointmentId;
    }
}
