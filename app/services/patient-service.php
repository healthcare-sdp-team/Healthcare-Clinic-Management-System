<?php

declare(strict_types=1);

require_once __DIR__ . '/supabase-client.php';

final class PatientService
{
    private const APPOINTMENT_LABELS_RPC = 'rpc/list_scheduling_patient_appointments';
    private const APPOINTMENT_LABELS_COLUMNS = 'appointment_code,doctor_name,clinic_name,service_name';
    private const RESCHEDULE_COLUMNS = 'reschedule_id,proposed_start,expires_at,reschedule_reason';
    private const CONSULTATION_HISTORY_RPC = 'rpc/list_patient_consultations';
    private const CONSULTATION_HISTORY_COLUMNS = 'consultation_id,consultation_code,appointment_id,completed_at,published_at';
    private const DOCTOR_CODE_BATCH_SIZE = 100;

    private SupabaseClient $client;

    private string $accessToken;

    private string $accountId;

    private ?array $cachedProfile = null;

    private bool $cachedProfileLoaded = false;

    private bool $cachedProfileIncludesPersonal = false;

    private ?int $cachedUnreadCount = null;

    private ?array $cachedDoctors = null;

    private ?array $cachedEligibleServices = null;

    private ?array $cachedPreferenceCatalog = null;

    private ?array $cachedServicesDirectory = null;

    private ?array $cachedClinicAddresses = null;

    private bool $preferencesSchemaAvailable = true;

    /** @var array<int, array> */
    private array $cachedNotificationsByLimit = [];

    private ?array $cachedConsultationHistory = null;

    private ?array $cachedAppointmentLabels = null;

    private ?array $cachedAppointments = null;

    public function __construct(array $account, ?SupabaseClient $client = null)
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

        $this->client = $client ?? (function_exists('authGuardClient') ? authGuardClient() : null) ?? SupabaseClient::fromEnvironment();

        $this->accessToken = $session['access'];

        $this->accountId = $account['id'];
    }

    private function mutationClient(): SupabaseClient
    {
        // Use a fresh un-pooled client for state-changing RPCs so libcurl never silently
        // retries a mutation when an inherited keep-alive socket closes before returning bytes.
        return SupabaseClient::fromEnvironment();
    }

    /**
     * Concurrently prefetch independent read-only Patient datasets via curl_multi.
     * Falls back silently per key on non-2xx or transport errors so callers handle errors identically.
     *
     * @param list<string> $keys Supported: profile, profile_personal, unread_count, doctors, services, notifications, consultation_history
     */
    public function prefetch(array $keys, array $options = []): void
    {
        $config = require __DIR__ . '/../config/supabase.php';
        $baseUrl = rtrim((string) ($config['SUPABASE_URL'] ?? ''), '/');
        $pub = (string) ($config['SUPABASE_PUBLISHABLE_KEY'] ?? '');
        $apiKey = $pub !== '' ? $pub : (string) ($config['SUPABASE_ANON_KEY'] ?? '');
        if ($baseUrl === '' || $apiKey === '' || !function_exists('curl_multi_init')) {
            return;
        }
        $connectTimeout = max(1, (int) ($config['SUPABASE_CONNECT_TIMEOUT_SECONDS'] ?? 5));
        $timeout = max($connectTimeout, (int) ($config['SUPABASE_TIMEOUT_SECONDS'] ?? 15));

        $requests = [];
        foreach (array_unique($keys) as $key) {
            if ($key === 'profile' && !$this->cachedProfileLoaded) {
                $q = http_build_query([
                    'select' => 'id,account_id,patient_code,full_name,contact_number',
                    'account_id' => 'eq.' . $this->accountId,
                    'limit' => 2,
                ], '', '&', PHP_QUERY_RFC3986);
                $requests['profile'] = ['GET', '/rest/v1/patient_profiles?' . $q, null, null];
            } elseif ($key === 'profile_personal' && (!$this->cachedProfileLoaded || !$this->cachedProfileIncludesPersonal)) {
                $q = http_build_query([
                    'select' => 'id,account_id,patient_code,full_name,contact_number,date_of_birth,gender,address,preferred_clinic_id,preferred_service_id,appointment_reminders_enabled,reminder_lead_hours',
                    'account_id' => 'eq.' . $this->accountId,
                    'limit' => 2,
                ], '', '&', PHP_QUERY_RFC3986);
                $requests['profile_personal'] = ['GET', '/rest/v1/patient_profiles?' . $q, null, null];
            } elseif ($key === 'preference_catalog' && $this->cachedPreferenceCatalog === null) {
                $requests['preference_catalog'] = ['POST', '/rest/v1/rpc/list_eligible_preference_options', new stdClass(), null];
            } elseif ($key === 'services_directory' && $this->cachedServicesDirectory === null) {
                $requests['services_directory'] = ['POST', '/rest/v1/rpc/list_patient_services_and_availability', new stdClass(), null];
            } elseif ($key === 'unread_count' && $this->cachedUnreadCount === null) {
                $q = http_build_query([
                    'select' => 'id',
                    'recipient_id' => 'eq.' . $this->accountId,
                    'is_read' => 'eq.false',
                    'limit' => 1,
                ], '', '&', PHP_QUERY_RFC3986);
                $requests['unread_count'] = ['GET', '/rest/v1/notifications?' . $q, null, 'count=exact'];
            } elseif ($key === 'doctors' && $this->cachedDoctors === null) {
                $requests['doctors'] = ['POST', '/rest/v1/rpc/list_public_doctors', ['after_code' => '', 'page_size' => 100], null];
            } elseif ($key === 'services' && $this->cachedEligibleServices === null) {
                $requests['services'] = ['POST', '/rest/v1/rpc/list_eligible_clinic_services', new stdClass(), null];
            } elseif ($key === 'notifications') {
                $limit = max(1, min((int) ($options['notifications_limit'] ?? 5), 50));
                if (!isset($this->cachedNotificationsByLimit[$limit])) {
                    $q = http_build_query([
                        'select' => 'id,type,title,message,reference_type,reference_id,is_read,created_at',
                        'recipient_id' => 'eq.' . $this->accountId,
                        'order' => 'created_at.desc,id.asc',
                        'limit' => $limit,
                    ], '', '&', PHP_QUERY_RFC3986);
                    $requests['notifications:' . $limit] = ['GET', '/rest/v1/notifications?' . $q, null, null];
                }
            } elseif ($key === 'appointment_labels' && $this->cachedAppointmentLabels === null) {
                $q = http_build_query([
                    'select' => self::APPOINTMENT_LABELS_COLUMNS,
                    'order' => 'appointment_code.asc',
                    'limit' => 100,
                ], '', '&', PHP_QUERY_RFC3986);
                $requests['appointment_labels'] = ['GET', '/rest/v1/' . self::APPOINTMENT_LABELS_RPC . '?' . $q, null, 'count=exact'];
            } elseif ($key === 'consultation_history' && $this->cachedConsultationHistory === null) {
                $q = http_build_query([
                    'select' => self::CONSULTATION_HISTORY_COLUMNS,
                    'order' => 'completed_at.desc,consultation_id.asc',
                    'limit' => 100,
                    'offset' => 0,
                ], '', '&', PHP_QUERY_RFC3986);
                $requests['consultation_history'] = ['GET', '/rest/v1/' . self::CONSULTATION_HISTORY_RPC . '?' . $q, null, 'count=exact'];
            } elseif ($key === 'appointments' && $this->cachedAppointments === null) {
                $q = http_build_query([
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
                    'order' => 'appointment_code.asc',
                    'limit' => 100,
                ], '', '&', PHP_QUERY_RFC3986);
                $requests['appointments'] = ['GET', '/rest/v1/appointments?' . $q, null, 'count=exact'];
            }
        }

        if (count($requests) < 2) {
            return;
        }

        $mh = curl_multi_init();
        $handles = [];
        $ranges = [];

        try {
            foreach ($requests as $key => [$method, $path, $body, $prefer]) {
                $ch = curl_init();
                if ($ch === false) {
                    continue;
                }
                $headers = [
                    'Accept: application/json',
                    'apikey: ' . $apiKey,
                    'Authorization: Bearer ' . $this->accessToken,
                ];
                if ($prefer !== null) {
                    $headers[] = 'Prefer: ' . $prefer;
                }
                $ranges[$key] = null;
                $opts = [
                    CURLOPT_URL => $baseUrl . $path,
                    CURLOPT_CUSTOMREQUEST => $method,
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_FOLLOWLOCATION => false,
                    CURLOPT_SSL_VERIFYPEER => true,
                    CURLOPT_SSL_VERIFYHOST => 2,
                    CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
                    CURLOPT_TCP_KEEPALIVE => 1,
                    CURLOPT_CONNECTTIMEOUT => $connectTimeout,
                    CURLOPT_TIMEOUT => $timeout,
                ];
                if ($prefer === 'count=exact') {
                    $opts[CURLOPT_HEADERFUNCTION] = static function ($h, string $line) use (&$ranges, $key): int {
                        if (stripos($line, 'Content-Range:') === 0) {
                            $ranges[$key] = trim(substr($line, strlen('Content-Range:')));
                        }
                        return strlen($line);
                    };
                }
                if ($body !== null) {
                    $opts[CURLOPT_POSTFIELDS] = json_encode($body, JSON_THROW_ON_ERROR);
                    $headers[] = 'Content-Type: application/json';
                }
                $opts[CURLOPT_HTTPHEADER] = $headers;
                curl_setopt_array($ch, $opts);
                curl_multi_add_handle($mh, $ch);
                $handles[$key] = $ch;
            }

            $active = null;
            do {
                $mrc = curl_multi_exec($mh, $active);
                if ($active > 0 && curl_multi_select($mh, 0.05) === -1) {
                    usleep(1000);
                }
            } while ($active > 0 && $mrc === CURLM_OK);

            foreach ($handles as $key => $ch) {
                $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
                $raw = curl_multi_getcontent($ch);
                curl_multi_remove_handle($mh, $ch);
                unset($handles[$key]);
                if ($status < 200 || $status >= 300 || !is_string($raw) || $raw === '') {
                    continue;
                }
                $data = json_decode($raw, true);
                if (!is_array($data)) {
                    continue;
                }

                if (($key === 'profile' || $key === 'profile_personal') && count($data) <= 1) {
                    $this->cachedProfile = $data[0] ?? null;
                    $this->cachedProfileLoaded = true;
                    $this->cachedProfileIncludesPersonal = ($key === 'profile_personal');
                } elseif ($key === 'unread_count') {
                    $rangeHeader = $ranges[$key] ?? null;
                    if (is_string($rangeHeader) && preg_match('~/([0-9]+)$~D', $rangeHeader, $m)) {
                        $this->cachedUnreadCount = (int) $m[1];
                    }
                } elseif ($key === 'doctors' && array_is_list($data) && count($data) < 100) {
                    $this->cachedDoctors = $data;
                } elseif ($key === 'services' && array_is_list($data)) {
                    $this->cachedEligibleServices = $data;
                } elseif (str_starts_with($key, 'notifications:')) {
                    $lim = (int) substr($key, strlen('notifications:'));
                    $this->cachedNotificationsByLimit[$lim] = $data;
                } elseif ($key === 'appointment_labels' && array_is_list($data)) {
                    $rangeHeader = $ranges[$key] ?? null;
                    $totalCount = (is_string($rangeHeader) && preg_match('~/([0-9]+)$~D', $rangeHeader, $m)) ? (int) $m[1] : null;
                    if (($totalCount !== null && count($data) >= $totalCount) || ($totalCount === null && count($data) < 100)) {
                        $labels = [];
                        $valid = true;
                        foreach ($data as $row) {
                            $code = is_array($row) ? ($row['appointment_code'] ?? null) : null;
                            if (!is_string($code) || $code === '' || isset($labels[$code])) {
                                $valid = false;
                                break;
                            }
                            $labels[$code] = $row;
                        }
                        if ($valid) {
                            $this->cachedAppointmentLabels = $labels;
                        }
                    }
                } elseif ($key === 'consultation_history' && array_is_list($data)) {
                    $rangeHeader = $ranges[$key] ?? null;
                    $totalCount = (is_string($rangeHeader) && preg_match('~/([0-9]+)$~D', $rangeHeader, $m)) ? (int) $m[1] : null;
                    if (($totalCount !== null && count($data) >= $totalCount) || ($totalCount === null && count($data) < 100)) {
                        $history = [];
                        $valid = true;
                        foreach ($data as $row) {
                            if (!is_array($row)) {
                                $valid = false;
                                break;
                            }
                            $cid = $row['consultation_id'] ?? null;
                            $ccode = $row['consultation_code'] ?? null;
                            if (!is_string($cid) || !self::isConsultationId($cid) || !is_string($ccode) || trim($ccode) === '' || isset($history[strtolower($cid)])) {
                                $valid = false;
                                break;
                            }
                            try {
                                $history[strtolower($cid)] = [
                                    'consultation_id' => strtolower($cid),
                                    'consultation_code' => $ccode,
                                    'appointment_id' => self::consultationAppointmentId($row),
                                    'completed_at' => self::consultationTimestamp($row['completed_at'] ?? null),
                                    'published_at' => self::consultationTimestamp($row['published_at'] ?? null),
                                ];
                            } catch (Throwable) {
                                $valid = false;
                                break;
                            }
                        }
                        if ($valid) {
                            $this->cachedConsultationHistory = array_values($history);
                        }
                    }
                } elseif ($key === 'appointments' && array_is_list($data)) {
                    $rangeHeader = $ranges[$key] ?? null;
                    $totalCount = (is_string($rangeHeader) && preg_match('~/([0-9]+)$~D', $rangeHeader, $m)) ? (int) $m[1] : null;
                    if (($totalCount !== null && count($data) >= $totalCount) || ($totalCount === null && count($data) < 100)) {
                        $appts = [];
                        $valid = true;
                        foreach ($data as $row) {
                            $code = is_array($row) ? ($row['appointment_code'] ?? null) : null;
                            if (!is_string($code) || $code === '' || isset($appts[$code])) {
                                $valid = false;
                                break;
                            }
                            $appts[$code] = $row;
                        }
                        if ($valid) {
                            $this->cachedAppointments = array_values($appts);
                        }
                    }
                }
            }
        } catch (Throwable) {
            // Safe fallback: individual service methods will fetch normally.
        } finally {
            foreach ($handles as $ch) {
                curl_multi_remove_handle($mh, $ch);
            }
            unset($handles);
            curl_multi_close($mh);
        }
    }

    // Get the authenticated patient's profile.
    public function getProfile(bool $includePersonalDetails = false): ?array
    {
        if ($this->cachedProfileLoaded && (!$includePersonalDetails || $this->cachedProfileIncludesPersonal)) {
            return $this->cachedProfile;
        }
        $columns = ['id', 'account_id', 'patient_code', 'full_name', 'contact_number'];
        $preferenceColumns = ['preferred_clinic_id', 'preferred_service_id', 'appointment_reminders_enabled', 'reminder_lead_hours'];
        if ($includePersonalDetails) {
            $columns = array_merge($columns, ['date_of_birth', 'gender', 'address'], $preferenceColumns);
        }

        $query = http_build_query([
            'select' => implode(',', $columns),
            'account_id' => 'eq.' . $this->accountId,
            'limit' => 2,
        ], '', '&', PHP_QUERY_RFC3986);

        try {
            $profiles = $this->client->request(
                'GET',
                '/rest/v1/patient_profiles?' . $query,
                null,
                $this->accessToken
            );
            $this->preferencesSchemaAvailable = true;
        } catch (SupabaseException $error) {
            if (!$includePersonalDetails || !in_array($error->apiCode, ['PGRST204', '42703'], true)) {
                throw $error;
            }
            $legacyColumns = ['id', 'account_id', 'patient_code', 'full_name', 'contact_number', 'date_of_birth', 'gender', 'address'];
            $legacyQuery = http_build_query([
                'select' => implode(',', $legacyColumns),
                'account_id' => 'eq.' . $this->accountId,
                'limit' => 2,
            ], '', '&', PHP_QUERY_RFC3986);
            $profiles = $this->client->request(
                'GET',
                '/rest/v1/patient_profiles?' . $legacyQuery,
                null,
                $this->accessToken
            );
            $this->preferencesSchemaAvailable = false;
        }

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

        $profile = $profiles[0] ?? null;
        if (is_array($profile) && $includePersonalDetails && !$this->preferencesSchemaAvailable) {
            $profile += [
                'preferred_clinic_id' => null,
                'preferred_service_id' => null,
                'appointment_reminders_enabled' => true,
                'reminder_lead_hours' => self::DEFAULT_REMINDER_LEAD_HOURS,
            ];
        }

        $this->cachedProfile = $profile;
        $this->cachedProfileLoaded = true;
        $this->cachedProfileIncludesPersonal = $includePersonalDetails;

        return $this->cachedProfile;
    }

    public function arePreferencesSchemaAvailable(): bool
    {
        return $this->preferencesSchemaAvailable;
    }

    public const PROFILE_EDIT_FIELDS = ['date_of_birth', 'gender', 'contact_number', 'address'];
    public const PROFILE_GENDERS = ['Male', 'Female', 'Other'];
    public const PREFERENCE_FIELDS = [
        'preferred_clinic_id',
        'preferred_service_id',
        'appointment_reminders_enabled',
        'reminder_lead_hours',
    ];
    public const REMINDER_LEAD_HOURS = [1, 2, 6, 12, 24, 48, 72];
    public const DEFAULT_REMINDER_LEAD_HOURS = 24;
    private const PREFERENCE_UUID_PATTERN = '/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/i';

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
            $response = $this->mutationClient()->request('POST', '/rest/v1/rpc/update_patient_profile', [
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

    /**
     * Fetches active eligible clinics and consultation types (healthcare_services) for preference controls.
     *
     * @return array{available: bool, backend_unavailable: bool, clinics: array<string, string>, services: array<string, string>}
     */
    public function getPreferenceCatalog(): array
    {
        if ($this->cachedPreferenceCatalog !== null) {
            return $this->cachedPreferenceCatalog;
        }

        try {
            $raw = $this->client->request(
                'POST',
                '/rest/v1/rpc/list_eligible_preference_options',
                new stdClass(),
                $this->accessToken
            );
        } catch (SupabaseException $error) {
            if (in_array($error->apiCode, ['PGRST202', '42883'], true)) {
                return [
                    'available' => false,
                    'backend_unavailable' => true,
                    'clinics' => [],
                    'services' => [],
                ];
            }
            throw $error;
        }

        if (!is_array($raw)
            || !is_array($raw['clinics'] ?? null) || !array_is_list($raw['clinics'])
            || !is_array($raw['services'] ?? null) || !array_is_list($raw['services'])) {
            throw new SupabaseException('Invalid preference catalog response.');
        }

        $normalize = static function (array $items): array {
            $out = [];
            foreach ($items as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $id = is_string($item['id'] ?? null) ? strtolower(trim($item['id'])) : '';
                $name = is_string($item['name'] ?? null) ? trim($item['name']) : '';
                if (preg_match(self::PREFERENCE_UUID_PATTERN, $id) && $name !== '') {
                    $out[$id] = $name;
                }
            }
            return $out;
        };

        $this->cachedPreferenceCatalog = [
            'available' => true,
            'backend_unavailable' => false,
            'clinics' => $normalize($raw['clinics']),
            'services' => $normalize($raw['services']),
        ];

        return $this->cachedPreferenceCatalog;
    }

    public static function defaultPreferencesResetPatch(): array
    {
        return [
            'preferred_clinic_id' => null,
            'preferred_service_id' => null,
            'appointment_reminders_enabled' => true,
            'reminder_lead_hours' => self::DEFAULT_REMINDER_LEAD_HOURS,
        ];
    }

    public static function getPreferenceEditSnapshot(array $profile): array
    {
        $clinicRaw = $profile['preferred_clinic_id'] ?? null;
        $serviceRaw = $profile['preferred_service_id'] ?? null;
        $remindersRaw = $profile['appointment_reminders_enabled'] ?? true;
        $leadRaw = $profile['reminder_lead_hours'] ?? ($remindersRaw ? self::DEFAULT_REMINDER_LEAD_HOURS : null);

        if ($clinicRaw !== null && (!is_string($clinicRaw) || !preg_match(self::PREFERENCE_UUID_PATTERN, $clinicRaw))) {
            throw new RuntimeException('Invalid preferred clinic snapshot.');
        }
        if ($serviceRaw !== null && (!is_string($serviceRaw) || !preg_match(self::PREFERENCE_UUID_PATTERN, $serviceRaw))) {
            throw new RuntimeException('Invalid preferred service snapshot.');
        }
        if (!is_bool($remindersRaw)) {
            throw new RuntimeException('Invalid reminder snapshot.');
        }
        if ($leadRaw !== null && (!is_int($leadRaw) || !in_array($leadRaw, self::REMINDER_LEAD_HOURS, true))) {
            throw new RuntimeException('Invalid reminder lead snapshot.');
        }

        return [
            'preferred_clinic_id' => $clinicRaw === null ? null : strtolower($clinicRaw),
            'preferred_service_id' => $serviceRaw === null ? null : strtolower($serviceRaw),
            'appointment_reminders_enabled' => $remindersRaw,
            'reminder_lead_hours' => $leadRaw,
        ];
    }

    public static function validatePreferencePatch(array $patch, ?array $expected = null, ?array $catalog = null): array
    {
        $values = [];
        $errors = [];

        foreach ($patch as $field => $value) {
            if (!in_array($field, self::PREFERENCE_FIELDS, true)) {
                $errors['_form'] = 'The request contains an unsupported preference field.';
                continue;
            }

            if ($field === 'preferred_clinic_id' || $field === 'preferred_service_id') {
                if ($value === null) {
                    $values[$field] = null;
                    continue;
                }
                if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || str_contains($value, "\0")) {
                    $errors[$field] = 'Select a valid option.';
                    continue;
                }
                $trimmed = strtolower(trim($value));
                if ($trimmed === '') {
                    $values[$field] = null;
                    continue;
                }
                if (!preg_match(self::PREFERENCE_UUID_PATTERN, $trimmed)) {
                    $errors[$field] = 'Select a valid option.';
                    continue;
                }
                $expectedVal = $expected[$field] ?? null;
                if ($catalog !== null && ($catalog['available'] ?? false) === true && $trimmed !== $expectedVal) {
                    $bucket = $field === 'preferred_clinic_id' ? 'clinics' : 'services';
                    if (!isset($catalog[$bucket][$trimmed])) {
                        $errors[$field] = $field === 'preferred_clinic_id'
                            ? 'Selected clinic is invalid or no longer active.'
                            : 'Selected consultation type is invalid or no longer active.';
                        continue;
                    }
                }
                $values[$field] = $trimmed;
                continue;
            }

            if ($field === 'appointment_reminders_enabled') {
                if (is_bool($value)) {
                    $values[$field] = $value;
                } elseif (is_string($value)) {
                    $norm = strtolower(trim($value));
                    if (in_array($norm, ['1', 'true', 'on', 'yes'], true)) {
                        $values[$field] = true;
                    } elseif (in_array($norm, ['0', 'false', 'off', 'no'], true)) {
                        $values[$field] = false;
                    } else {
                        $errors[$field] = 'Choose whether appointment reminders are enabled.';
                    }
                } else {
                    $errors[$field] = 'Choose whether appointment reminders are enabled.';
                }
                continue;
            }

            if ($field === 'reminder_lead_hours') {
                if ($value === null || $value === '') {
                    $values[$field] = null;
                    continue;
                }
                if (is_int($value) && in_array($value, self::REMINDER_LEAD_HOURS, true)) {
                    $values[$field] = $value;
                } elseif (is_string($value) && in_array(trim($value), ['1', '2', '6', '12', '24', '48', '72'], true)) {
                    $values[$field] = (int) trim($value);
                } else {
                    $errors[$field] = 'Select a valid reminder lead time.';
                }
            }
        }

        if ($errors === []) {
            $nextReminders = array_key_exists('appointment_reminders_enabled', $values)
                ? $values['appointment_reminders_enabled']
                : ($expected['appointment_reminders_enabled'] ?? true);
            $nextLead = array_key_exists('reminder_lead_hours', $values)
                ? $values['reminder_lead_hours']
                : ($expected['reminder_lead_hours'] ?? null);

            if ($nextReminders === false && $nextLead !== null) {
                $errors['reminder_lead_hours'] = 'Reminder lead time must be cleared when reminders are disabled.';
            } elseif ($nextReminders === true && ($nextLead === null || !in_array($nextLead, self::REMINDER_LEAD_HOURS, true))) {
                $errors['reminder_lead_hours'] = 'Select a reminder lead time when reminders are enabled.';
            }
        }

        return ['values' => $values, 'errors' => $errors];
    }

    public function updatePreferences(array $patch, array $expected, ?array $catalog = null): array
    {
        if (!self::profileEditingEnabled()) {
            return ['status' => 'unauthorized'];
        }
        $snapshot = self::getPreferenceEditSnapshot($expected);
        $validated = self::validatePreferencePatch($patch, $snapshot, $catalog);
        if ($validated['errors'] !== []) {
            return ['status' => 'validation', 'errors' => $validated['errors']];
        }

        $this->cachedProfile = null;
        $this->cachedProfileLoaded = false;
        $this->cachedProfileIncludesPersonal = false;

        try {
            $response = $this->mutationClient()->request('POST', '/rest/v1/rpc/update_patient_preferences', [
                'p_patch' => (object) $validated['values'],
                'p_expected' => (object) $snapshot,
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

        if ($this->cachedAppointments !== null) {
            $appointments = array_values(array_filter(
                $this->cachedAppointments,
                static fn(array $row): bool => ($row['patient_id'] ?? null) === $profile['id']
            ));
        } else {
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
        }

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

        $labels = $this->cachedAppointmentLabels ?? $this->getAppointmentPages(self::APPOINTMENT_LABELS_RPC, [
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
        $bundle = $this->loadAppointmentDetailBundle($reference);
        $detail = $bundle['appointment'];
        if ($detail === null || isset($detail['clinic_service_id'], $detail['slot_id'])) {
            return $detail;
        }

        $appointment = $this->getOwnedAppointment($reference, $bundle['profile']);
        if ($appointment === null) {
            return null;
        }
        if ($appointment['id'] !== $detail['id'] || $appointment['version'] !== $detail['version']) {
            throw new SupabaseException('Appointment changed while loading its details.');
        }

        return $detail + $appointment;
    }

    private function getLegacyAppointmentDetails(string $reference): ?array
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
        $bundle = $this->loadAppointmentDetailBundle($reference);
        $appointment = $bundle['appointment'];
        if ($appointment === null) {
            return 'unavailable';
        }
        if ($appointment['version'] !== $reviewed['version']) {
            return 'changed';
        }
        if ($reviewed['expires_at'] <= (new DateTimeImmutable('now'))->format('U.u')) {
            return 'expired';
        }

        $proposal = $appointment['reschedule'];
        if ($proposal === null) {
            return $reviewed['expires_at'] <= (new DateTimeImmutable('now'))->format('U.u')
                ? 'expired'
                : 'unavailable';
        }
        if ($proposal !== $reviewed || !self::canRespondToReschedule($appointment, $proposal)) {
            return 'changed';
        }

        try {
            $response = $this->mutationClient()->request(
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
            $response = $this->mutationClient()->request(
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
            'select' => 'id,appointment_code,patient_id,doctor_id,clinic_id,clinic_service_id,slot_id,appointment_start,appointment_end,status,booking_reason,created_at,version',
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

    private function requestAppointmentRows(
        string $resource,
        array $query,
        ?string $prefer = null,
        ?string &$contentRange = null
    ): array {
        $rows = $this->client->request(
            'GET',
            '/rest/v1/' . $resource . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986),
            null,
            $this->accessToken,
            $prefer,
            $contentRange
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
        $totalCount = null;

        // Continue until Content-Range confirms all rows are fetched or an empty page is returned.
        do {
            $range = null;
            $page = $this->requestAppointmentRows($resource, $query, 'count=exact', $range);
            if ($totalCount === null && is_string($range) && preg_match('~/([0-9]+)$~D', $range, $matches)) {
                $totalCount = (int) $matches[1];
            }

            foreach ($page as $row) {
                $code = $row['appointment_code'] ?? null;
                if (!is_string($code) || $code === '' || isset($rows[$code])) {
                    throw new SupabaseException('Invalid appointment pagination.');
                }
                $rows[$code] = $row;
                $query['appointment_code'] = 'gt.' . $code;
            }
            if ($totalCount !== null && count($rows) >= $totalCount) {
                break;
            }
        } while ($page !== []);

        return $rows;
    }

    // Get the patient's recent notifications.
    public function getNotifications(int $limit = 5): array
    {
        $limit = max(1, min($limit, 50));
        if (isset($this->cachedNotificationsByLimit[$limit])) {
            return $this->cachedNotificationsByLimit[$limit];
        }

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

        $this->cachedNotificationsByLimit[$limit] = $notifications;

        return $notifications;
    }

    public static function isConsultationId(string $id): bool
    {
        return preg_match('/\A[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\z/i', $id) === 1;
    }

    public function getConsultationHistory(): array
    {
        if ($this->cachedConsultationHistory !== null) {
            return $this->cachedConsultationHistory;
        }
        $history = [];
        $query = ['order' => 'completed_at.desc,consultation_id.asc', 'limit' => 100, 'offset' => 0];
        $totalCount = null;
        do {
            $range = null;
            $rows = $this->getConsultationHistoryRows($query, 'count=exact', $range);
            if ($totalCount === null && is_string($range) && preg_match('~/([0-9]+)$~D', $range, $matches)) {
                $totalCount = (int) $matches[1];
            }
            foreach ($rows as $row) {
                $id = $row['consultation_id'];
                if (isset($history[$id])) {
                    throw new SupabaseException('Invalid consultation pagination.');
                }
                $history[$id] = $row;
            }
            if ($totalCount !== null && count($history) >= $totalCount) {
                break;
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
        $matchedRow = null;
        if ($this->cachedConsultationHistory !== null) {
            foreach ($this->cachedConsultationHistory as $entry) {
                if (($entry['consultation_id'] ?? null) === $id) {
                    $matchedRow = $entry;
                    break;
                }
            }
            if ($matchedRow === null) {
                return null;
            }
        } else {
            $history = $this->getConsultationHistoryRows(['consultation_id' => 'eq.' . $id, 'limit' => 1]);
            if ($history === [] || $history[0]['consultation_id'] !== $id) {
                return null;
            }
            $matchedRow = $history[0];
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
        return [
            'consultation' => $matchedRow,
            'summary' => $this->parsePublishedConsultationSummary($summary, $matchedRow['consultation_code']),
        ];
    }

    public function findPublishedConsultationIdForAppointment(string $appointmentId): ?string
    {
        if (!self::isConsultationId($appointmentId)) {
            return null;
        }

        $rows = $this->getConsultationHistoryRows(['appointment_id' => 'eq.' . strtolower($appointmentId), 'limit' => 1]);
        return ($rows[0]['appointment_id'] ?? null) === strtolower($appointmentId)
            ? $rows[0]['consultation_id']
            : null;
    }

    public function findPublishedConsultationAppointmentId(string $consultationId): ?string
    {
        if (!self::isConsultationId($consultationId)) {
            return null;
        }

        $id = strtolower($consultationId);
        $rows = $this->getConsultationHistoryRows(['consultation_id' => 'eq.' . $id, 'limit' => 1]);
        return ($rows[0]['consultation_id'] ?? null) === $id ? $rows[0]['appointment_id'] : null;
    }

    private function parsePublishedConsultationSummary(mixed $summary, string $expectedCode): array
    {
        if (!is_array($summary) || ($summary['consultation_code'] ?? null) !== $expectedCode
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
            'version' => $summary['version'],
            'published_at' => self::consultationTimestamp($summary['published_at'] ?? null),
            'patient_summary' => self::consultationText($summary, 'patient_summary'),
            'medical_advice' => self::consultationText($summary, 'medical_advice'),
            'follow_up_date' => $followUpDate,
            'prescriptions' => $prescriptions,
        ];
    }

    private function callReadBundleRpc(string $rpcName, array $params): ?array
    {
        try {
            $result = $this->client->request('POST', '/rest/v1/rpc/' . $rpcName, $params, $this->accessToken);
        } catch (SupabaseException $error) {
            if (in_array($error->apiCode, ['PGRST202', '42883'], true)) {
                return null;
            }
            throw $error;
        }
        if (!is_array($result)) {
            throw new SupabaseException('Invalid bundle response.');
        }
        return $result;
    }

    private function applyBundleHeaderState(array $bundle): ?array
    {
        if (!array_key_exists('profile', $bundle) || !array_key_exists('unread_count', $bundle)) {
            throw new SupabaseException('Invalid bundle header response.');
        }
        $profile = $bundle['profile'];
        if ($profile !== null) {
            if (!is_array($profile) || ($profile['account_id'] ?? null) !== $this->accountId || !is_string($profile['id'] ?? null)) {
                throw new SupabaseException('Invalid bundle profile response.');
            }
        }
        $unread = $bundle['unread_count'];
        if (!is_int($unread) || $unread < 0) {
            throw new SupabaseException('Invalid bundle unread count response.');
        }
        $this->cachedProfile = $profile;
        $this->cachedProfileLoaded = true;
        $this->cachedProfileIncludesPersonal = false;
        $this->cachedUnreadCount = $unread;
        return $profile;
    }

    public function loadDashboardBundle(int $notificationsLimit = 5): array
    {
        $limit = max(1, min($notificationsLimit, 50));
        $bundle = $this->callReadBundleRpc('get_patient_dashboard_bundle', ['notifications_limit' => $limit]);
        if ($bundle === null) {
            $this->prefetch(['profile', 'notifications', 'unread_count', 'services', 'appointment_labels', 'appointments'], ['notifications_limit' => $limit]);
            $profile = $this->getProfile();
            return [
                'profile' => $profile,
                'unread_count' => $this->getUnreadNotificationCount(),
                'notifications' => $this->getNotifications($limit),
                'services' => $this->getEligibleClinicServices(),
                'appointments' => $profile !== null ? $this->getAppointmentHistory() : [],
            ];
        }

        $profile = $this->applyBundleHeaderState($bundle);
        $notifications = $bundle['notifications'] ?? null;
        $services = $bundle['services'] ?? null;
        $appointments = $bundle['appointments'] ?? null;
        if (!is_array($notifications) || !array_is_list($notifications)
            || !is_array($services) || !array_is_list($services)
            || !is_array($appointments) || !array_is_list($appointments)) {
            throw new SupabaseException('Invalid dashboard bundle payload.');
        }

        $allAppointments = [];
        $pageRows = $appointments;
        $hasMore = !empty($bundle['has_more_appointments']);
        while (true) {
            $lastCode = null;
            foreach ($pageRows as $row) {
                $code = is_array($row) ? ($row['appointment_code'] ?? null) : null;
                if (!is_array($row) || !is_string($code) || $code === '' || isset($allAppointments[$code])
                    || ($profile !== null && ($row['patient_id'] ?? null) !== $profile['id'])) {
                    throw new SupabaseException('Invalid dashboard appointment ownership.');
                }
                $allAppointments[$code] = $row;
                $lastCode = $code;
            }
            if (!$hasMore) {
                break;
            }
            if ($lastCode === null) {
                throw new SupabaseException('Dashboard appointment page is missing its cursor.');
            }
            $nextPage = $this->callReadBundleRpc('get_patient_dashboard_bundle', [
                'notifications_limit' => $limit,
                'appointments_limit' => 100,
                'after_appointment_code' => $lastCode,
            ]);
            if ($nextPage === null) {
                throw new SupabaseException('Dashboard bundle pagination RPC unavailable.');
            }
            $pageRows = $nextPage['appointments'] ?? null;
            if (!is_array($pageRows) || !array_is_list($pageRows)) {
                throw new SupabaseException('Invalid dashboard appointment page.');
            }
            $hasMore = !empty($nextPage['has_more_appointments']);
        }

        $this->cachedNotificationsByLimit[$limit] = $notifications;
        $this->cachedEligibleServices = $services;
        return [
            'profile' => $profile,
            'unread_count' => $this->cachedUnreadCount ?? 0,
            'notifications' => $notifications,
            'services' => $services,
            'appointments' => array_values($allAppointments),
        ];
    }

    public function loadAppointmentsBundle(int $appointmentsLimit = 100): array
    {
        $limit = max(1, min($appointmentsLimit, 100));
        $bundle = $this->callReadBundleRpc('get_patient_appointments_bundle', ['appointments_limit' => $limit]);
        if ($bundle === null) {
            $this->prefetch(['profile', 'unread_count', 'appointment_labels', 'appointments']);
            $profile = $this->getProfile();
            $appointments = $profile !== null ? $this->getAppointmentHistory() : [];
            $doctorCodes = $appointments !== [] ? $this->resolveAppointmentDoctorCodes(array_column($appointments, 'id')) : [];
            return [
                'profile' => $profile,
                'unread_count' => $this->getUnreadNotificationCount(),
                'appointments' => $appointments,
                'doctor_codes' => $doctorCodes,
            ];
        }

        $profile = $this->applyBundleHeaderState($bundle);
        $appointments = $bundle['appointments'] ?? null;
        if (!is_array($appointments) || !array_is_list($appointments)) {
            throw new SupabaseException('Invalid appointments bundle payload.');
        }

        $allAppointments = [];
        $doctorCodes = [];
        $pageRows = $appointments;
        $hasMore = !empty($bundle['has_more_appointments']);
        while (true) {
            $lastCode = null;
            foreach ($pageRows as $row) {
                $apptCode = is_array($row) ? ($row['appointment_code'] ?? null) : null;
                if (!is_array($row) || !is_string($row['id'] ?? null) || !is_string($apptCode) || $apptCode === '' || isset($allAppointments[$apptCode])
                    || ($profile !== null && ($row['patient_id'] ?? null) !== $profile['id'])) {
                    throw new SupabaseException('Invalid appointments bundle row.');
                }
                $allAppointments[$apptCode] = $row;
                $lastCode = $apptCode;
                $code = $row['doctor_code'] ?? null;
                if (is_string($code) && $code !== '' && $code === trim($code) && strlen($code) <= 100 && !preg_match('/[[:cntrl:]]/', $code)) {
                    $doctorCodes[$row['id']] = $code;
                }
            }
            if (!$hasMore) {
                break;
            }
            if ($lastCode === null) {
                throw new SupabaseException('Appointment history page is missing its cursor.');
            }
            $nextPage = $this->callReadBundleRpc('get_patient_appointments_bundle', [
                'appointments_limit' => $limit,
                'after_appointment_code' => $lastCode,
            ]);
            if ($nextPage === null) {
                throw new SupabaseException('Appointments bundle pagination RPC unavailable.');
            }
            $pageRows = $nextPage['appointments'] ?? null;
            if (!is_array($pageRows) || !array_is_list($pageRows)) {
                throw new SupabaseException('Invalid appointment history page.');
            }
            $hasMore = !empty($nextPage['has_more_appointments']);
        }

        $sorted = array_values($allAppointments);
        usort($sorted, static fn(array $a, array $b): int =>
            new DateTimeImmutable($b['appointment_start']) <=> new DateTimeImmutable($a['appointment_start'])
            ?: strcmp($a['id'], $b['id'])
        );

        return [
            'profile' => $profile,
            'unread_count' => $this->cachedUnreadCount ?? 0,
            'appointments' => $sorted,
            'doctor_codes' => $doctorCodes,
        ];
    }

    public function loadAppointmentDetailBundle(string $reference): array
    {
        if (!self::isAppointmentReference($reference)) {
            throw new InvalidArgumentException('Invalid appointment reference.');
        }
        $bundle = $this->callReadBundleRpc('get_patient_appointment_detail_bundle', ['appointment_reference' => $reference]);
        if ($bundle === null) {
            $this->prefetch(['profile', 'unread_count']);
            return [
                'profile' => $this->getProfile(),
                'unread_count' => $this->getUnreadNotificationCount(),
                'appointment' => $this->getLegacyAppointmentDetails($reference),
            ];
        }

        $profile = $this->applyBundleHeaderState($bundle);
        if (!array_key_exists('appointment', $bundle)) {
            throw new SupabaseException('Invalid appointment detail bundle payload.');
        }
        $appt = $bundle['appointment'];
        if ($appt === null || $profile === null) {
            return [
                'profile' => $profile,
                'unread_count' => $this->cachedUnreadCount ?? 0,
                'appointment' => null,
            ];
        }
        if (!is_array($appt) || ($appt['patient_id'] ?? null) !== $profile['id'] || ($appt['appointment_code'] ?? null) !== $reference) {
            throw new SupabaseException('Invalid appointment detail ownership.');
        }
        $appt['patient_name'] = $profile['full_name'];
        $appt['reschedule'] = self::getPendingReschedule($appt, $appt);
        return [
            'profile' => $profile,
            'unread_count' => $this->cachedUnreadCount ?? 0,
            'appointment' => $appt,
        ];
    }

    public function loadNotificationsBundle(int $notificationsLimit = 25): array
    {
        $limit = max(1, min($notificationsLimit, 50));
        $bundle = $this->callReadBundleRpc('get_patient_notifications_bundle', ['notifications_limit' => $limit]);
        if ($bundle === null) {
            $this->prefetch(['notifications', 'profile', 'unread_count'], ['notifications_limit' => $limit]);
            $notifications = $this->getNotifications($limit);
            $profile = $this->getProfile();
            try {
                $unread = $this->getUnreadNotificationCount();
            } catch (SupabaseException) {
                $unread = null;
            }
            $appointmentIds = [];
            foreach ($notifications as $notification) {
                if (($notification['reference_type'] ?? null) === 'appointment' && is_string($notification['reference_id'] ?? null)) {
                    $appointmentIds[] = $notification['reference_id'];
                }
            }
            $refs = $appointmentIds !== [] ? $this->resolveAppointmentReferencesByIds($appointmentIds) : [];
            return [
                'profile' => $profile,
                'unread_count' => $unread,
                'notifications' => $notifications,
                'appointment_references' => $refs,
            ];
        }

        $profile = $this->applyBundleHeaderState($bundle);
        $notifications = $bundle['notifications'] ?? null;
        $rawRefs = $bundle['appointment_references'] ?? null;
        if (!is_array($notifications) || !array_is_list($notifications) || !is_array($rawRefs)) {
            throw new SupabaseException('Invalid notifications bundle payload.');
        }
        $refs = [];
        foreach ($rawRefs as $id => $code) {
            if (is_string($id) && preg_match('/\A[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\z/i', $id)
                && is_string($code) && self::isAppointmentReference($code)) {
                $refs[strtolower($id)] = $code;
            }
        }
        $this->cachedNotificationsByLimit[$limit] = $notifications;
        return [
            'profile' => $profile,
            'unread_count' => $this->cachedUnreadCount ?? 0,
            'notifications' => $notifications,
            'appointment_references' => $refs,
        ];
    }

    public function loadConsultationDetailBundle(string $id): array
    {
        if (!self::isConsultationId($id)) {
            throw new InvalidArgumentException('Invalid consultation identifier.');
        }
        $id = strtolower($id);
        $bundle = $this->callReadBundleRpc('get_patient_consultation_detail_bundle', ['consultation_id' => $id]);
        if ($bundle === null) {
            $this->prefetch(['profile', 'unread_count']);
            return [
                'profile' => $this->getProfile(),
                'unread_count' => $this->getUnreadNotificationCount(),
                'published' => $this->getPublishedConsultation($id),
            ];
        }

        $profile = $this->applyBundleHeaderState($bundle);
        if (!array_key_exists('consultation', $bundle) || !array_key_exists('summary', $bundle)) {
            throw new SupabaseException('Invalid consultation detail bundle payload.');
        }
        $rawConsultation = $bundle['consultation'];
        $rawSummary = $bundle['summary'];
        if ($rawConsultation === null || $rawSummary === null) {
            return [
                'profile' => $profile,
                'unread_count' => $this->cachedUnreadCount ?? 0,
                'published' => null,
            ];
        }
        if (!is_array($rawConsultation)
            || ($rawConsultation['consultation_id'] ?? null) !== $id
            || !is_string($rawConsultation['consultation_code'] ?? null)
            || trim($rawConsultation['consultation_code']) === '') {
            throw new SupabaseException('Invalid consultation bundle metadata.');
        }
        $consultation = [
            'consultation_id' => $id,
            'consultation_code' => $rawConsultation['consultation_code'],
            'appointment_id' => self::consultationAppointmentId($rawConsultation),
            'completed_at' => self::consultationTimestamp($rawConsultation['completed_at'] ?? null),
            'published_at' => self::consultationTimestamp($rawConsultation['published_at'] ?? null),
        ];
        return [
            'profile' => $profile,
            'unread_count' => $this->cachedUnreadCount ?? 0,
            'published' => [
                'consultation' => $consultation,
                'summary' => $this->parsePublishedConsultationSummary($rawSummary, $consultation['consultation_code']),
            ],
        ];
    }

    private function getConsultationHistoryRows(
        array $query,
        ?string $prefer = null,
        ?string &$contentRange = null
    ): array {
        $query['select'] = self::CONSULTATION_HISTORY_COLUMNS;
        $rows = $this->requestAppointmentRows(self::CONSULTATION_HISTORY_RPC, $query, $prefer, $contentRange);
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
                'appointment_id' => self::consultationAppointmentId($row),
                'completed_at' => self::consultationTimestamp($row['completed_at'] ?? null),
                'published_at' => self::consultationTimestamp($row['published_at'] ?? null),
            ];
        }

        return $history;
    }

    private static function consultationAppointmentId(array $row): ?string
    {
        $id = $row['appointment_id'] ?? null;
        return is_string($id) && self::isConsultationId($id) ? strtolower($id) : null;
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

    /** Return the display references for published consultations and owned support submissions. */
    public function resolveNotificationRecordReferences(string $type, array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('strtolower', $ids), [self::class, 'isNotificationId'])));
        if ($ids === []) {
            return [];
        }

        $filter = 'in.(' . implode(',', $ids) . ')';
        if ($type === 'consultation') {
            $column = 'consultation_id';
            $referenceColumn = 'consultation_code';
            $rows = $this->getConsultationHistoryRows([$column => $filter, 'limit' => count($ids)]);
        } elseif ($type === 'support_submission') {
            $profile = $this->getProfile();
            if ($profile === null) {
                return [];
            }
            $column = 'id';
            $referenceColumn = 'reference';
            $rows = $this->requestAppointmentRows('support_submissions', [
                'select' => 'id,reference',
                'id' => $filter,
                'patient_id' => 'eq.' . $profile['id'],
                'limit' => count($ids),
            ]);
        } else {
            return [];
        }

        $references = [];
        foreach ($rows as $row) {
            $id = $row[$column] ?? null;
            $reference = $row[$referenceColumn] ?? null;
            if (in_array($id, $ids, true) && is_string($reference) && $reference !== '') {
                $references[$id] = $reference;
            }
        }

        return $references;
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

            $result = $this->mutationClient()->request(
                'POST',
                '/rest/v1/rpc/mark_doctor_module_notification_read',
                ['notification' => $id],
                $this->accessToken
            );

            $this->cachedUnreadCount = null;
            $this->cachedNotificationsByLimit = [];

            // A void response alone cannot distinguish an update from a no-op.
            return $result === null && $this->getOwnedNotificationReadStatus($id) === true
                ? 'read'
                : 'unconfirmed';
        } catch (SupabaseException $error) {
            $this->cachedUnreadCount = null;
            $this->cachedNotificationsByLimit = [];
            return $error->apiCode === '42501' ? 'unavailable' : 'unconfirmed';
        }
    }

    public function markAllNotificationsAsRead(): int|string
    {
        try {
            $count = $this->mutationClient()->request(
                'POST',
                '/rest/v1/rpc/mark_patient_notifications_read',
                new stdClass(),
                $this->accessToken
            );
            $this->cachedUnreadCount = null;
            $this->cachedNotificationsByLimit = [];
            return is_int($count) && $count >= 0 ? $count : 'unconfirmed';
        } catch (SupabaseException $error) {
            $this->cachedUnreadCount = null;
            $this->cachedNotificationsByLimit = [];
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
        if ($this->cachedUnreadCount !== null) {
            return $this->cachedUnreadCount;
        }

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

        $this->cachedUnreadCount = (int) $matches[1];
        return $this->cachedUnreadCount;
    }

    // Get doctors available in the patient directory.
    public function getDoctors(): array
    {
        if ($this->cachedDoctors !== null) {
            return $this->cachedDoctors;
        }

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

        $this->cachedDoctors = $doctors;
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
        if ($this->cachedEligibleServices !== null) {
            return $this->cachedEligibleServices;
        }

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

        $this->cachedEligibleServices = $services;
        return $services;
    }

    public function getClinicAddresses(): array
    {
        if ($this->cachedClinicAddresses !== null) {
            return $this->cachedClinicAddresses;
        }

        $this->cachedClinicAddresses = [];
        try {
            $rows = $this->client->request(
                'POST', '/rest/v1/rpc/list_patient_clinic_locations', new stdClass(), $this->accessToken
            );
        } catch (SupabaseException) {
            return [];
        }

        if (!is_array($rows) || !array_is_list($rows)) {
            return [];
        }
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = $row['clinic_id'] ?? null;
            $address = $row['address'] ?? null;
            if (is_string($id) && preg_match(self::PREFERENCE_UUID_PATTERN, $id)
                && is_string($address) && trim($address) !== '') {
                $this->cachedClinicAddresses[strtolower($id)] ??= trim($address);
            }
        }
        return $this->cachedClinicAddresses;
    }

    public const DIRECTORY_AVAILABILITY_FILTERS = ['', 'has_open_slots', 'today', 'next_7_days'];

    /**
     * Loads eligible healthcare services, clinics, and per-(doctor, clinic, service) availability.
     * Falls back strictly on PGRST202/42883 to existing directory RPCs with availability_known=false.
     */
    public function getServicesDirectory(): array
    {
        if ($this->cachedServicesDirectory !== null) {
            return $this->cachedServicesDirectory;
        }

        try {
            $raw = $this->client->request(
                'POST',
                '/rest/v1/rpc/list_patient_services_and_availability',
                new stdClass(),
                $this->accessToken
            );
            if (!is_array($raw) || !isset($raw['services'], $raw['clinics'], $raw['offerings'])
                || !is_array($raw['services']) || !is_array($raw['clinics']) || !is_array($raw['offerings'])) {
                throw new SupabaseException('Invalid services directory response.');
            }
            $this->cachedServicesDirectory = [
                'availability_known' => true,
                'services' => $raw['services'],
                'clinics' => $raw['clinics'],
                'offerings' => $raw['offerings'],
            ];
            return $this->cachedServicesDirectory;
        } catch (SupabaseException $error) {
            if (!in_array($error->apiCode, ['PGRST202', '42883'], true)) {
                throw $error;
            }
        }

        // Strict PGRST202/42883 fallback: build services/clinics/offerings from existing RPCs without fabricating availability.
        $doctors = $this->getDoctors();
        $clinicServices = $this->getEligibleClinicServices();
        $csMap = [];
        foreach ($clinicServices as $cs) {
            $cName = (string) ($cs['clinic_name'] ?? '');
            $sName = (string) ($cs['service_name'] ?? '');
            $csId = (string) ($cs['clinic_service_id'] ?? '');
            if ($cName !== '' && $sName !== '' && $csId !== '') {
                $csMap[$cName . "\0" . $sName] = $csId;
            }
        }

        $servicesByKey = [];
        $clinicsByKey = [];
        $offerings = [];
        foreach ($doctors as $doc) {
            $dCode = (string) ($doc['doctor_code'] ?? '');
            $dName = (string) ($doc['full_name'] ?? '');
            foreach ($doc['assignments'] ?? [] as $asgn) {
                $cCode = (string) ($asgn['clinic_code'] ?? '');
                $cName = (string) ($asgn['clinic'] ?? '');
                $sCode = (string) ($asgn['service_code'] ?? '');
                $sName = (string) ($asgn['service'] ?? '');
                if ($dCode === '' || $cName === '' || $sName === '') {
                    continue;
                }
                if (!isset($servicesByKey[$sName])) {
                    $servicesByKey[$sName] = [
                        'id' => null,
                        'service_code' => $sCode,
                        'name' => $sName,
                        'description' => null,
                    ];
                }
                if (!isset($clinicsByKey[$cName])) {
                    $clinicsByKey[$cName] = [
                        'id' => null,
                        'clinic_code' => $cCode,
                        'name' => $cName,
                        'timezone' => 'Asia/Colombo',
                    ];
                }
                $offerings[] = [
                    'doctor_code' => $dCode,
                    'doctor_name' => $dName,
                    'clinic_id' => null,
                    'clinic_code' => $cCode,
                    'clinic_name' => $cName,
                    'clinic_timezone' => 'Asia/Colombo',
                    'service_id' => null,
                    'service_code' => $sCode,
                    'service_name' => $sName,
                    'clinic_service_id' => $csMap[$cName . "\0" . $sName] ?? null,
                    'has_open_slots' => null,
                    'open_slot_count' => null,
                    'available_today' => null,
                    'available_next_7_days' => null,
                    'next_available_at' => null,
                ];
            }
        }

        ksort($servicesByKey, SORT_NATURAL | SORT_FLAG_CASE);
        ksort($clinicsByKey, SORT_NATURAL | SORT_FLAG_CASE);

        $this->cachedServicesDirectory = [
            'availability_known' => false,
            'services' => array_values($servicesByKey),
            'clinics' => array_values($clinicsByKey),
            'offerings' => $offerings,
        ];
        return $this->cachedServicesDirectory;
    }

    /**
     * Resolves M18 preferred_clinic_id / preferred_service_id into canonical directory codes and display names.
     */
    public static function resolveDirectoryPreferences(?array $profile, array $directory): array
    {
        $prefClinicId = is_string($profile['preferred_clinic_id'] ?? null) ? strtolower(trim($profile['preferred_clinic_id'])) : '';
        $prefServiceId = is_string($profile['preferred_service_id'] ?? null) ? strtolower(trim($profile['preferred_service_id'])) : '';

        $clinicMatch = null;
        if ($prefClinicId !== '') {
            foreach ($directory['clinics'] ?? [] as $c) {
                if (strtolower((string) ($c['id'] ?? '')) === $prefClinicId) {
                    $clinicMatch = [
                        'id' => $prefClinicId,
                        'code' => (string) ($c['clinic_code'] ?? ''),
                        'name' => (string) ($c['name'] ?? ''),
                    ];
                    break;
                }
            }
        }

        $serviceMatch = null;
        if ($prefServiceId !== '') {
            foreach ($directory['services'] ?? [] as $s) {
                if (strtolower((string) ($s['id'] ?? '')) === $prefServiceId) {
                    $serviceMatch = [
                        'id' => $prefServiceId,
                        'code' => (string) ($s['service_code'] ?? ''),
                        'name' => (string) ($s['name'] ?? ''),
                    ];
                    break;
                }
            }
        }

        return [
            'has_saved_clinic' => $prefClinicId !== '',
            'has_saved_service' => $prefServiceId !== '',
            'clinic' => $clinicMatch,
            'service' => $serviceMatch,
            'clinic_unavailable' => $prefClinicId !== '' && $clinicMatch === null,
            'service_unavailable' => $prefServiceId !== '' && $serviceMatch === null,
        ];
    }

    /**
     * Evaluates whether an offering row matches combined clinic, service, and availability filters.
     */
    public static function offeringMatchesFilters(array $offering, string $clinicFilter, string $serviceFilter, string $availabilityFilter, bool $availabilityKnown): bool
    {
        if ($clinicFilter !== '') {
            $cId = strtolower((string) ($offering['clinic_id'] ?? ''));
            $cCode = (string) ($offering['clinic_code'] ?? '');
            $cName = (string) ($offering['clinic_name'] ?? '');
            if ($clinicFilter !== $cCode && $clinicFilter !== $cName && strtolower($clinicFilter) !== $cId) {
                return false;
            }
        }
        if ($serviceFilter !== '') {
            $sId = strtolower((string) ($offering['service_id'] ?? ''));
            $sCode = (string) ($offering['service_code'] ?? '');
            $sName = (string) ($offering['service_name'] ?? '');
            if ($serviceFilter !== $sCode && $serviceFilter !== $sName && strtolower($serviceFilter) !== $sId) {
                return false;
            }
        }
        if ($availabilityFilter !== '' && $availabilityKnown) {
            return match ($availabilityFilter) {
                'has_open_slots' => ($offering['has_open_slots'] ?? false) === true,
                'today' => ($offering['available_today'] ?? false) === true,
                'next_7_days' => ($offering['available_next_7_days'] ?? false) === true,
                default => true,
            };
        }
        return true;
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

    /** @return array<string, array<string, array<string, string>>> */
    public function getConsultationTypes(): array
    {
        if (getenv('CLINIC_PATIENT_CONSULTATION_TYPES_ENABLED') !== '1') {
            return [];
        }

        $rows = $this->requestAppointmentRows('rpc/list_patient_consultation_types', []);
        $types = [];
        foreach ($rows as $row) {
            $types[$row['doctor_code']][$row['clinic_service_id']][$row['consultation_type_id']]
                = $row['consultation_type_name'];
        }
        return $types;
    }

    /** @return array<string, string> */
    public function getBookedConsultationTypes(array $appointmentIds): array
    {
        if (getenv('CLINIC_PATIENT_CONSULTATION_TYPES_ENABLED') !== '1' || $appointmentIds === []) {
            return [];
        }
        $profile = $this->getProfile();
        if ($profile === null) {
            return [];
        }

        $types = [];
        foreach (array_chunk($appointmentIds, 50) as $batch) {
            $rows = $this->requestAppointmentRows('appointments', [
                'select' => 'id,consultation_type_name',
                'id' => 'in.(' . implode(',', $batch) . ')',
                'patient_id' => 'eq.' . $profile['id'],
            ]);
            foreach ($rows as $row) {
                if (is_string($row['consultation_type_name'] ?? null)) {
                    $types[$row['id']] = $row['consultation_type_name'];
                }
            }
        }
        return $types;
    }

    // Preserve the existing booking RPC for appointments without a selected type.
    public function bookAppointment(
        string $requestId,
        string $slotId,
        string $clinicServiceId,
        ?string $reason = null,
        ?string $consultationTypeId = null
    ): string {
        $uuidPattern =
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD';

        $ids = [$requestId, $slotId, $clinicServiceId];
        if ($consultationTypeId !== null) {
            $ids[] = $consultationTypeId;
        }
        foreach ($ids as $id) {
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

        $rpc = '/rest/v1/rpc/book_doctor_appointment';
        $parameters = [
            'request_id' => $requestId,
            'slot' => $slotId,
            'clinic_service' => $clinicServiceId,
            'reason' => $reason,
        ];
        if ($consultationTypeId !== null) {
            $rpc .= '_with_type';
            $parameters['consultation_type'] = $consultationTypeId;
        }
        $appointmentId = $this->mutationClient()->request(
            'POST',
            $rpc,
            $parameters,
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

    public static function canRescheduleAppointment(array $appointment): bool
    {
        return is_int($appointment['version'] ?? null)
            && in_array($appointment['status'] ?? null, ['pending', 'confirmed'], true)
            && empty($appointment['reschedule'])
            && (new DateTimeImmutable((string) $appointment['appointment_start'])) > new DateTimeImmutable('now');
    }

    public function getRescheduleContext(string $reference): ?array
    {
        if (!self::isAppointmentReference($reference)) {
            throw new InvalidArgumentException('Invalid appointment reference.');
        }

        return $this->getAppointmentDetails($reference);
    }

    public function getRescheduleAvailableDates(array $appointment): array
    {
        $clinicServiceId = trim((string) ($appointment['clinic_service_id'] ?? ''));
        $doctorCode = trim((string) ($appointment['doctor_code'] ?? ''));
        $currentSlotId = strtolower(trim((string) ($appointment['slot_id'] ?? '')));
        $currentApptId = strtolower(trim((string) ($appointment['id'] ?? '')));

        if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD', $clinicServiceId)
            || $doctorCode === '') {
            throw new SupabaseException('Appointment availability context is incomplete.');
        }

        $dates = $this->getAvailableBookingDates($clinicServiceId, $doctorCode);
        if ($dates === []) {
            return [];
        }

        $activeIntervals = [];
        $bundle = $this->loadAppointmentsBundle(100);
        foreach ($bundle['appointments'] as $other) {
            if (strtolower($other['id']) === $currentApptId
                || !in_array($other['status'] ?? '', ['pending', 'confirmed', 'in_progress'], true)) {
                continue;
            }
            if (empty($other['appointment_start']) || empty($other['appointment_end'])) {
                throw new SupabaseException('Invalid appointment interval.');
            }
            $activeIntervals[] = [
                new DateTimeImmutable($other['appointment_start']),
                new DateTimeImmutable($other['appointment_end']),
            ];
        }

        $filtered = [];
        foreach ($dates as $dateKey => $daySlots) {
            $kept = [];
            foreach ($daySlots as $slot) {
                $slotId = strtolower((string) ($slot['slot_id'] ?? ''));
                if ($slotId === '' || $slotId === $currentSlotId) {
                    continue;
                }
                $slotStart = new DateTimeImmutable((string) $slot['start_at']);
                $slotEnd = new DateTimeImmutable((string) $slot['end_at']);
                $overlaps = false;
                foreach ($activeIntervals as [$aStart, $aEnd]) {
                    if ($slotStart < $aEnd && $slotEnd > $aStart) {
                        $overlaps = true;
                        break;
                    }
                }
                if (!$overlaps) {
                    $kept[] = $slot;
                }
            }
            if ($kept !== []) {
                $filtered[$dateKey] = $kept;
            }
        }

        return $filtered;
    }

    public function rescheduleAppointment(
        string $reference,
        string $newSlotId,
        int $expectedVersion,
        ?string $reason = null
    ): array {
        $uuidPattern = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD';
        $newSlotId = trim($newSlotId);
        if (!preg_match($uuidPattern, $newSlotId) || $expectedVersion <= 0) {
            return ['outcome' => 'invalid_slot', 'version' => null];
        }

        $trimmedReason = null;
        if ($reason !== null) {
            if (str_contains($reason, "\0")) {
                return ['outcome' => 'invalid_reason', 'version' => null];
            }
            $cleaned = preg_replace('/\A[[:space:]]+|[[:space:]]+\z/u', '', $reason);
            if ($cleaned === null) {
                return ['outcome' => 'invalid_reason', 'version' => null];
            }
            if ($cleaned !== '') {
                if (mb_strlen($cleaned, 'UTF-8') > 500) {
                    return ['outcome' => 'invalid_reason', 'version' => null];
                }
                $trimmedReason = $cleaned;
            }
        }

        $details = $this->getAppointmentDetails($reference);
        if ($details === null) {
            return ['outcome' => 'unavailable', 'version' => null];
        }
        if (!empty($details['reschedule'])) {
            return ['outcome' => 'active_reschedule', 'version' => null];
        }
        if (!self::canRescheduleAppointment($details)) {
            return ['outcome' => 'unavailable', 'version' => null];
        }
        if (($details['version'] ?? null) !== $expectedVersion) {
            return ['outcome' => 'changed', 'version' => null];
        }
        if (strcasecmp((string) ($details['slot_id'] ?? ''), $newSlotId) === 0) {
            return ['outcome' => 'invalid_slot', 'version' => null];
        }

        try {
            $response = $this->mutationClient()->request(
                'POST',
                '/rest/v1/rpc/reschedule_patient_appointment',
                [
                    'appointment' => $details['id'],
                    'new_slot' => $newSlotId,
                    'expected_version' => $expectedVersion,
                    'reason' => $trimmedReason,
                ],
                $this->accessToken
            );

            $this->cachedAppointmentLabels = null;
            $this->cachedAppointments = null;

            if (!is_int($response) || $response <= $expectedVersion) {
                return ['outcome' => 'unconfirmed', 'version' => null];
            }

            return ['outcome' => 'rescheduled', 'version' => $response];
        } catch (SupabaseException $error) {
            $this->cachedAppointmentLabels = null;
            $this->cachedAppointments = null;
            $code = (string) ($error->apiCode ?? '');
            if ($code === 'PGRST202' || $code === '42883') {
                return ['outcome' => 'feature_unavailable', 'version' => null];
            }
            if ($code === '23P01') {
                return ['outcome' => 'overlap', 'version' => null];
            }
            if ($code === '40001') {
                if (stripos($error->getMessage(), 'Active reschedule request') !== false) {
                    return ['outcome' => 'active_reschedule', 'version' => null];
                }
                return ['outcome' => 'changed', 'version' => null];
            }
            if ($code === '23505') {
                return ['outcome' => 'changed', 'version' => null];
            }
            if ($code === '42501' || $code === '22023') {
                return ['outcome' => 'unavailable', 'version' => null];
            }
            return ['outcome' => 'unconfirmed', 'version' => null];
        }
    }

    // =========================================================================
    // Support Request Functions
    // =========================================================================


    public const SUPPORT_TYPES = [
        'inquiry' => 'General Inquiry',
        'complaint' => 'Complaint',
        'feedback' => 'Feedback',
        'appointment_related' => 'Appointment-related Request',
    ];
    public const SUPPORT_STATUSES = ['open' => 'Open', 'in_progress' => 'In Progress', 'resolved' => 'Resolved', 'closed' => 'Closed'];
    public const SUPPORT_SUBJECT_MAX = 150;
    public const SUPPORT_DESCRIPTION_MAX = 4000;

    public function submitSupportRequest(
        string $requestType,
        string $subject,
        string $description,
        ?string $clinicId = null,
        ?string $appointmentId = null,
        ?string $submissionId = null
    ): array {
        $subject = trim($subject);
        $description = trim($description);
        if (!isset(self::SUPPORT_TYPES[$requestType]) || $subject === '' || $description === ''
            || mb_strlen($subject, 'UTF-8') > self::SUPPORT_SUBJECT_MAX
            || mb_strlen($description, 'UTF-8') > self::SUPPORT_DESCRIPTION_MAX
            || !self::isValidUuid($submissionId ?? '')) {
            return ['success' => false, 'error' => 'Check the request fields and try again.'];
        }
        if (($clinicId !== null && !self::isValidUuid($clinicId))
            || ($appointmentId !== null && !self::isValidUuid($appointmentId))) {
            return ['success' => false, 'error' => 'Invalid clinic or appointment reference.'];
        }
        $isAppointmentRequest = $requestType === 'appointment_related';
        if ($isAppointmentRequest && ($clinicId === null || $appointmentId === null)) {
            return ['success' => false, 'error' => 'Select the appointment and its clinic.'];
        }
        if (!$isAppointmentRequest && $appointmentId !== null) {
            return ['success' => false, 'error' => 'Select Appointment-related Request to link an appointment.'];
        }

        try {
            if ($isAppointmentRequest) {
                $owned = array_column($this->getAppointmentsForSelection(), null, 'id');
                if (($owned[$appointmentId]['clinic_id'] ?? null) !== $clinicId) {
                    return ['success' => false, 'error' => 'Select an appointment you own and its matching clinic.', 'http_status' => 422];
                }
            }
            $response = $this->mutationClient()->request(
                'POST',
                '/rest/v1/rpc/submit_support_request',
                [
                    'p_type' => $clinicId === null ? 'system' : 'clinic',
                    'p_category' => $isAppointmentRequest ? 'appointment_request' : $requestType,
                    'p_subject' => $subject,
                    'p_message' => $description,
                    'p_clinic' => $clinicId,
                    'p_appointment' => $appointmentId,
                    'p_request_key' => $submissionId,
                ],
                $this->accessToken
            );
            if (!is_array($response) || !is_string($response['id'] ?? null) || !self::isValidUuid($response['id'])
                || !is_string($response['reference'] ?? null) || trim($response['reference']) === '') {
                throw new SupabaseException('Invalid support submission response.');
            }
            return ['success' => true, 'id' => $response['id'], 'reference' => $response['reference'],
                'duplicate' => ($response['duplicate'] ?? false) === true];
        } catch (SupabaseException $error) {
            return match ($error->apiCode) {
                '22023', '23514', '23503' => ['success' => false, 'error' => 'Check the request fields and try again.', 'http_status' => 422],
                '42501' => ['success' => false, 'error' => 'The request or linked appointment is unavailable.', 'http_status' => 403],
                '23505' => ['success' => false, 'error' => 'A matching submission is being processed. Check My Support Requests or retry this form.', 'http_status' => 409],
                default => ['success' => false, 'error' => 'Unable to confirm the submission. Check My Support Requests or retry this form.', 'http_status' => 503],
            };
        }
    }

    public function getSupportRequests(int $page = 1, int $limit = 20, ?string $requestType = null,
        ?string $status = null, ?string $search = null): array
    {
        $limit = min(50, max(1, $limit));
        $query = [
            'select' => 'id,reference,request_type:category,subject,status,created_at,updated_at',
            'order' => 'created_at.desc,id.desc',
            'limit' => $limit,
        ];
        if (isset(self::SUPPORT_TYPES[$requestType ?? ''])) {
            $query['category'] = 'eq.' . ($requestType === 'appointment_related' ? 'appointment_request' : $requestType);
        }
        if (isset(self::SUPPORT_STATUSES[$status ?? ''])) {
            $query['status'] = 'eq.' . $status;
        }
        $search = mb_substr(trim($search ?? ''), 0, 100, 'UTF-8');
        if ($search !== '') {
            $pattern = '"' . addcslashes('%' . addcslashes($search, '\\%_') . '%', '\\"') . '"';
            $query['or'] = '(subject.ilike.' . $pattern . ',message.ilike.' . $pattern . ',reference.ilike.' . $pattern . ')';
        }
        $range = null;
        $requests = $this->requestAppointmentRows('support_submissions', $query, 'count=exact', $range);
        if (!is_string($range) || !preg_match('~/([0-9]+)$~D', $range, $matches)) {
            throw new SupabaseException('Invalid support request count response.');
        }
        $total = (int) $matches[1];
        $totalPages = (int) ceil($total / $limit);
        $page = max(1, min($page, $totalPages));
        if ($page > 1) {
            $requests = $this->requestAppointmentRows('support_submissions', $query + ['offset' => ($page - 1) * $limit]);
        }
        foreach ($requests as &$request) {
            if ($request['request_type'] === 'appointment_request') {
                $request['request_type'] = 'appointment_related';
            }
        }
        unset($request);
        return ['requests' => $requests, 'total' => $total, 'page' => $page, 'limit' => $limit, 'total_pages' => $totalPages];
    }

    public function getSupportRequest(string $requestId): ?array
    {
        if (!self::isValidUuid($requestId)) {
            return null;
        }
        $id = strtolower($requestId);
        $rows = $this->requestAppointmentRows('support_submissions', [
            'select' => 'id,reference,type,request_type:category,subject,description:message,status,clinic_id,appointment_id,created_at,updated_at',
            'id' => 'eq.' . $id,
            'limit' => 1,
        ]);
        $request = $rows[0] ?? null;
        if (($request['id'] ?? null) !== $id) {
            return null;
        }
        if ($request['request_type'] === 'appointment_request') {
            $request['request_type'] = 'appointment_related';
        }
        $request['messages'] = [];
        do {
            $page = $this->requestAppointmentRows('support_messages', [
                'select' => 'body,created_at',
                'submission_id' => 'eq.' . $id,
                'order' => 'created_at.asc,id.asc',
                'limit' => 100,
                'offset' => count($request['messages']),
            ]);
            array_push($request['messages'], ...$page);
        } while (count($page) === 100);

        $request['status_history'] = null;
        try {
            $request['status_history'] = $this->requestAppointmentRows('rpc/list_patient_support_status_history', [
                'p_submission_id' => $id,
            ]);
        } catch (SupabaseException $error) {
            if (!in_array($error->apiCode, ['PGRST202', '42883'], true)) {
                error_log('[patient_support] Status history unavailable.');
            }
        }

        try {
            if (is_string($request['appointment_id'])) {
                $context = array_column($this->getAppointmentsForSelection(), null, 'id')[$request['appointment_id']] ?? null;
                $request['appointment_reference'] = $context['reference'] ?? null;
                $request['clinic_name'] = $context['clinic_name'] ?? null;
            }
            if (is_string($request['clinic_id']) && empty($request['clinic_name'])) {
                $request['clinic_name'] = array_column($this->getClinics(), 'name', 'id')[$request['clinic_id']] ?? null;
            }
        } catch (RuntimeException) {
            error_log('[patient_support] Linked clinic or appointment information unavailable.');
        }
        return $request;
    }

    public function getClinics(): array
    {
        return array_values(array_filter($this->getServicesDirectory()['clinics'],
            static fn(array $clinic): bool => is_string($clinic['id'] ?? null) && self::isValidUuid($clinic['id'])));
    }

    /**
     * Get patient's appointments for dropdown selection in support requests.
     * Returns appointments with reference, doctor name, and date.
     *
     * @return array List of appointments
     */
    public function getAppointmentsForSelection(): array
    {
        $timezone = new DateTimeZone('Asia/Colombo');
        $bundle = $this->loadAppointmentsBundle();
        return array_map(static fn(array $appointment): array => [
            'id' => $appointment['id'],
            'clinic_id' => $appointment['clinic_id'] ?? null,
            'clinic_name' => $appointment['clinic_name'] ?? null,
            'reference' => $appointment['appointment_code'],
            'doctor_name' => $appointment['doctor_name'] ?? 'Doctor unavailable',
            'date' => (new DateTimeImmutable($appointment['appointment_start']))->setTimezone($timezone)->format('d M Y'),
        ], $bundle['profile'] !== null ? $bundle['appointments'] : []);
    }

    /**
     * Validate UUID format.
     */
    private static function isValidUuid(string $uuid): bool
    {
        return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD', $uuid) === 1;
    }
}
