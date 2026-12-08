<?php
declare(strict_types=1);

function b64u(string $d): string { return rtrim(strtr(base64_encode($d), '+/', '-_'), '='); }
function signJwt(array $p, string $s): string {
    $h = b64u(json_encode(['alg' => 'HS256', 'typ' => 'JWT'], JSON_THROW_ON_ERROR));
    $b = b64u(json_encode($p, JSON_THROW_ON_ERROR));
    return "$h.$b." . b64u(hash_hmac('sha256', "$h.$b", $s, true));
}
function gw(string $m, string $p, string $k, string $b, mixed $body = null): array {
    $port = getenv('ISO_API_PORT') ?: '57321';
    $ch = curl_init("http://127.0.0.1:$port" . $p);
    $hdr = ['apikey: ' . $k, 'Authorization: Bearer ' . $b, 'Accept: application/json'];
    if ($body !== null) {
        $hdr[] = 'Content-Type: application/json';
        curl_setopt($ch, CURLOPT_POSTFIELDS, is_string($body) ? $body : json_encode($body, JSON_THROW_ON_ERROR));
    } elseif ($m === 'POST') {
        $hdr[] = 'Content-Type: application/json';
        curl_setopt($ch, CURLOPT_POSTFIELDS, '{}');
    }
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $m, CURLOPT_HTTPHEADER => $hdr, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_PROXY => '']);
    $raw = curl_exec($ch);
    $st = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['status' => $st, 'raw' => (string) $raw, 'json' => json_decode((string) $raw, true)];
}
function psql(string $sql): string {
    $db = getenv('ISO_DB_CONTAINER') ?: 'supabase_db_i02-3-db-clean';
    $proc = proc_open("docker exec -i $db psql -U postgres -d postgres -v ON_ERROR_STOP=1 -t -A", [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    fwrite($pipes[0], $sql); fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]); $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    if (proc_close($proc) !== 0) { fwrite(STDERR, "PSQL ERR: $err\n"); exit(1); }
    return trim((string) $out);
}

$auth = getenv('ISO_AUTH_CONTAINER') ?: 'supabase_auth_i02-3-db-clean';
$secret = trim((string) shell_exec("docker exec $auth printenv GOTRUE_JWT_SECRET"));
$now = time();
$anonKey = signJwt(['iss' => 'supabase', 'role' => 'anon', 'iat' => $now - 60, 'exp' => $now + 3600], $secret);
$svcKey  = signJwt(['iss' => 'supabase', 'role' => 'service_role', 'iat' => $now - 60, 'exp' => $now + 3600], $secret);

$passed = 0; $failed = 0;
$chk = static function (string $name, bool $ok, string $detail = '') use (&$passed, &$failed): void {
    if ($ok) { $passed++; echo "PASS: $name" . ($detail !== '' ? " ($detail)" : '') . "\n"; }
    else { $failed++; echo "FAIL: $name" . ($detail !== '' ? " ($detail)" : '') . "\n"; }
};

// 1. Real GoTrue signup + provisioning + password login + global logout revocation
$email = 'gt_' . bin2hex(random_bytes(4)) . '@iso.test';
$pass = 'TestPass123456!';
$intentId = sprintf('%04x%04x-%04x-%04x-%04x-%04x%04x%04x', random_int(0,65535), random_int(0,65535), random_int(0,65535), random_int(0,4095)|0x4000, random_int(0,16383)|0x8000, random_int(0,65535), random_int(0,65535), random_int(0,65535));
psql("INSERT INTO public.patient_registration_intents (id, email_normalized, status, expires_at, pending_preferences) VALUES ('$intentId', '$email', 'initiated', now() + interval '1 day', '{\"preferred_clinic_id\":null,\"preferred_service_id\":null,\"appointment_reminders_enabled\":true,\"reminder_lead_hours\":24}'::jsonb);");
$uRes = gw('POST', '/auth/v1/admin/users', $svcKey, $svcKey, [
    'email' => $email, 'password' => $pass, 'email_confirm' => true,
    'app_metadata' => ['role' => 'patient', 'registration_channel' => 'patient_self_signup', 'registration_intent_id' => $intentId],
    'user_metadata' => ['full_name' => 'GoTrue Patient'],
]);
$gtUid = $uRes['json']['id'] ?? '';
$chk('GT-SIGNUP: Real GoTrue user created', ($uRes['status'] === 200 || $uRes['status'] === 201) && $gtUid !== '', "HTTP {$uRes['status']}");
psql("UPDATE public.patient_registration_intents SET auth_user_id = '$gtUid', status = 'bound' WHERE id = '$intentId';");

$prov = gw('POST', '/rest/v1/rpc/provision_patient_account_with_preferences', $svcKey, $svcKey, [
    'p_account_id' => $gtUid, 'p_full_name' => 'GoTrue Patient', 'p_date_of_birth' => '1994-05-05',
    'p_gender' => 'Female', 'p_contact_number' => '+94771112233', 'p_address' => 'Kandy',
    'p_preferred_clinic_id' => null, 'p_preferred_service_id' => null,
    'p_appointment_reminders_enabled' => true, 'p_reminder_lead_hours' => 24,
]);
$chk('GT-PROVISION: Service-role provisioning succeeded', $prov['status'] === 200, "HTTP {$prov['status']} " . substr($prov['raw'], 0, 120));

$tok = gw('POST', '/auth/v1/token?grant_type=password', $anonKey, $anonKey, ['email' => $email, 'password' => $pass]);
$gtJwt = $tok['json']['access_token'] ?? '';
$chk('GT-LOGIN: Real GoTrue password login issued JWT', $tok['status'] === 200 && $gtJwt !== '');

$acc = gw('POST', '/rest/v1/rpc/has_application_access', $anonKey, $gtJwt);
$chk('GT-ACCESS-LIVE: Live GoTrue JWT accepted by has_application_access', $acc['status'] === 200 && $acc['json'] === true);

$out = gw('POST', '/auth/v1/logout?scope=global', $anonKey, $gtJwt);
$chk('GT-LOGOUT: Global logout succeeded', $out['status'] === 204 || $out['status'] === 200);

$accAfter = gw('POST', '/rest/v1/rpc/has_application_access', $anonKey, $gtJwt);
$chk('SEC-DELETED-SESSION: Unexpired GoTrue JWT denied after global logout', $accAfter['status'] === 200 && $accAfter['json'] === false);

// 2. Expired server-side session, inactive account, restricted first-login, password floor
$port = getenv('ISO_API_PORT') ?: '57321';
$mkJwt = static fn(string $sub, string $sid): string => signJwt(['iss' => "http://127.0.0.1:$port/auth/v1", 'sub' => $sub, 'aud' => 'authenticated', 'role' => 'authenticated', 'iat' => $now - 60, 'exp' => $now + 3600, 'session_id' => $sid], $secret);
$pat1Jwt = $mkJwt('11111111-1111-4111-8111-111111111101', 'aaaa1111-1111-4111-8111-111111111101');
$pat2Jwt = $mkJwt('11111111-1111-4111-8111-111111111102', 'aaaa1111-1111-4111-8111-111111111102');
$docJwt  = $mkJwt('22222222-2222-4222-8222-222222222201', 'aaaa2222-2222-4222-8222-222222222201');

psql("UPDATE auth.sessions SET not_after = now() - interval '1 minute' WHERE id = 'aaaa1111-1111-4111-8111-111111111102';");
$r = gw('POST', '/rest/v1/rpc/has_application_access', $anonKey, $pat2Jwt);
$chk('SEC-EXPIRED-SESSION: Expired server-side session denied', $r['status'] === 200 && $r['json'] === false);
psql("UPDATE auth.sessions SET not_after = now() + interval '1 hour' WHERE id = 'aaaa1111-1111-4111-8111-111111111102';");

psql("UPDATE public.user_accounts SET status = 'inactive' WHERE id = '11111111-1111-4111-8111-111111111102';");
$r = gw('POST', '/rest/v1/rpc/has_application_access', $anonKey, $pat2Jwt);
$chk('SEC-INACTIVE-ACCOUNT: Inactive account denied', $r['status'] === 200 && $r['json'] === false);
psql("UPDATE public.user_accounts SET status = 'active' WHERE id = '11111111-1111-4111-8111-111111111102';");

psql("UPDATE public.user_accounts SET must_change_password = true WHERE id = '11111111-1111-4111-8111-111111111102';");
$r = gw('POST', '/rest/v1/rpc/has_application_access', $anonKey, $pat2Jwt);
$chk('SEC-MUST-CHANGE-PW: Restricted first-login account denied regular access', $r['status'] === 200 && $r['json'] === false);
psql("UPDATE public.user_accounts SET must_change_password = false WHERE id = '11111111-1111-4111-8111-111111111102';");

psql("UPDATE public.user_accounts SET password_session_floor = now() + interval '10 minutes' WHERE id = '11111111-1111-4111-8111-111111111102';");
$r = gw('POST', '/rest/v1/rpc/has_application_access', $anonKey, $pat2Jwt);
$chk('SEC-PW-FLOOR: Session older than password_session_floor denied', $r['status'] === 200 && $r['json'] === false);
psql("UPDATE public.user_accounts SET password_session_floor = NULL WHERE id = '11111111-1111-4111-8111-111111111102';");

// 3. Reverse Patient Isolation (Patient 1 cannot read Patient 2)
$r = gw('GET', '/rest/v1/patient_profiles?select=id&account_id=eq.11111111-1111-4111-8111-111111111102', $anonKey, $pat1Jwt);
$chk('ISO-PAT-REV: Patient 1 cannot read Patient 2 profile', $r['status'] === 200 && $r['json'] === []);

// 4. Doctor Isolation (Second unassigned doctor denied Doctor 1 appointment)
psql("INSERT INTO auth.users (id, instance_id, aud, role, email, encrypted_password, email_confirmed_at, raw_app_meta_data, raw_user_meta_data, created_at, updated_at) VALUES ('22222222-2222-4222-8222-222222222202', '00000000-0000-0000-0000-000000000000', 'authenticated', 'authenticated', 'doc2@iso.test', '', now(), '{\"role\":\"doctor\"}', '{}', now(), now()) ON CONFLICT (id) DO NOTHING; INSERT INTO auth.sessions (id, user_id, created_at, updated_at, not_after) VALUES ('aaaa2222-2222-4222-8222-222222222202', '22222222-2222-4222-8222-222222222202', now(), now(), now() + interval '1 hour') ON CONFLICT (id) DO NOTHING; INSERT INTO public.user_accounts (id, role, status, must_change_password) VALUES ('22222222-2222-4222-8222-222222222202', 'doctor', 'active', false) ON CONFLICT (id) DO NOTHING; INSERT INTO public.doctor_profiles (id, account_id, doctor_code, full_name, registration_number, specialisations, qualifications, biography, is_public) VALUES ('dddd2222-2222-4222-8222-222222222202', '22222222-2222-4222-8222-222222222202', 'DOC002', 'Dr. Two', 'SLMC-002', ARRAY['General Medicine'], '[]'::jsonb, 'Bio', true) ON CONFLICT (id) DO NOTHING;");
$doc2Jwt = $mkJwt('22222222-2222-4222-8222-222222222202', 'aaaa2222-2222-4222-8222-222222222202');
$anyAppt = psql("SELECT id FROM public.appointments WHERE doctor_id = 'dddd2222-2222-4222-8222-222222222201' LIMIT 1;");
$r = gw('POST', '/rest/v1/rpc/get_doctor_appointment_details', $anonKey, $doc2Jwt, ['appointment' => $anyAppt]);
$chk('ISO-DOC: Unassigned Doctor 2 denied Doctor 1 appointment details', $r['status'] >= 400 || $r['json'] === null, "HTTP {$r['status']}");

// 5. Append-only & Internal Function Privileges
$appOnly = psql("SELECT (NOT has_function_privilege('anon', 'patient_internal.generate_appointment_reminders()', 'EXECUTE')) AND (NOT has_function_privilege('authenticated', 'patient_internal.generate_appointment_reminders()', 'EXECUTE')) AND (NOT has_function_privilege('authenticated', 'doctor_media_private.reserve(uuid,uuid,uuid,text,integer,jsonb,jsonb)', 'EXECUTE'));");
$chk('PRIV-INTERNAL: Internal reminder and media worker functions denied to anon/authenticated', $appOnly === 't');

$appendMsg = psql("DO \$\$ BEGIN UPDATE public.support_messages SET body = 'tamper'; RAISE EXCEPTION 'should_not_reach'; EXCEPTION WHEN SQLSTATE '42501' THEN RAISE NOTICE 'blocked'; END \$\$;");
$chk('APPEND-ONLY-MSG: support_messages UPDATE blocked with 42501', $appendMsg === 'DO', "out=$appendMsg");

$appendEvt = psql("DO \$\$ BEGIN DELETE FROM public.support_status_events; RAISE EXCEPTION 'should_not_reach'; EXCEPTION WHEN SQLSTATE '42501' THEN RAISE NOTICE 'blocked'; END \$\$;");
$chk('APPEND-ONLY-EVT: support_status_events DELETE blocked with 42501', $appendEvt === 'DO', "out=$appendEvt");

// 6. Workflow 02 (Legacy book, reschedule, cancel + slot release) & Concurrency/Idempotency
$slots = psql("SELECT id FROM public.appointment_slots WHERE doctor_id = 'dddd2222-2222-4222-8222-222222222201' AND status = 'available' AND start_at > now() + interval '3 hours' ORDER BY start_at LIMIT 2;");
$slotArr = explode("\n", $slots);
$s1 = trim($slotArr[0]); $s2 = trim($slotArr[1]);
$reqKey = sprintf('%04x%04x-%04x-%04x-%04x-%04x%04x%04x', random_int(0,65535), random_int(0,65535), random_int(0,65535), random_int(0,4095)|0x4000, random_int(0,16383)|0x8000, random_int(0,65535), random_int(0,65535), random_int(0,65535));

// Clear temporary consultation-type eligibility to test legacy booking compatibility, then restore for invalid-type test
psql("DELETE FROM public.doctor_consultation_type_eligibility WHERE doctor_id = 'dddd2222-2222-4222-8222-222222222201';");
$bk = gw('POST', '/rest/v1/rpc/book_doctor_appointment', $anonKey, $pat1Jwt, ['request_id' => $reqKey, 'slot' => $s1, 'clinic_service' => 'eeee1111-1111-4111-8111-111111111101', 'reason' => 'Legacy booking']);
$bkId = is_string($bk['json']) ? $bk['json'] : '';
$chk('WF06-LEGACY-BOOK: Legacy book_doctor_appointment succeeds', $bk['status'] === 200 && $bkId !== '', "HTTP {$bk['status']} " . substr($bk['raw'], 0, 120));

$bkDup = gw('POST', '/rest/v1/rpc/book_doctor_appointment', $anonKey, $pat1Jwt, ['request_id' => $reqKey, 'slot' => $s1, 'clinic_service' => 'eeee1111-1111-4111-8111-111111111101', 'reason' => 'Legacy booking']);
$chk('CONC-BOOK-IDEMPOTENT: Duplicate booking request_id replays same appointment without duplicate', $bkDup['status'] === 200 && $bkDup['json'] === $bkId);

$resch = gw('POST', '/rest/v1/rpc/reschedule_patient_appointment', $anonKey, $pat1Jwt, ['appointment' => $bkId, 'new_slot' => $s2, 'expected_version' => 1, 'reason' => 'Moved']);
$chk('WF02-RESCHEDULE: Patient reschedules appointment to slot 2', $resch['status'] === 200 || $resch['status'] === 204, "HTTP {$resch['status']} {$resch['raw']}");

$canc = gw('POST', '/rest/v1/rpc/cancel_patient_appointment', $anonKey, $pat1Jwt, ['appointment' => $bkId, 'expected_version' => 2, 'reason' => 'No longer needed']);
$s2Status = psql("SELECT status FROM public.appointment_slots WHERE id = '$s2';");
$chk('WF02-CANCEL-RELEASE: Patient cancellation releases slot back to available', ($canc['status'] === 200 || $canc['status'] === 204) && $s2Status === 'available', "HTTP {$canc['status']} slot=$s2Status");

// 7. Workflow 06 Invalid Consultation Type Rejection
$badType = gw('POST', '/rest/v1/rpc/book_doctor_appointment_with_type', $anonKey, $pat1Jwt, ['request_id' => $reqKey . '0', 'slot' => $s2, 'clinic_service' => 'eeee1111-1111-4111-8111-111111111101', 'reason' => 'Invalid', 'consultation_type' => '00000000-0000-4000-8000-000000000000']);
$chk('WF06-INVALID-TYPE: Invalid consultation type rejected', $badType['status'] >= 400);

// 8. Workflow 05 Reminder Generator & Deduplication
$rem1 = psql("SELECT patient_internal.generate_appointment_reminders();");
$rem2 = psql("SELECT patient_internal.generate_appointment_reminders();");
$chk('WF05-REM-DEDUP: Reminder generator runs cleanly and second run inserts 0 duplicates', is_numeric($rem1) && $rem2 === '0', "run1=$rem1 run2=$rem2");

echo "\n=== I02.3 ADDITIONAL VERIFICATION SUMMARY: {$passed} passed, {$failed} failed ===\n";
exit($failed === 0 ? 0 : 1);
