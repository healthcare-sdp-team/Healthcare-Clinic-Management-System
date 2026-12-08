<?php
declare(strict_types=1);

function b64u(string $data): string
{
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function signJwt(array $payload, string $secret): string
{
    $h = b64u(json_encode(['alg' => 'HS256', 'typ' => 'JWT'], JSON_THROW_ON_ERROR));
    $b = b64u(json_encode($payload, JSON_THROW_ON_ERROR));
    $s = b64u(hash_hmac('sha256', "$h.$b", $secret, true));
    return "$h.$b.$s";
}

function gw(string $method, string $path, string $apiKey, string $bearer, mixed $body = null): array
{
    $port = getenv('ISO_API_PORT') ?: '56321';
    $ch = curl_init("http://127.0.0.1:$port" . $path);
    $headers = [
        'apikey: ' . $apiKey,
        'Authorization: Bearer ' . $bearer,
        'Accept: application/json',
    ];
    if ($body !== null) {
        $headers[] = 'Content-Type: application/json';
        curl_setopt($ch, CURLOPT_POSTFIELDS, is_string($body) ? $body : json_encode($body, JSON_THROW_ON_ERROR));
    } elseif ($method === 'POST') {
        $headers[] = 'Content-Type: application/json';
        curl_setopt($ch, CURLOPT_POSTFIELDS, '{}');
    }
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_PROXY => '',
    ]);
    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $decoded = json_decode((string) $raw, true);
    return ['status' => $status, 'raw' => (string) $raw, 'json' => $decoded];
}

function psql(string $sql): string
{
    $dbContainer = getenv('ISO_DB_CONTAINER') ?: 'supabase_db_i02-2-db-iso';
    $cmd = "docker exec -i $dbContainer psql -U postgres -d postgres -v ON_ERROR_STOP=1 -t -A";
    $proc = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    fwrite($pipes[0], $sql);
    fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $rc = proc_close($proc);
    if ($rc !== 0) {
        fwrite(STDERR, "PSQL ERROR: $err\n");
        exit(1);
    }
    return trim((string) $out);
}

$authContainer = getenv('ISO_AUTH_CONTAINER') ?: 'supabase_auth_i02-2-db-iso';
$secret = trim((string) shell_exec("docker exec $authContainer printenv GOTRUE_JWT_SECRET"));
if ($secret === '') {
    fwrite(STDERR, "Missing disposable GOTRUE_JWT_SECRET\n");
    exit(1);
}

$now = time();
$anonKey = signJwt(['iss' => 'supabase', 'role' => 'anon', 'iat' => $now - 60, 'exp' => $now + 3600], $secret);

// Seed deterministic synthetic identities & fixtures in disposable DB
$seedSql = <<<'SQL'
BEGIN;
-- Auth users
INSERT INTO auth.users (id, instance_id, aud, role, email, encrypted_password, email_confirmed_at, raw_app_meta_data, raw_user_meta_data, created_at, updated_at)
VALUES
  ('11111111-1111-4111-8111-111111111101', '00000000-0000-0000-0000-000000000000', 'authenticated', 'authenticated', 'pat1@iso.test', '', now(), '{"role":"patient"}', '{}', now(), now()),
  ('11111111-1111-4111-8111-111111111102', '00000000-0000-0000-0000-000000000000', 'authenticated', 'authenticated', 'pat2@iso.test', '', now(), '{"role":"patient"}', '{}', now(), now()),
  ('22222222-2222-4222-8222-222222222201', '00000000-0000-0000-0000-000000000000', 'authenticated', 'authenticated', 'doc1@iso.test', '', now(), '{"role":"doctor"}', '{}', now(), now()),
  ('33333333-3333-4333-8333-333333333301', '00000000-0000-0000-0000-000000000000', 'authenticated', 'authenticated', 'adm1@iso.test', '', now(), '{"role":"admin"}', '{}', now(), now()),
  ('44444444-4444-4444-8444-444444444401', '00000000-0000-0000-0000-000000000000', 'authenticated', 'authenticated', 'rec1@iso.test', '', now(), '{"role":"receptionist"}', '{}', now(), now()),
  ('44444444-4444-4444-8444-444444444402', '00000000-0000-0000-0000-000000000000', 'authenticated', 'authenticated', 'rec2@iso.test', '', now(), '{"role":"receptionist"}', '{}', now(), now())
ON CONFLICT (id) DO NOTHING;

-- Live Auth sessions
INSERT INTO auth.sessions (id, user_id, created_at, updated_at, not_after)
VALUES
  ('aaaa1111-1111-4111-8111-111111111101', '11111111-1111-4111-8111-111111111101', now(), now(), now() + interval '1 hour'),
  ('aaaa1111-1111-4111-8111-111111111102', '11111111-1111-4111-8111-111111111102', now(), now(), now() + interval '1 hour'),
  ('aaaa2222-2222-4222-8222-222222222201', '22222222-2222-4222-8222-222222222201', now(), now(), now() + interval '1 hour'),
  ('aaaa3333-3333-4333-8333-333333333301', '33333333-3333-4333-8333-333333333301', now(), now(), now() + interval '1 hour'),
  ('aaaa4444-4444-4444-8444-444444444401', '44444444-4444-4444-8444-444444444401', now(), now(), now() + interval '1 hour'),
  ('aaaa4444-4444-4444-8444-444444444402', '44444444-4444-4444-8444-444444444402', now(), now(), now() + interval '1 hour')
ON CONFLICT (id) DO NOTHING;

-- User accounts
INSERT INTO public.user_accounts (id, role, status, must_change_password)
VALUES
  ('11111111-1111-4111-8111-111111111101', 'patient', 'active', false),
  ('11111111-1111-4111-8111-111111111102', 'patient', 'active', false),
  ('22222222-2222-4222-8222-222222222201', 'doctor', 'active', false),
  ('33333333-3333-4333-8333-333333333301', 'admin', 'active', false),
  ('44444444-4444-4444-8444-444444444401', 'receptionist', 'active', false),
  ('44444444-4444-4444-8444-444444444402', 'receptionist', 'active', false)
ON CONFLICT (id) DO NOTHING;

-- Profiles
INSERT INTO public.patient_profiles (id, account_id, full_name, date_of_birth, gender, contact_number, address)
VALUES
  ('bbbb1111-1111-4111-8111-111111111101', '11111111-1111-4111-8111-111111111101', 'Patient One', '1995-01-01', 'male', '+94770000001', 'Colombo 1'),
  ('bbbb1111-1111-4111-8111-111111111102', '11111111-1111-4111-8111-111111111102', 'Patient Two', '1996-02-02', 'female', '+94770000002', 'Colombo 2')
ON CONFLICT (id) DO NOTHING;

INSERT INTO public.admin_profiles (account_id, full_name, admin_level)
VALUES ('33333333-3333-4333-8333-333333333301', 'System Admin', 'system')
ON CONFLICT (account_id) DO NOTHING;

INSERT INTO public.clinics (id, name, address, operating_hours, status, timezone)
VALUES
  ('cccc1111-1111-4111-8111-111111111101', 'Central Clinic', '100 Main St', '{"1":[{"start":"08:00","end":"18:00"}],"2":[{"start":"08:00","end":"18:00"}],"3":[{"start":"08:00","end":"18:00"}],"4":[{"start":"08:00","end":"18:00"}],"5":[{"start":"08:00","end":"18:00"}],"6":[{"start":"08:00","end":"18:00"}],"7":[{"start":"08:00","end":"18:00"}]}'::jsonb, 'active', 'Asia/Colombo'),
  ('cccc1111-1111-4111-8111-111111111102', 'North Clinic', '200 North Rd', '{"1":[{"start":"08:00","end":"18:00"}],"2":[{"start":"08:00","end":"18:00"}],"3":[{"start":"08:00","end":"18:00"}],"4":[{"start":"08:00","end":"18:00"}],"5":[{"start":"08:00","end":"18:00"}],"6":[{"start":"08:00","end":"18:00"}],"7":[{"start":"08:00","end":"18:00"}]}'::jsonb, 'active', 'Asia/Colombo')
ON CONFLICT (id) DO NOTHING;

INSERT INTO public.clinic_receptionists (account_id, clinic_id, assigned_by)
VALUES
  ('44444444-4444-4444-8444-444444444401', 'cccc1111-1111-4111-8111-111111111101', '33333333-3333-4333-8333-333333333301'),
  ('44444444-4444-4444-8444-444444444402', 'cccc1111-1111-4111-8111-111111111102', '33333333-3333-4333-8333-333333333301')
ON CONFLICT (account_id) DO NOTHING;

INSERT INTO public.healthcare_services (id, name, description, status)
VALUES ('dddd1111-1111-4111-8111-111111111101', 'General Consultation', 'Primary care', 'active')
ON CONFLICT (id) DO NOTHING;

INSERT INTO public.clinic_services (id, clinic_id, service_id, status)
VALUES ('eeee1111-1111-4111-8111-111111111101', 'cccc1111-1111-4111-8111-111111111101', 'dddd1111-1111-4111-8111-111111111101', 'active')
ON CONFLICT (id) DO NOTHING;

INSERT INTO public.doctor_profiles (id, account_id, doctor_code, full_name, registration_number, specialisations, qualifications, biography, is_public)
VALUES ('dddd2222-2222-4222-8222-222222222201', '22222222-2222-4222-8222-222222222201', 'DOC001', 'Dr. One', 'SLMC-001', ARRAY['General Medicine'], '[]'::jsonb, 'Bio', true)
ON CONFLICT (id) DO NOTHING;
ALTER TABLE public.doctor_profiles DISABLE TRIGGER immutable_code;
UPDATE public.doctor_profiles SET doctor_code = 'DOC001' WHERE id = 'dddd2222-2222-4222-8222-222222222201' AND doctor_code <> 'DOC001';
ALTER TABLE public.doctor_profiles ENABLE TRIGGER immutable_code;

INSERT INTO public.doctor_clinic_assignments (id, doctor_id, clinic_service_id, assigned_by, status)
VALUES ('ffff1111-1111-4111-8111-111111111101', 'dddd2222-2222-4222-8222-222222222201', 'eeee1111-1111-4111-8111-111111111101', '33333333-3333-4333-8333-333333333301', 'active')
ON CONFLICT (id) DO NOTHING;

INSERT INTO public.doctor_schedules (id, doctor_id, clinic_id, schedule_type, day_of_week, start_time, end_time, slot_duration, clinic_service_ids)
VALUES ('55551111-1111-4111-8111-111111111101', 'dddd2222-2222-4222-8222-222222222201', 'cccc1111-1111-4111-8111-111111111101', 'weekly', EXTRACT(ISODOW FROM ((now() + interval '2 days') AT TIME ZONE 'Asia/Colombo'))::smallint, '09:00:00', '17:00:00', 30, ARRAY['eeee1111-1111-4111-8111-111111111101']::uuid[])
ON CONFLICT (id) DO NOTHING;

COMMIT;
SQL;
psql($seedSql);

$port = getenv('ISO_API_PORT') ?: '56321';
$mkJwt = static fn(string $sub, ?string $sid, int $exp = 3600): string => signJwt(array_filter([
    'iss' => "http://127.0.0.1:$port/auth/v1",
    'sub' => $sub,
    'aud' => 'authenticated',
    'role' => 'authenticated',
    'iat' => $now - 60,
    'exp' => $now + $exp,
    'session_id' => $sid,
], static fn($v) => $v !== null), $secret);

$pat1Jwt = $mkJwt('11111111-1111-4111-8111-111111111101', 'aaaa1111-1111-4111-8111-111111111101');
$pat2Jwt = $mkJwt('11111111-1111-4111-8111-111111111102', 'aaaa1111-1111-4111-8111-111111111102');
$docJwt  = $mkJwt('22222222-2222-4222-8222-222222222201', 'aaaa2222-2222-4222-8222-222222222201');
$admJwt  = $mkJwt('33333333-3333-4333-8333-333333333301', 'aaaa3333-3333-4333-8333-333333333301');
$rec1Jwt = $mkJwt('44444444-4444-4444-8444-444444444401', 'aaaa4444-4444-4444-8444-444444444401');
$rec2Jwt = $mkJwt('44444444-4444-4444-8444-444444444402', 'aaaa4444-4444-4444-8444-444444444402');

$passed = 0; $failed = 0;
$chk = static function (string $name, bool $ok, string $detail = '') use (&$passed, &$failed): void {
    if ($ok) {
        $passed++;
        echo "PASS: $name" . ($detail !== '' ? " ($detail)" : '') . "\n";
    } else {
        $failed++;
        echo "FAIL: $name" . ($detail !== '' ? " ($detail)" : '') . "\n";
    }
};

// 1. Security JWT tests
$r = gw('POST', '/rest/v1/rpc/has_application_access', $anonKey, $pat1Jwt);
$chk('SEC-VALID: Patient valid session', $r['status'] === 200 && $r['json'] === true, "HTTP {$r['status']}");

$r = gw('POST', '/rest/v1/rpc/has_application_access', $anonKey, $mkJwt('11111111-1111-4111-8111-111111111101', 'aaaa1111-1111-4111-8111-111111111101', -3600));
$chk('SEC-EXPIRED: Expired JWT rejected at gateway', $r['status'] === 401, "HTTP {$r['status']}");

$r = gw('POST', '/rest/v1/rpc/has_application_access', $anonKey, $mkJwt('11111111-1111-4111-8111-111111111101', null));
$chk('SEC-MISSING-SID: Missing session_id denied', $r['status'] === 200 && $r['json'] === false);

$r = gw('POST', '/rest/v1/rpc/has_application_access', $anonKey, $mkJwt('11111111-1111-4111-8111-111111111101', 'not-a-uuid'));
$chk('SEC-MALFORMED-SID: Malformed session_id denied without SQL error', $r['status'] === 200 && $r['json'] === false);

$r = gw('POST', '/rest/v1/rpc/has_application_access', $anonKey, $mkJwt('11111111-1111-4111-8111-111111111101', 'aaaa3333-3333-4333-8333-333333333301'));
$chk('SEC-FOREIGN-SID: Foreign session_id denied', $r['status'] === 200 && $r['json'] === false);

// 2. DB06 Consultation Types (Admin manages, Doctor eligible, Patient sees & books)
$r = gw('POST', '/rest/v1/rpc/set_consultation_type', $anonKey, $admJwt, ['p_code' => 'in_person', 'p_name' => 'In-Person Visit', 'p_active' => true]);
$ctId = is_string($r['json']) ? $r['json'] : '';
$chk('DB06-ADMIN: Admin creates consultation type', $r['status'] === 200 && $ctId !== '');

$r = gw('POST', '/rest/v1/rpc/set_consultation_type', $anonKey, $pat1Jwt, ['p_code' => 'hack', 'p_name' => 'Hack', 'p_active' => true]);
$chk('DB06-AUTHZ: Patient denied set_consultation_type', $r['status'] === 403 || $r['status'] === 401 || $r['status'] === 400);

$r = gw('POST', '/rest/v1/rpc/set_doctor_consultation_type_eligibility', $anonKey, $admJwt, [
    'p_doctor' => 'dddd2222-2222-4222-8222-222222222201',
    'p_clinic_service' => 'eeee1111-1111-4111-8111-111111111101',
    'p_type' => $ctId,
    'p_eligible' => true,
]);
$chk('DB06-ELIG: Admin sets doctor consultation type eligibility', $r['status'] === 200 || $r['status'] === 204);

$r = gw('POST', '/rest/v1/rpc/list_patient_consultation_types', $anonKey, $pat1Jwt);
$chk('DB06-PAT: Patient lists eligible consultation types', $r['status'] === 200 && is_array($r['json']) && count($r['json']) === 1);

// 3. Patient directory, clinic locations, typed booking
$r = gw('POST', '/rest/v1/rpc/list_patient_clinic_locations', $anonKey, $pat1Jwt);
$chk('PAT-LOC: Patient clinic locations returns Central Clinic', $r['status'] === 200 && is_array($r['json']) && count($r['json']) >= 1);

gw('POST', '/rest/v1/rpc/refresh_doctor_slots', $anonKey, $docJwt);
$slotId = psql("SELECT id FROM public.appointment_slots WHERE doctor_id = 'dddd2222-2222-4222-8222-222222222201' AND status = 'available' AND start_at > now() + interval '2 hours' ORDER BY start_at LIMIT 1;");
$b = random_bytes(16); $b[6] = chr((ord($b[6]) & 0x0f) | 0x40); $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
$reqId = vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
$r = gw('POST', '/rest/v1/rpc/book_doctor_appointment_with_type', $anonKey, $pat1Jwt, [
    'request_id' => $reqId,
    'slot' => $slotId,
    'clinic_service' => 'eeee1111-1111-4111-8111-111111111101',
    'reason' => 'Checkup',
    'consultation_type' => $ctId,
]);
$apptId = is_array($r['json']) ? ($r['json']['appointment_id'] ?? $r['json']['id'] ?? '') : '';
if ($apptId === '' && is_string($r['json'])) { $apptId = $r['json']; }
$chk('PAT-BOOK-TYPED: Patient books typed appointment', $r['status'] === 200 && $apptId !== '', "HTTP {$r['status']} " . substr($r['raw'], 0, 80));

// Doctor confirms the pending appointment (version 1 -> 2)
$conf = gw('POST', '/rest/v1/rpc/change_doctor_appointment_status', $anonKey, $docJwt, [
    'appointment' => $apptId,
    'expected_version' => 1,
    'next_status' => 'confirmed',
    'reason' => null,
]);
$chk('DOC-CONFIRM: Doctor confirms booked appointment', $conf['status'] === 200 || $conf['status'] === 204, "HTTP {$conf['status']} " . substr($conf['raw'], 0, 80));

// Create a confirmed appointment inside the 30-minute check-in window (now - 5m..+25m) for DB07 check-in & DB05 consultation tests
psql("ALTER TABLE public.appointments DISABLE TRIGGER USER; UPDATE public.appointments SET status = 'cancelled', cancelled_at = now(), cancellation_reason = 'test' WHERE doctor_id = 'dddd2222-2222-4222-8222-222222222201' AND status IN ('pending','confirmed','in_progress') AND tstzrange(appointment_start, appointment_end, '[)') && tstzrange(now() - interval '5 minutes', now() + interval '15 minutes', '[)'); ALTER TABLE public.appointments ENABLE TRIGGER USER; UPDATE public.appointment_slots SET status = 'expired' WHERE doctor_id = 'dddd2222-2222-4222-8222-222222222201' AND tstzrange(start_at, end_at, '[)') && tstzrange(now() - interval '5 minutes', now() + interval '15 minutes', '[)');");
$checkinApptId = psql("WITH s AS (INSERT INTO public.appointment_slots (doctor_id, clinic_id, schedule_id, start_at, end_at, status) VALUES ('dddd2222-2222-4222-8222-222222222201', 'cccc1111-1111-4111-8111-111111111101', '55551111-1111-4111-8111-111111111101', now() - interval '5 minutes', now() + interval '15 minutes', 'booked') RETURNING id, start_at, end_at) INSERT INTO public.appointments (patient_id, doctor_id, clinic_id, clinic_service_id, slot_id, appointment_start, appointment_end, status, version, created_by) SELECT 'bbbb1111-1111-4111-8111-111111111101', 'dddd2222-2222-4222-8222-222222222201', 'cccc1111-1111-4111-8111-111111111101', 'eeee1111-1111-4111-8111-111111111101', s.id, s.start_at, s.end_at, 'pending', 1, '11111111-1111-4111-8111-111111111101' FROM s RETURNING id;");
$checkinApptId = trim(preg_replace('/\s+/', '', explode("\n", $checkinApptId)[0]));
gw('POST', '/rest/v1/rpc/change_doctor_appointment_status', $anonKey, $docJwt, ['appointment' => $checkinApptId, 'expected_version' => 1, 'next_status' => 'confirmed', 'reason' => null]);

// 4. DB07 Receptionist check-in & isolation
$r = gw('POST', '/rest/v1/rpc/reception_check_in_appointment', $anonKey, $rec2Jwt, ['p_appointment' => $checkinApptId, 'p_expected_version' => 2]);
$chk('DB07-WRONG-CLINIC: Other clinic receptionist denied check-in', $r['status'] >= 400, "HTTP {$r['status']}");

$r = gw('POST', '/rest/v1/rpc/reception_check_in_appointment', $anonKey, $pat1Jwt, ['p_appointment' => $checkinApptId, 'p_expected_version' => 2]);
$chk('DB07-WRONG-ROLE: Patient denied reception_check_in_appointment', $r['status'] >= 400);

$r = gw('POST', '/rest/v1/rpc/reception_check_in_appointment', $anonKey, $rec1Jwt, ['p_appointment' => $checkinApptId, 'p_expected_version' => 2]);
$chk('DB07-CHECKIN: Assigned clinic receptionist checks in appointment', $r['status'] === 200, "HTTP {$r['status']} " . substr($r['raw'], 0, 80));

$r = gw('POST', '/rest/v1/rpc/reception_check_in_appointment', $anonKey, $rec1Jwt, ['p_appointment' => $checkinApptId, 'p_expected_version' => 2]);
$chk('DB07-STALE: Stale occurrence/version rejected on repeat check-in', $r['status'] >= 400, "HTTP {$r['status']}");

// 5. DB05 Doctor consultation & initial notification + amendment
$r = gw('POST', '/rest/v1/rpc/start_doctor_consultation', $anonKey, $docJwt, ['appointment' => $checkinApptId, 'expected_version' => 3]);
$verId = is_string($r['json']) ? $r['json'] : '';
$chk('DOC-START-CONS: Doctor starts consultation on checked-in/in-progress appt', $r['status'] === 200 && $verId !== '', "HTTP {$r['status']} " . $r['raw']);

if ($verId !== '') {
    $consId = psql("SELECT consultation_id FROM public.consultation_versions WHERE id = '$verId';");
    $updAt = psql("SELECT updated_at FROM public.consultation_versions WHERE id = '$verId';");
    $save = gw('POST', '/rest/v1/rpc/save_doctor_consultation_draft', $anonKey, $docJwt, [
        'version_id' => $verId,
        'expected_updated_at' => $updAt,
        'symptoms' => 'Fever',
        'diagnosis' => 'Viral',
        'clinical_notes' => 'CONFIDENTIAL_DOCTOR_NOTE',
        'patient_summary' => 'Rest and fluids',
        'medical_advice' => 'Drink water',
        'follow_up_date' => date('Y-m-d', strtotime('+3 days')),
        'prescriptions' => [],
    ]);
    $chk('DOC-SAVE-DRAFT: Doctor saves draft', $save['status'] === 200 || $save['status'] === 204, "HTTP {$save['status']} " . $save['raw']);
    $updAt2 = psql("SELECT updated_at FROM public.consultation_versions WHERE id = '$verId';");
    $pub = gw('POST', '/rest/v1/rpc/publish_doctor_consultation_version', $anonKey, $docJwt, [
        'version_id' => $verId,
        'expected_updated_at' => $updAt2,
    ]);
    $chk('DB05-PUBLISH: Doctor publishes initial consultation', $pub['status'] === 200 || $pub['status'] === 204, "HTTP {$pub['status']} " . $pub['raw']);
    $notifCount = psql("SELECT count(*) FROM public.notifications WHERE recipient_id = '11111111-1111-4111-8111-111111111101' AND type = 'consultation_published' AND reference_id = '$consId';");
    $chk('DB05-NOTIF: Exactly 1 consultation_published notification created for Patient 1', $notifCount === '1', "count=$notifCount");

    $patSummary = gw('POST', '/rest/v1/rpc/get_patient_consultation_summary', $anonKey, $pat1Jwt, ['consultation' => $consId]);
    $chk('DB05-PRIVACY: Patient summary excludes private_notes', $patSummary['status'] === 200 && !str_contains($patSummary['raw'], 'CONFIDENTIAL_DOCTOR_NOTE'), "HTTP {$patSummary['status']}");

    $pat2Summary = gw('POST', '/rest/v1/rpc/get_patient_consultation_summary', $anonKey, $pat2Jwt, ['consultation' => $consId]);
    $chk('PAT-ISOLATION: Patient 2 denied Patient 1 consultation summary', $pat2Summary['status'] >= 400 || $pat2Summary['json'] === null || $pat2Summary['json'] === []);
}

// 6. DB02 Canonical Support (Patient submit, Admin reply, Status history, Receptionist clinic inquiry, Isolation, Append-only)
$supKey = '88881111-1111-4111-8111-111111111101';
$r = gw('POST', '/rest/v1/rpc/submit_support_request', $anonKey, $pat1Jwt, [
    'p_type' => 'system', 'p_category' => 'inquiry', 'p_subject' => 'System Help', 'p_message' => 'Need help', 'p_request_key' => $supKey
]);
$supId = $r['json']['id'] ?? '';
$chk('DB02-SUBMIT-SYS: Patient submits system support request', $r['status'] === 200 && $supId !== '', "HTTP {$r['status']} " . substr($r['raw'], 0, 80));

$rDup = gw('POST', '/rest/v1/rpc/submit_support_request', $anonKey, $pat1Jwt, [
    'p_type' => 'system', 'p_category' => 'inquiry', 'p_subject' => 'System Help', 'p_message' => 'Need help', 'p_request_key' => $supKey
]);
$chk('DB02-IDEMPOTENT: Duplicate request_key returns duplicate=true', $rDup['status'] === 200 && ($rDup['json']['duplicate'] ?? false) === true);

$r = gw('POST', '/rest/v1/rpc/admin_support_reply', $anonKey, $admJwt, [
    'p_id' => $supId, 'p_body' => 'Admin reply text', 'p_resolve' => false, 'p_request_key' => '88881111-1111-4111-8111-111111111102'
]);
$chk('DB02-ADMIN-REPLY: System Admin replies to system submission', $r['status'] === 200 && ($r['json']['status'] ?? '') === 'in_progress');

$r = gw('POST', '/rest/v1/rpc/list_patient_support_status_history', $anonKey, $pat1Jwt, ['p_submission_id' => $supId]);
$chk('DB02-STATUS-HIST: Patient reads status history (open -> in_progress)', $r['status'] === 200 && is_array($r['json']) && count($r['json']) === 1);

$r = gw('POST', '/rest/v1/rpc/list_patient_support_status_history', $anonKey, $pat2Jwt, ['p_submission_id' => $supId]);
$chk('DB02-PAT-ISOLATION: Patient 2 cannot read Patient 1 support history', $r['status'] >= 400 || $r['json'] === []);

// Clinic inquiry for Receptionist
$r = gw('POST', '/rest/v1/rpc/submit_support_request', $anonKey, $pat1Jwt, [
    'p_type' => 'clinic', 'p_category' => 'inquiry', 'p_subject' => 'Clinic Question', 'p_message' => 'Parking?',
    'p_clinic' => 'cccc1111-1111-4111-8111-111111111101', 'p_request_key' => '88881111-1111-4111-8111-111111111103'
]);
$clinicSupId = $r['json']['id'] ?? '';
$chk('DB02-CLINIC-SUB: Patient submits clinic inquiry', $r['status'] === 200 && $clinicSupId !== '');

$r = gw('POST', '/rest/v1/rpc/reception_reply_inquiry', $anonKey, $rec2Jwt, ['p_request' => $clinicSupId, 'p_body' => 'Wrong clinic', 'p_request_key' => '88881111-1111-4111-8111-111111111104']);
$chk('DB07-CLINIC-ISOLATION: Other clinic receptionist denied clinic inquiry reply', $r['status'] >= 400);

$r = gw('POST', '/rest/v1/rpc/reception_reply_inquiry', $anonKey, $rec1Jwt, ['p_request' => $clinicSupId, 'p_body' => 'Yes, free parking', 'p_request_key' => '88881111-1111-4111-8111-111111111105']);
$chk('DB07-RECEP-REPLY: Assigned clinic receptionist replies to clinic inquiry', $r['status'] === 200 || $r['status'] === 204, "HTTP {$r['status']} " . substr($r['raw'], 0, 80));

// 7. DB04 Cron & DB01 Media Worker Isolation
$cronCount = psql("SELECT count(*) FROM cron.job WHERE jobname = 'patient-appointment-reminders' AND schedule = '*/5 * * * *';");
$chk('DB04-CRON: Exactly 1 Patient reminder cron job on */5 * * * *', $cronCount === '1', "count=$cronCount");

$r = gw('POST', '/rest/v1/rpc/admin_monitor_appointments', $anonKey, $admJwt, [
    'p_from' => null, 'p_to' => null, 'p_clinic' => null, 'p_doctor' => null, 'p_service' => null, 'p_status' => null, 'p_group' => null, 'p_limit' => 5, 'p_offset' => 0
]);
$chk('ADMIN-MONITOR: Admin monitoring RPC returns HTTP 200', $r['status'] === 200);

$r = gw('POST', '/rest/v1/rpc/reception_report', $anonKey, $rec1Jwt, ['p_from' => date('Y-m-d'), 'p_to' => date('Y-m-d')]);
$chk('RECEP-REPORT: Receptionist report RPC returns HTTP 200', $r['status'] === 200);

echo "\n=== I02.2 DISPOSABLE VERIFICATION SUMMARY: {$passed} passed, {$failed} failed ===\n";
exit($failed === 0 ? 0 : 1);
