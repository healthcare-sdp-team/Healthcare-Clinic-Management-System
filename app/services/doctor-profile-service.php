<?php

declare(strict_types=1);

require_once __DIR__ . '/supabase-client.php';

final class DoctorProfileService
{
    public function __construct(
        private SupabaseClient $client,
        #[SensitiveParameter] private string $accessToken
    ) {}

    public function profile(string $accountId): ?array
    {
        $rows = $this->read('doctor_profiles', [
            'select' => 'id,full_name,doctor_code,contact_number,registration_number,designation,specialisations,qualifications,languages,biography,is_public,version,profile_picture_path',
            'account_id' => 'eq.' . $accountId,
            'limit' => 1,
        ]);

        return $rows[0] ?? null;
    }

    public function update(int $version, array $changes): void
    {
        $this->client->request(
            'POST',
            '/rest/v1/rpc/update_doctor_profile',
            [
                'expected_version' => $version,
                'changes' => $changes,
            ],
            $this->accessToken
        );
    }

    public function submitCorrection(
        string $field,
        string|array $proposed,
        string $reason,
        int $version
    ): void {
        $this->client->request(
            'POST',
            '/rest/v1/rpc/submit_doctor_profile_correction',
            [
                'field' => $field,
                'proposed' => $proposed,
                'justification' => $reason,
                'expected_version' => $version,
            ],
            $this->accessToken
        );
    }

    public function correctionDetail(
        string $doctorId,
        string $requestId
    ): ?array {
        $rows = $this->read('profile_correction_requests', [
            'select' => 'field_name,current_value,proposed_value,status,created_at,reviewed_at,reason,supporting_documents',
            'doctor_id' => 'eq.' . $doctorId,
            'id' => 'eq.' . $requestId,
            'limit' => 1,
        ]);

        return $rows[0] ?? null;
    }

    public function correctionHistory(
        string $doctorId,
        array $query
    ): array {
        $filters = [
            'select' => 'id,field_name,current_value,proposed_value,status,created_at,reviewed_at',
            'doctor_id' => 'eq.' . $doctorId,
        ];

        if ($query['status'] !== '') {
            $filters['status'] = 'eq.' . $query['status'];
        }

        if ($query['search'] !== '') {
            $fields = array_keys(array_filter(
                DOCTOR_CORRECTION_FIELDS,
                static fn (string $label): bool =>
                    stripos($label, $query['search']) !== false
            ));

            if ($fields === []) {
                return [
                    'rows' => [],
                    'total' => 0,
                    'page' => 1,
                ];
            }

            $filters['field_name'] =
                'in.(' . implode(',', $fields) . ')';
        }

        $size = $query['size'];
        $page = $query['page'];

        $filters += [
            'order' => $query['sort'] . '.' .
                $query['direction'] . '.nullslast,id.desc',
            'limit' => $size,
        ];

        $range = null;

        try {
            $rows = $this->read(
                'profile_correction_requests',
                $filters + [
                    'offset' => ($page - 1) * $size,
                ],
                'count=exact',
                $range
            );
        } catch (SupabaseException $error) {
            if ($error->getCode() !== 416 || $page === 1) {
                throw $error;
            }

            $page = 1;

            $rows = $this->read(
                'profile_correction_requests',
                $filters,
                'count=exact',
                $range
            );
        }

        if (
            !is_string($range) ||
            !preg_match('~/([0-9]+)$~D', $range, $matches)
        ) {
            throw new SupabaseException(
                'Correction history count unavailable.'
            );
        }

        $total = (int) $matches[1];

        if ($rows === [] && $total > 0 && $page > 1) {
            $page = 1;

            $rows = $this->read(
                'profile_correction_requests',
                $filters,
                'count=exact',
                $range
            );

            if (
                preg_match(
                    '~/([0-9]+)$~D',
                    $range ?? '',
                    $matches
                )
            ) {
                $total = (int) $matches[1];
            }
        }

        return [
            'rows' => $rows,
            'total' => $total,
            'page' => $page,
        ];
    }

    /**
     * Assignment RLS scopes this read to the signed-in Doctor.
     * Left embeds preserve inactive rows.
     */
    public function assignments(?string $doctorId = null): array
    {
        $query = [
            'select' => 'status,clinic_service:clinic_services(status,clinic:clinics(id,clinic_code,name,address,contact_number,email,status),service:healthcare_services(service_code,name,status))',
            'order' => 'assigned_at.desc,id.desc',
        ];
        if ($doctorId !== null) {
            $query['doctor_id'] = 'eq.' . $doctorId;
            $query['status'] = 'eq.active';
            $query['select'] = 'doctor_fee,assigned_at,' . $query['select'];
        }
        return $this->read('doctor_clinic_assignments', $query);
    }

    public function correctionNotifications(
        string $accountId,
        int $offset
    ): array {
        return $this->read('notifications', [
            'select' => 'id,title,message,reference_id,is_read,created_at',
            'recipient_id' => 'eq.' . $accountId,
            'type' => 'eq.profile_correction',
            'reference_type' => 'eq.profile_correction',
            'order' => 'created_at.desc,id.desc',
            'offset' => $offset,
            'limit' => 21,
        ]);
    }

    public function markCorrectionNotificationRead(
        string $accountId,
        string $id
    ): void {
        $rows = $this->read('notifications', [
            'select' => 'id',
            'id' => 'eq.' . $id,
            'recipient_id' => 'eq.' . $accountId,
            'type' => 'eq.profile_correction',
            'reference_type' => 'eq.profile_correction',
            'limit' => 1,
        ]);

        if ($rows === []) {
            throw new SupabaseException(
                'Notification unavailable.',
                404
            );
        }

        $this->client->request(
            'POST',
            '/rest/v1/rpc/mark_doctor_module_notification_read',
            [
                'notification' => $id,
            ],
            $this->accessToken
        );
    }

    public function media(
        string $bucket,
        string $key,
        int $limit
    ): string {
        $path = implode(
            '/',
            array_map('rawurlencode', explode('/', $key))
        );

        return $this->client->request(
            'GET',
            '/storage/v1/object/authenticated/' .
                $bucket . '/' . $path,
            null,
            $this->accessToken,
            downloadLimit: $limit
        );
    }

    // ==========================================
    // Profile Picture Management
    // ==========================================

    /**
     * Upload a new profile picture to Supabase Storage.
     */
    public function uploadPicture(
        string $key,
        string $bytes,
        string $mime
    ): void {
        $path = implode(
            '/',
            array_map('rawurlencode', explode('/', $key))
        );

        $this->client->request(
            'POST',
            '/storage/v1/object/doctor-profile-pictures/' . $path,
            $bytes,
            $this->accessToken,
            contentType: $mime
        );
    }

    /**
     * Delete a profile picture from Supabase Storage.
     */
    public function deletePicture(string $key): void
    {
        $this->client->request(
            'DELETE',
            '/storage/v1/object/doctor-profile-pictures',
            [
                'prefixes' => [$key],
            ],
            $this->accessToken
        );
    }

    /**
     * Update or remove the profile picture path
     * using the existing profile update RPC.
     */
    public function updatePicturePath(
        int $version,
        ?string $path
    ): void {
        $this->update($version, [
            'profile_picture_path' => $path,
        ]);
    }

    // ==========================================
    // Private Database Read Helper
    // ==========================================

    private function read(
        string $table,
        array $query,
        ?string $prefer = null,
        ?string &$range = null
    ): array {
        $path = '/rest/v1/' . $table . '?' .
            http_build_query(
                $query,
                '',
                '&',
                PHP_QUERY_RFC3986
            );

        $rows = $this->client->request(
            'GET',
            $path,
            null,
            $this->accessToken,
            $prefer,
            $range
        );

        if (!is_array($rows) || !array_is_list($rows)) {
            throw new SupabaseException(
                'Unexpected Doctor profile response.'
            );
        }

        return $rows;
    }
}
