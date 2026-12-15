-- PF02.3 Regression Test: Patient Booking & Rescheduling Inbox Notifications
-- Runs in a rollback-only transaction against an isolated Supabase database.

BEGIN;

CREATE FUNCTION pg_temp.fid(label text) RETURNS uuid
LANGUAGE sql IMMUTABLE AS $$ SELECT md5('pf02-notif-test:' || label)::uuid $$;

CREATE FUNCTION pg_temp.set_actor(label text) RETURNS void LANGUAGE sql AS $$
    SELECT set_config('request.jwt.claims', jsonb_build_object(
        'sub', pg_temp.fid(label),
        'role', 'authenticated',
        'session_id', pg_temp.fid(label || '-session')
    )::text, true)::text
$$;

-- 1. Seed isolated synthetic users, sessions, clinic, service, consultation type, doctor, patients, receptionist, and slots.
INSERT INTO auth.users (id, instance_id, aud, role, email, raw_app_meta_data, raw_user_meta_data, created_at, updated_at)
VALUES
    (pg_temp.fid('patient'), '00000000-0000-0000-0000-000000000000', 'authenticated', 'authenticated', 'pf02-patient@example.test', '{"provider":"email","providers":["email"]}', '{}', now(), now()),
    (pg_temp.fid('other-patient'), '00000000-0000-0000-0000-000000000000', 'authenticated', 'authenticated', 'pf02-other-patient@example.test', '{"provider":"email","providers":["email"]}', '{}', now(), now()),
    (pg_temp.fid('doctor'), '00000000-0000-0000-0000-000000000000', 'authenticated', 'authenticated', 'pf02-doctor@example.test', '{"provider":"email","providers":["email"]}', '{}', now(), now()),
    (pg_temp.fid('receptionist'), '00000000-0000-0000-0000-000000000000', 'authenticated', 'authenticated', 'pf02-receptionist@example.test', '{"provider":"email","providers":["email"]}', '{}', now(), now()),
    (pg_temp.fid('admin'), '00000000-0000-0000-0000-000000000000', 'authenticated', 'authenticated', 'pf02-admin@example.test', '{"provider":"email","providers":["email"]}', '{}', now(), now())
ON CONFLICT (id) DO NOTHING;

INSERT INTO auth.sessions (id, user_id, created_at, updated_at, not_after)
VALUES
    (pg_temp.fid('patient-session'), pg_temp.fid('patient'), now(), now(), now() + interval '1 hour'),
    (pg_temp.fid('other-patient-session'), pg_temp.fid('other-patient'), now(), now(), now() + interval '1 hour'),
    (pg_temp.fid('doctor-session'), pg_temp.fid('doctor'), now(), now(), now() + interval '1 hour'),
    (pg_temp.fid('receptionist-session'), pg_temp.fid('receptionist'), now(), now(), now() + interval '1 hour'),
    (pg_temp.fid('admin-session'), pg_temp.fid('admin'), now(), now(), now() + interval '1 hour')
ON CONFLICT (id) DO UPDATE SET not_after = now() + interval '1 hour';

INSERT INTO public.user_accounts (id, role, status, must_change_password)
VALUES
    (pg_temp.fid('patient'), 'patient', 'active', false),
    (pg_temp.fid('other-patient'), 'patient', 'active', false),
    (pg_temp.fid('doctor'), 'doctor', 'active', false),
    (pg_temp.fid('receptionist'), 'receptionist', 'active', false),
    (pg_temp.fid('admin'), 'admin', 'active', false)
ON CONFLICT (id) DO NOTHING;

INSERT INTO public.clinics (id, name, address, contact_number, operating_hours, timezone, status)
VALUES (
    pg_temp.fid('clinic'),
    'PF02 Test Clinic',
    '100 Test Road',
    '+94110000000',
    '{"1":[{"start":"08:00","end":"18:00"}],"2":[{"start":"08:00","end":"18:00"}],"3":[{"start":"08:00","end":"18:00"}],"4":[{"start":"08:00","end":"18:00"}],"5":[{"start":"08:00","end":"18:00"}],"6":[{"start":"08:00","end":"18:00"}],"7":[{"start":"08:00","end":"18:00"}]}'::jsonb,
    'Asia/Colombo',
    'active'
)
ON CONFLICT (id) DO NOTHING;

INSERT INTO public.healthcare_services (id, name, status)
VALUES (pg_temp.fid('hc-service'), 'General Medicine', 'active')
ON CONFLICT (id) DO NOTHING;

INSERT INTO public.clinic_services (id, clinic_id, service_id, status)
VALUES (pg_temp.fid('service'), pg_temp.fid('clinic'), pg_temp.fid('hc-service'), 'active')
ON CONFLICT (id) DO NOTHING;

INSERT INTO public.doctor_profiles (id, account_id, doctor_code, full_name, registration_number, specialisations, is_public)
VALUES (pg_temp.fid('doctor-profile'), pg_temp.fid('doctor'), 'DOC991', 'Dr. PF02 Tester', 'SLMC-991', ARRAY['General Medicine'], true)
ON CONFLICT (id) DO NOTHING;

INSERT INTO public.doctor_clinic_assignments (doctor_id, clinic_service_id, assigned_by, status)
VALUES (pg_temp.fid('doctor-profile'), pg_temp.fid('service'), pg_temp.fid('admin'), 'active')
ON CONFLICT DO NOTHING;

INSERT INTO public.consultation_types (id, code, name, active)
VALUES (pg_temp.fid('ctype'), 'pf02_initial', 'Initial consultation', true)
ON CONFLICT (id) DO NOTHING;

INSERT INTO public.doctor_consultation_type_eligibility (doctor_id, clinic_service_id, consultation_type_id)
VALUES (pg_temp.fid('doctor-profile'), pg_temp.fid('service'), pg_temp.fid('ctype'))
ON CONFLICT DO NOTHING;

INSERT INTO public.patient_profiles (id, account_id, full_name, contact_number, date_of_birth, gender)
VALUES
    (pg_temp.fid('patient-profile'), pg_temp.fid('patient'), 'PF02 Patient', '+94770000001', '1995-01-01', 'male'),
    (pg_temp.fid('other-patient-profile'), pg_temp.fid('other-patient'), 'PF02 Other Patient', '+94770000002', '1994-01-01', 'female')
ON CONFLICT (id) DO NOTHING;

INSERT INTO public.clinic_receptionists (account_id, clinic_id, assigned_by)
VALUES (pg_temp.fid('receptionist'), pg_temp.fid('clinic'), pg_temp.fid('admin'))
ON CONFLICT DO NOTHING;

INSERT INTO public.doctor_schedules (id, doctor_id, clinic_id, schedule_type, day_of_week, start_time, end_time, slot_duration, clinic_service_ids)
VALUES (pg_temp.fid('schedule'), pg_temp.fid('doctor-profile'), pg_temp.fid('clinic'), 'weekly', EXTRACT(ISODOW FROM (now() AT TIME ZONE 'Asia/Colombo' + interval '2 days'))::smallint, '09:00', '12:00', 15, ARRAY[pg_temp.fid('service')])
ON CONFLICT (id) DO NOTHING;

INSERT INTO public.appointment_slots (id, doctor_id, clinic_id, schedule_id, start_at, end_at, status)
VALUES
    (pg_temp.fid('slot-1'), pg_temp.fid('doctor-profile'), pg_temp.fid('clinic'), pg_temp.fid('schedule'), (date_trunc('day', now() AT TIME ZONE 'Asia/Colombo') + interval '2 days 09:00') AT TIME ZONE 'Asia/Colombo', (date_trunc('day', now() AT TIME ZONE 'Asia/Colombo') + interval '2 days 09:15') AT TIME ZONE 'Asia/Colombo', 'available'),
    (pg_temp.fid('slot-2'), pg_temp.fid('doctor-profile'), pg_temp.fid('clinic'), pg_temp.fid('schedule'), (date_trunc('day', now() AT TIME ZONE 'Asia/Colombo') + interval '2 days 09:30') AT TIME ZONE 'Asia/Colombo', (date_trunc('day', now() AT TIME ZONE 'Asia/Colombo') + interval '2 days 09:45') AT TIME ZONE 'Asia/Colombo', 'available'),
    (pg_temp.fid('slot-3'), pg_temp.fid('doctor-profile'), pg_temp.fid('clinic'), pg_temp.fid('schedule'), (date_trunc('day', now() AT TIME ZONE 'Asia/Colombo') + interval '2 days 10:00') AT TIME ZONE 'Asia/Colombo', (date_trunc('day', now() AT TIME ZONE 'Asia/Colombo') + interval '2 days 10:15') AT TIME ZONE 'Asia/Colombo', 'available'),
    (pg_temp.fid('slot-4'), pg_temp.fid('doctor-profile'), pg_temp.fid('clinic'), pg_temp.fid('schedule'), (date_trunc('day', now() AT TIME ZONE 'Asia/Colombo') + interval '2 days 10:30') AT TIME ZONE 'Asia/Colombo', (date_trunc('day', now() AT TIME ZONE 'Asia/Colombo') + interval '2 days 10:45') AT TIME ZONE 'Asia/Colombo', 'available'),
    (pg_temp.fid('slot-5'), pg_temp.fid('doctor-profile'), pg_temp.fid('clinic'), pg_temp.fid('schedule'), (date_trunc('day', now() AT TIME ZONE 'Asia/Colombo') + interval '2 days 11:00') AT TIME ZONE 'Asia/Colombo', (date_trunc('day', now() AT TIME ZONE 'Asia/Colombo') + interval '2 days 11:15') AT TIME ZONE 'Asia/Colombo', 'available')
ON CONFLICT (id) DO NOTHING;

-- 2. TEST 1: Typed Booking + Retry Idempotency + Competing Slot Failure
SELECT pg_temp.set_actor('patient');
SET LOCAL ROLE authenticated;

DO $$
DECLARE
    v_appt uuid;
    v_appt_retry uuid;
    v_code text;
    v_cnt integer;
BEGIN
    v_appt := public.book_doctor_appointment_with_type(
        pg_temp.fid('req-typed-1'),
        pg_temp.fid('slot-1'),
        pg_temp.fid('service'),
        'PF02 typed booking test',
        pg_temp.fid('ctype')
    );

    -- Idempotent retry with same request_id
    v_appt_retry := public.book_doctor_appointment_with_type(
        pg_temp.fid('req-typed-1'),
        pg_temp.fid('slot-1'),
        pg_temp.fid('service'),
        'PF02 typed booking test',
        pg_temp.fid('ctype')
    );
    IF v_appt_retry IS DISTINCT FROM v_appt THEN
        RAISE EXCEPTION 'TEST 1 FAILED: Retry returned different appointment ID';
    END IF;

    -- Failed booking on already-booked slot with new request_id
    BEGIN
        PERFORM public.book_doctor_appointment_with_type(
            pg_temp.fid('req-typed-fail'),
            pg_temp.fid('slot-1'),
            pg_temp.fid('service'),
            'Competing booking',
            pg_temp.fid('ctype')
        );
        RAISE EXCEPTION 'TEST 1 FAILED: Competing booking on booked slot succeeded';
    EXCEPTION WHEN serialization_failure THEN
        NULL;
    END;

    SELECT appointment_code INTO v_code FROM public.appointments WHERE id = v_appt;

    -- Verify exactly 1 Patient booking notification (unread, canonical reference, pending wording)
    SELECT count(*) INTO v_cnt
    FROM public.notifications
    WHERE recipient_id = pg_temp.fid('patient')
      AND reference_id = v_appt
      AND reference_type = 'appointment'
      AND type = 'appointment_created'
      AND title = 'Appointment booked'
      AND message = ('Your appointment ' || v_code || ' request has been successfully submitted and is pending confirmation.')
      AND is_read = false;

    IF v_cnt <> 1 THEN
        RAISE EXCEPTION 'TEST 1 FAILED: Expected 1 Patient booking notification, got %', v_cnt;
    END IF;
    RAISE NOTICE 'PASS: Typed booking created 1 unread Patient notification with code % and retry deduplicated', v_code;
END
$$;

RESET ROLE;

-- Verify Doctor also received 1 booking notification
DO $$
DECLARE v_cnt integer;
BEGIN
    SELECT count(*) INTO v_cnt
    FROM public.notifications
    WHERE recipient_id = pg_temp.fid('doctor')
      AND reference_id = pg_temp.fid('req-typed-1')
      AND type = 'appointment_created'
      AND is_read = false;
    IF v_cnt <> 1 THEN
        RAISE EXCEPTION 'TEST 2 FAILED: Expected 1 Doctor booking notification, got %', v_cnt;
    END IF;
    RAISE NOTICE 'PASS: Doctor received 1 booking notification (regression intact)';
END
$$;

-- 3. TEST 3: Legacy Booking (non-typed offering)
DELETE FROM public.doctor_consultation_type_eligibility
WHERE doctor_id = pg_temp.fid('doctor-profile') AND clinic_service_id = pg_temp.fid('service');

SELECT pg_temp.set_actor('patient');
SET LOCAL ROLE authenticated;

DO $$
DECLARE
    v_appt uuid;
    v_cnt integer;
BEGIN
    v_appt := public.book_doctor_appointment(
        pg_temp.fid('req-legacy-1'),
        pg_temp.fid('slot-2'),
        pg_temp.fid('service'),
        'PF02 legacy booking test'
    );
    SELECT count(*) INTO v_cnt
    FROM public.notifications
    WHERE recipient_id = pg_temp.fid('patient')
      AND reference_id = v_appt
      AND type = 'appointment_created'
      AND is_read = false;
    IF v_cnt <> 1 THEN
        RAISE EXCEPTION 'TEST 3 FAILED: Expected 1 Patient notification on legacy booking, got %', v_cnt;
    END IF;
    RAISE NOTICE 'PASS: Legacy booking created 1 unread Patient notification';
END
$$;

RESET ROLE;

-- FIX01: Verify Doctor reads using the bookings above, then restore the fixture.
SAVEPOINT fix01;

UPDATE public.consultation_types SET name = 'Renamed initial consultation'
WHERE id = pg_temp.fid('ctype');

INSERT INTO auth.users (id, instance_id, aud, role, email, raw_app_meta_data, raw_user_meta_data, created_at, updated_at)
VALUES (pg_temp.fid('other-doctor'), '00000000-0000-0000-0000-000000000000', 'authenticated', 'authenticated',
    'pf02-other-doctor@example.test', '{"provider":"email","providers":["email"]}', '{}', now(), now());
INSERT INTO auth.sessions (id, user_id, created_at, updated_at, not_after)
VALUES (pg_temp.fid('other-doctor-session'), pg_temp.fid('other-doctor'), now(), now(), now() + interval '1 hour');
INSERT INTO public.user_accounts (id, role, status, must_change_password)
VALUES (pg_temp.fid('other-doctor'), 'doctor', 'active', false);
INSERT INTO public.doctor_profiles (id, account_id, doctor_code, full_name, registration_number, specialisations, is_public)
VALUES (pg_temp.fid('other-doctor-profile'), pg_temp.fid('other-doctor'), 'DOC992', 'Dr. FIX01 Tester',
    'SLMC-992', ARRAY['General Medicine'], false);

SELECT pg_temp.set_actor('doctor');
SET LOCAL ROLE authenticated;
DO $fix01$
DECLARE
    typed_id uuid := pg_temp.fid('req-typed-1');
    legacy_id uuid := pg_temp.fid('req-legacy-1');
    type_id uuid := pg_temp.fid('ctype');
    appointments jsonb := public.list_doctor_appointments(page_size => 50);
    filtered jsonb := public.list_doctor_appointments(type_filter => type_id);
BEGIN
    IF public.get_doctor_appointment_details(typed_id)->>'consultation_type' IS DISTINCT FROM 'Initial consultation'
        OR NOT (appointments->'rows' @> jsonb_build_array(jsonb_build_object(
            'id', typed_id, 'type_id', type_id, 'consultation_type', 'Initial consultation')))
    THEN RAISE EXCEPTION 'FIX01: Doctor RPCs did not return the saved consultation type'; END IF;

    IF public.get_doctor_appointment_details(legacy_id)->>'consultation_type' IS DISTINCT FROM 'Not recorded'
        OR NOT (appointments->'rows' @> jsonb_build_array(jsonb_build_object(
            'id', legacy_id, 'type_id', NULL::uuid, 'consultation_type', 'Not recorded')))
    THEN RAISE EXCEPTION 'FIX01: Legacy appointment is missing or mislabeled'; END IF;

    IF appointments->'types' IS DISTINCT FROM jsonb_build_object(type_id::text, 'Renamed initial consultation')
    THEN RAISE EXCEPTION 'FIX01: Dropdown must use the consultation type UUID and catalog label'; END IF;

    IF filtered->>'total' IS DISTINCT FROM '1'
        OR NOT (filtered->'rows' @> jsonb_build_array(jsonb_build_object('id', typed_id)))
        OR public.list_doctor_appointments(type_filter => pg_temp.fid('hc-service'))->>'total' IS DISTINCT FROM '0'
    THEN RAISE EXCEPTION 'FIX01: Filter must match the saved type UUID'; END IF;
END;
$fix01$;
RESET ROLE;

SELECT pg_temp.set_actor('other-doctor');
SET LOCAL ROLE authenticated;
DO $fix01_access$
BEGIN
    IF public.get_doctor_appointment_details(pg_temp.fid('req-typed-1')) IS NOT NULL
        OR public.list_doctor_appointments(type_filter => pg_temp.fid('ctype'))->>'total' IS DISTINCT FROM '0'
        OR public.list_doctor_appointments()->'types' IS DISTINCT FROM '{}'::jsonb
    THEN RAISE EXCEPTION 'FIX01: Another doctor can access appointment data or filter options'; END IF;
END;
$fix01_access$;
RESET ROLE;
ROLLBACK TO SAVEPOINT fix01;

-- 4. TEST 4: Patient Rescheduling (1st reschedule, stale retry, 2nd reschedule, unauthorized reschedule)
SELECT pg_temp.set_actor('patient');
SET LOCAL ROLE authenticated;

DO $$
DECLARE
    v_ver integer;
    v_code text;
    v_cnt integer;
BEGIN
    -- 1st reschedule: slot-1 -> slot-3
    v_ver := public.reschedule_patient_appointment(pg_temp.fid('req-typed-1'), pg_temp.fid('slot-3'), 1, 'First reschedule');
    IF v_ver <> 2 THEN
        RAISE EXCEPTION 'TEST 4 FAILED: Expected version 2 after first reschedule, got %', v_ver;
    END IF;

    -- Stale/repeated reschedule with old version 1 must fail and not duplicate
    BEGIN
        PERFORM public.reschedule_patient_appointment(pg_temp.fid('req-typed-1'), pg_temp.fid('slot-4'), 1, 'Stale retry');
        RAISE EXCEPTION 'TEST 4 FAILED: Stale reschedule succeeded';
    EXCEPTION WHEN serialization_failure THEN
        NULL;
    END;

    -- 2nd reschedule: slot-3 -> slot-4
    v_ver := public.reschedule_patient_appointment(pg_temp.fid('req-typed-1'), pg_temp.fid('slot-4'), 2, 'Second reschedule');
    IF v_ver <> 3 THEN
        RAISE EXCEPTION 'TEST 4 FAILED: Expected version 3 after second reschedule, got %', v_ver;
    END IF;

    SELECT appointment_code INTO v_code FROM public.appointments WHERE id = pg_temp.fid('req-typed-1');

    SELECT count(*) INTO v_cnt
    FROM public.notifications
    WHERE recipient_id = pg_temp.fid('patient')
      AND reference_id = pg_temp.fid('req-typed-1')
      AND reference_type = 'appointment'
      AND type = 'appointment_rescheduled'
      AND title = 'Appointment rescheduled'
      AND message = ('Your appointment ' || v_code || ' has been successfully rescheduled.')
      AND is_read = false;

    IF v_cnt <> 2 THEN
        RAISE EXCEPTION 'TEST 4 FAILED: Expected 2 Patient reschedule notifications (for 2 reschedules), got %', v_cnt;
    END IF;

    RAISE NOTICE 'PASS: 2 Patient reschedules created 2 distinct Patient notifications, stale retry blocked';
END
$$;

RESET ROLE;

DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM public.appointment_slots WHERE id = pg_temp.fid('slot-1') AND status = 'available')
       OR NOT EXISTS (SELECT 1 FROM public.appointment_slots WHERE id = pg_temp.fid('slot-3') AND status = 'available') THEN
        RAISE EXCEPTION 'TEST 4 FAILED: Released slots not available';
    END IF;
    IF (SELECT count(*) FROM public.audit_logs WHERE entity_id = pg_temp.fid('req-typed-1') AND action = 'appointment_rescheduled') <> 2 THEN
        RAISE EXCEPTION 'TEST 4 FAILED: Expected exactly 2 appointment_rescheduled audit rows (1 per reschedule)';
    END IF;
    RAISE NOTICE 'PASS: Both previous slots released and exactly 1 audit_logs row per reschedule verified';
END
$$;

-- Verify Doctor also received 2 reschedule notifications
DO $$
DECLARE v_cnt integer;
BEGIN
    SELECT count(*) INTO v_cnt
    FROM public.notifications
    WHERE recipient_id = pg_temp.fid('doctor')
      AND reference_id = pg_temp.fid('req-typed-1')
      AND type = 'appointment_rescheduled';
    IF v_cnt <> 2 THEN
        RAISE EXCEPTION 'TEST 5 FAILED: Expected 2 Doctor reschedule notifications, got %', v_cnt;
    END IF;
    RAISE NOTICE 'PASS: Doctor received 2 reschedule notifications (regression intact)';
END
$$;

-- 5. TEST 6: Foreign Patient Ownership Isolation & Unauthorized Reschedule Rejection
SELECT pg_temp.set_actor('other-patient');
SET LOCAL ROLE authenticated;

DO $$
DECLARE v_cnt integer;
BEGIN
    SELECT count(*) INTO v_cnt FROM public.notifications WHERE reference_id = pg_temp.fid('req-typed-1');
    IF v_cnt <> 0 THEN
        RAISE EXCEPTION 'TEST 6 FAILED: Foreign patient can read target patient notifications (%)', v_cnt;
    END IF;
    BEGIN
        PERFORM public.reschedule_patient_appointment(pg_temp.fid('req-typed-1'), pg_temp.fid('slot-5'), 3, 'Unauthorized');
        RAISE EXCEPTION 'TEST 6 FAILED: Foreign patient rescheduled appointment';
    EXCEPTION WHEN insufficient_privilege THEN
        NULL;
    END;
    RAISE NOTICE 'PASS: Foreign patient RLS isolation and unauthorized reschedule rejection verified';
END
$$;

RESET ROLE;

-- 6. TEST 7: Doctor Confirmation, Patient Cancellation, Staff Reschedule & Mark-As-Read Regressions
SELECT pg_temp.set_actor('doctor');
SET LOCAL ROLE authenticated;
SELECT public.change_doctor_appointment_status(pg_temp.fid('req-typed-1'), 3, 'confirmed', NULL);
RESET ROLE;

SELECT pg_temp.set_actor('receptionist');
SET LOCAL ROLE authenticated;
SELECT public.reception_reschedule_appointment(pg_temp.fid('req-typed-1'), 4, pg_temp.fid('slot-5'), 'Clinic room change');
RESET ROLE;

SELECT pg_temp.set_actor('patient');
SET LOCAL ROLE authenticated;
SELECT public.cancel_patient_appointment(pg_temp.fid('req-typed-1'), 5, 'Patient cancelled');
RESET ROLE;

DO $$
DECLARE
    v_confirmed integer;
    v_staff_resched integer;
    v_cancelled integer;
BEGIN
    SELECT count(*) INTO v_confirmed FROM public.notifications
    WHERE recipient_id = pg_temp.fid('patient') AND reference_id = pg_temp.fid('req-typed-1') AND type = 'appointment_confirmed';
    SELECT count(*) INTO v_staff_resched FROM public.notifications
    WHERE recipient_id = pg_temp.fid('patient') AND reference_id = pg_temp.fid('req-typed-1') AND type = 'appointment_rescheduled'
      AND message LIKE '%has been moved to%';
    SELECT count(*) INTO v_cancelled FROM public.notifications
    WHERE recipient_id IN (pg_temp.fid('patient'), pg_temp.fid('doctor')) AND reference_id = pg_temp.fid('req-typed-1') AND type = 'appointment_cancelled';

    IF v_confirmed <> 1 OR v_staff_resched <> 1 OR v_cancelled <> 2 THEN
        RAISE EXCEPTION 'TEST 7 FAILED: Regression counts wrong (confirmed=%, staff_resched=%, cancelled=%)',
            v_confirmed, v_staff_resched, v_cancelled;
    END IF;
    RAISE NOTICE 'PASS: Confirmation (%), staff reschedule (%), and cancellation (%) regressions intact',
        v_confirmed, v_staff_resched, v_cancelled;
END
$$;

-- Individual & bulk mark-as-read on Patient notifications
SELECT pg_temp.set_actor('patient');
SET LOCAL ROLE authenticated;
DO $$
DECLARE
    v_first_id uuid;
    v_read_res text;
    v_bulk_cnt integer;
BEGIN
    SELECT id INTO v_first_id FROM public.notifications
    WHERE recipient_id = pg_temp.fid('patient') AND reference_id = pg_temp.fid('req-typed-1') AND type = 'appointment_created'
    LIMIT 1;
    PERFORM public.mark_doctor_module_notification_read(v_first_id);
    IF NOT EXISTS (SELECT 1 FROM public.notifications WHERE id = v_first_id AND is_read = true) THEN
        RAISE EXCEPTION 'TEST 8 FAILED: Individual mark_read did not mark notification as read';
    END IF;
    v_bulk_cnt := public.mark_patient_notifications_read();
    IF v_bulk_cnt < 4 THEN
        RAISE EXCEPTION 'TEST 8 FAILED: Expected >= 4 remaining unread notifications marked by bulk read, got %', v_bulk_cnt;
    END IF;
    RAISE NOTICE 'PASS: Individual mark-as-read and bulk mark-as-read (%) succeeded', v_bulk_cnt;
END
$$;
RESET ROLE;

ROLLBACK;
