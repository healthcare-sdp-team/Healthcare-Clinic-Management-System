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
        array $query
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
            $this->accessToken
        );

        if (!is_array($rows) || !array_is_list($rows)) {
            throw new SupabaseException(
                'Unexpected Doctor profile response.'
            );
        }

        return $rows;
    }
}
