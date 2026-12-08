-- Run in a rollback-only transaction after booking the synthetic typed appointment in the disposable browser.
CREATE FUNCTION pg_temp.fixture_id(label text) RETURNS uuid
LANGUAGE sql IMMUTABLE AS $$ SELECT md5('m11-package-e:' || label)::uuid $$;
CREATE FUNCTION pg_temp.as_actor(label text) RETURNS void LANGUAGE sql AS $$
    SELECT set_config('request.jwt.claims', jsonb_build_object(
        'sub', pg_temp.fixture_id(label), 'role', 'authenticated',
        'session_id', pg_temp.fixture_id(label || '-session'))::text, true)::text
$$;

UPDATE auth.sessions SET not_after=now()+interval '1 hour'
WHERE id IN (pg_temp.fixture_id('patient-session'),pg_temp.fixture_id('other-patient-session'),
    pg_temp.fixture_id('doctor-session'));

SELECT set_config('clinic.m11.typed_appointment',a.id::text,true),
    set_config('clinic.m11.old_slot',a.slot_id::text,true),
    set_config('clinic.m11.current_version',a.version::text,true)
FROM public.appointments a
WHERE a.patient_id=pg_temp.fixture_id('patient-profile') AND a.consultation_type_id=pg_temp.fixture_id('type-active')
    AND a.id<>md5('m11f-book-first')::uuid
    AND a.status='pending';

INSERT INTO public.appointment_slots(id,doctor_id,clinic_id,schedule_id,start_at,end_at,status)
SELECT pg_temp.fixture_id('reschedule-slot'),a.doctor_id,a.clinic_id,c.schedule_id,c.start_at,c.end_at,'available'
FROM public.appointments a
CROSS JOIN LATERAL doctor_internal.slot_candidates(a.doctor_id,now(),(a.appointment_start AT TIME ZONE 'Asia/Colombo')::date) c
WHERE a.id=current_setting('clinic.m11.typed_appointment')::uuid
    AND c.start_at > a.appointment_start
    AND NOT EXISTS (SELECT 1 FROM public.appointment_slots x WHERE x.doctor_id=a.doctor_id AND x.start_at=c.start_at)
ORDER BY c.start_at LIMIT 1;

SELECT set_config('clinic.m11.incompatible_slot',s.id::text,true)
FROM public.appointment_slots s WHERE s.doctor_id <> pg_temp.fixture_id('doctor-profile') LIMIT 1;

SELECT pg_temp.as_actor('doctor');
SET LOCAL ROLE authenticated;
DO $doctor$
DECLARE detail jsonb := public.get_doctor_appointment_details(current_setting('clinic.m11.typed_appointment')::uuid);
BEGIN
    IF detail->>'id' IS DISTINCT FROM current_setting('clinic.m11.typed_appointment')
    THEN RAISE EXCEPTION 'Doctor detail does not project same typed appointment'; END IF;
    RAISE NOTICE 'Doctor detail reads same appointment; typed label matches saved label: %',
        detail->>'consultation_type' = 'Synthetic type';
END
$doctor$;
RESET ROLE;

SELECT pg_temp.as_actor('other-patient');
SET LOCAL ROLE authenticated;
DO $foreign$
BEGIN
    IF EXISTS (SELECT 1 FROM public.appointments WHERE id=current_setting('clinic.m11.typed_appointment')::uuid)
    THEN RAISE EXCEPTION 'Foreign Patient can read typed appointment'; END IF;
    BEGIN
        PERFORM public.reschedule_patient_appointment(current_setting('clinic.m11.typed_appointment')::uuid,
            pg_temp.fixture_id('reschedule-slot'),current_setting('clinic.m11.current_version')::integer,NULL);
        RAISE EXCEPTION 'Foreign Patient could reschedule';
    EXCEPTION WHEN insufficient_privilege THEN NULL; END;
END
$foreign$;
RESET ROLE;

SELECT pg_temp.as_actor('patient');
SET LOCAL ROLE authenticated;
DO $reschedule$
DECLARE a uuid := current_setting('clinic.m11.typed_appointment')::uuid;
    v integer := current_setting('clinic.m11.current_version')::integer;
BEGIN
    IF NOT EXISTS(SELECT 1 FROM public.appointments WHERE id=a
        AND consultation_type_id=pg_temp.fixture_id('type-active') AND consultation_type_name='Synthetic type')
    THEN RAISE EXCEPTION 'Patient cannot read persisted selection'; END IF;
    BEGIN
        PERFORM public.reschedule_patient_appointment(a,current_setting('clinic.m11.incompatible_slot')::uuid,v,NULL);
        RAISE EXCEPTION 'Incompatible slot accepted';
    EXCEPTION WHEN serialization_failure THEN NULL; END;
    IF public.reschedule_patient_appointment(a,pg_temp.fixture_id('reschedule-slot'),v,'Synthetic reschedule') <> v+1
    THEN RAISE EXCEPTION 'Compatible reschedule unsuccessful'; END IF;
    IF NOT EXISTS(SELECT 1 FROM public.appointments WHERE id=a AND slot_id=pg_temp.fixture_id('reschedule-slot')
        AND consultation_type_id=pg_temp.fixture_id('type-active') AND consultation_type_name='Synthetic type')
    THEN RAISE EXCEPTION 'Typed selection was not preserved'; END IF;
END
$reschedule$;
SELECT public.cancel_patient_appointment(current_setting('clinic.m11.typed_appointment')::uuid,
    current_setting('clinic.m11.current_version')::integer+1,'Synthetic cancellation');
RESET ROLE;

DO $final$
DECLARE a uuid := current_setting('clinic.m11.typed_appointment')::uuid;
BEGIN
    IF NOT EXISTS(SELECT 1 FROM public.appointments WHERE id=a AND status='cancelled'
        AND consultation_type_id=pg_temp.fixture_id('type-active'))
        OR (SELECT count(*) FROM public.appointment_slots WHERE status='available'
            AND id IN (pg_temp.fixture_id('reschedule-slot'),current_setting('clinic.m11.old_slot')::uuid)) <> 2
        OR (SELECT count(DISTINCT action) FROM public.appointment_history WHERE appointment_id=a
            AND action IN ('appointment_created','appointment_rescheduled','appointment_cancelled')) <> 3
        OR NOT EXISTS (SELECT 1 FROM public.notifications WHERE reference_id=a AND reference_type='appointment'
            AND type='appointment_rescheduled' AND recipient_id=pg_temp.fixture_id('doctor') AND NOT is_read)
        OR (SELECT count(*) FROM public.notifications WHERE reference_id=a AND reference_type='appointment'
            AND type='appointment_cancelled' AND recipient_id IN (pg_temp.fixture_id('doctor'),pg_temp.fixture_id('patient'))
            AND NOT is_read) <> 2
    THEN RAISE EXCEPTION 'Lifecycle, slot release, history or notices incorrect'; END IF;
END
$final$;
SELECT 'PASS typed lifecycle: Doctor compatibility, Patient ownership, compatible reschedule, incompatible rejection, cancellation, slot release, history and notices';
