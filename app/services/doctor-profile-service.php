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
            'select' => 'id,full_name,doctor_code,contact_number,registration_number,designation,specialisations,qualifications,languages,biography,is_public,version',
            'account_id' => 'eq.' . $accountId,
            'limit' => 1,
        ]);

        return $rows[0] ?? null;
    }

    public function update(int $version, array $changes): void
    {
        $this->client->request('POST', '/rest/v1/rpc/update_doctor_profile', [
            'expected_version' => $version,
            'changes' => $changes,
        ], $this->accessToken);
    }

    public function submitCorrection(string $field, string|array $proposed, string $reason, int $version): void
    {
        $this->client->request('POST', '/rest/v1/rpc/submit_doctor_profile_correction', [
            'field' => $field,
            'proposed' => $proposed,
            'justification' => $reason,
            'expected_version' => $version,
        ], $this->accessToken);
    }

    public function correctionDetail(string $doctorId, string $requestId): ?array
    {
        $rows = $this->read('profile_correction_requests', [
            'select' => 'field_name,current_value,proposed_value,status,created_at,reviewed_at,reason',
            'doctor_id' => 'eq.' . $doctorId,
            'id' => 'eq.' . $requestId,
            'limit' => 1,
        ]);
        return $rows[0] ?? null;
    }

    public function correctionHistory(string $doctorId, array $query): array
    {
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
                static fn (string $label): bool => stripos($label, $query['search']) !== false
            ));
            if ($fields === []) {
                return ['rows' => [], 'total' => 0, 'page' => 1];
            }
            $filters['field_name'] = 'in.(' . implode(',', $fields) . ')';
        }

        $size = $query['size'];
        $page = $query['page'];
        $filters += ['order' => $query['sort'] . '.' . $query['direction'] . '.nullslast,id.desc', 'limit' => $size];
        $range = null;
        try {
            $rows = $this->read('profile_correction_requests', $filters + ['offset' => ($page - 1) * $size], 'count=exact', $range);
        } catch (SupabaseException $error) {
            if ($error->getCode() !== 416 || $page === 1) {
                throw $error;
            }
            $page = 1;
            $rows = $this->read('profile_correction_requests', $filters, 'count=exact', $range);
        }
        if (!is_string($range) || !preg_match('~/([0-9]+)$~D', $range, $matches)) {
            throw new SupabaseException('Correction history count unavailable.');
        }
        $total = (int) $matches[1];
        if ($rows === [] && $total > 0 && $page > 1) {
            $page = 1;
            $rows = $this->read('profile_correction_requests', $filters, 'count=exact', $range);
            if (preg_match('~/([0-9]+)$~D', $range ?? '', $matches)) {
                $total = (int) $matches[1];
            }
        }
        return ['rows' => $rows, 'total' => $total, 'page' => $page];
    }

    /** Assignment RLS scopes this read to the signed-in Doctor. Left embeds preserve inactive rows. */
    public function assignments(): array
    {
        return $this->read('doctor_clinic_assignments', [
            'select' => 'status,clinic_service:clinic_services(clinic:clinics(id,name,address),service:healthcare_services(name))',
            'order' => 'assigned_at.desc,id.desc',
        ]);
    }

    private function read(string $table, array $query, ?string $prefer = null, ?string &$range = null): array
    {
        $path = '/rest/v1/' . $table . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        $rows = $this->client->request('GET', $path, null, $this->accessToken, $prefer, $range);
        if (!is_array($rows) || !array_is_list($rows)) {
            throw new SupabaseException('Unexpected Doctor profile response.');
        }
        return $rows;
    }
}
