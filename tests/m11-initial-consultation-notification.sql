-- Run in the same transaction as the review candidate in the isolated container only.
CREATE FUNCTION pg_temp.fixture_id(label text) RETURNS uuid
LANGUAGE sql IMMUTABLE AS $$ SELECT md5('m11-package-e:' || label)::uuid $$;

CREATE FUNCTION pg_temp.as_actor(label text) RETURNS void LANGUAGE sql AS $$
    SELECT set_config('request.jwt.claims', jsonb_build_object(
        'sub', pg_temp.fixture_id(label), 'role', 'authenticated',
        'session_id', pg_temp.fixture_id(label || '-session'))::text, true)::text
$$;

DO $fixtures$
DECLARE
    person record;
    clinic uuid := pg_temp.fixture_id('clinic');
    offering uuid := pg_temp.fixture_id('offering');
    doctor uuid := pg_temp.fixture_id('doctor-profile');
    slot uuid := pg_temp.fixture_id('slot');
    appointment uuid := pg_temp.fixture_id('appointment');
    starts timestamptz := now() - interval '1 minute';
BEGIN
    FOR person IN SELECT * FROM (VALUES ('doctor','doctor'), ('other-doctor','doctor'),
        ('patient','patient'), ('other-patient','patient'), ('admin','admin')) AS f(label, role)
    LOOP
        INSERT INTO auth.users(id,email,email_confirmed_at)
        VALUES (pg_temp.fixture_id(person.label), person.label || '-m11e@example.invalid', now());
        INSERT INTO public.user_accounts(id,role,status,must_change_password)
        VALUES (pg_temp.fixture_id(person.label),person.role,'active',false);
        INSERT INTO auth.sessions(id,user_id,created_at,updated_at,not_after)
        VALUES (pg_temp.fixture_id(person.label || '-session'),pg_temp.fixture_id(person.label),now(),now(),now() + interval '1 hour');
        IF person.role = 'patient' THEN
            INSERT INTO public.patient_profiles(id,account_id,full_name,date_of_birth,gender,contact_number)
            VALUES (pg_temp.fixture_id(person.label || '-profile'),pg_temp.fixture_id(person.label),
                'Synthetic Patient','1990-01-01','Other','+15550000000');
        END IF;
    END LOOP;
    INSERT INTO public.clinics(id,name,address,contact_number,operating_hours,timezone,status)
    VALUES (clinic,'M11E fixture clinic','Synthetic address','+15550000000',
        '{"1":[{"start":"09:00","end":"17:00"}]}','Asia/Colombo','active');
    INSERT INTO public.healthcare_services(id,name,description,status)
    VALUES (pg_temp.fixture_id('service'),'M11E fixture service','Synthetic service','active');
    INSERT INTO public.clinic_services(id,clinic_id,service_id,status)
    VALUES (offering,clinic,pg_temp.fixture_id('service'),'active');
    INSERT INTO public.doctor_profiles(id,account_id,full_name,contact_number,registration_number,designation)
    VALUES (doctor,pg_temp.fixture_id('doctor'),'Synthetic Doctor','+15550000000','M11E-FIXTURE','Doctor');
    INSERT INTO public.doctor_clinic_assignments(doctor_id,clinic_service_id,assigned_by,status,assigned_at)
    VALUES (doctor,offering,pg_temp.fixture_id('admin'),'active',now());
    INSERT INTO public.doctor_schedules(id,doctor_id,clinic_id,schedule_type,day_of_week,start_time,end_time,
        slot_duration,break_times,is_working,is_active,clinic_service_ids)
    VALUES (pg_temp.fixture_id('schedule'),doctor,clinic,'weekly',1,'09:00','17:00',30,'[]',true,true,ARRAY[offering]);
    INSERT INTO public.appointment_slots(id,doctor_id,clinic_id,schedule_id,start_at,end_at,status)
    VALUES (slot,doctor,clinic,pg_temp.fixture_id('schedule'),starts,starts + interval '30 minutes','booked');
    INSERT INTO public.appointments(id,patient_id,doctor_id,clinic_id,clinic_service_id,slot_id,
        appointment_start,appointment_end,status,created_by)
    VALUES (appointment,pg_temp.fixture_id('patient-profile'),doctor,clinic,offering,slot,
        starts,starts + interval '30 minutes','pending',pg_temp.fixture_id('patient'));
    UPDATE public.appointments SET status='confirmed',confirmed_at=now() WHERE id=appointment;
END
$fixtures$;

SELECT pg_temp.as_actor('doctor');
SET LOCAL ROLE authenticated;
SELECT public.start_doctor_consultation(pg_temp.fixture_id('appointment'), 1) AS version_id \gset
RESET ROLE;
SELECT set_config('clinic.m11e.version_id', :'version_id', true);
SELECT set_config('clinic.m11e.consultation_id', consultation_id::text, true)
FROM public.consultation_versions WHERE id=:'version_id';
SELECT pg_temp.as_actor('doctor');
SET LOCAL ROLE authenticated;
SELECT public.save_doctor_consultation_draft(id,updated_at,'Synthetic symptoms','Synthetic diagnosis',
    'PRIVATE-M11E','Synthetic summary',NULL,NULL,'[]') AS draft_at
FROM public.consultation_versions WHERE id=:'version_id' \gset
RESET ROLE;
SELECT set_config('clinic.m11e.draft_at', :'draft_at', true);

SELECT pg_temp.as_actor('other-doctor');
SET LOCAL ROLE authenticated;
DO $denial$
BEGIN
    PERFORM public.publish_doctor_consultation_version(current_setting('clinic.m11e.version_id')::uuid, current_setting('clinic.m11e.draft_at')::timestamptz);
    RAISE EXCEPTION 'Foreign Doctor could publish';
EXCEPTION WHEN insufficient_privilege THEN NULL;
END
$denial$;
RESET ROLE;

CREATE FUNCTION pg_temp.fail_notice() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF NEW.event_key = 'consultation_version:' || current_setting('clinic.m11e.version_id') THEN
        RAISE EXCEPTION USING ERRCODE='P0042', MESSAGE='Controlled notification insert failure';
    END IF;
    RETURN NEW;
END
$$;
CREATE TRIGGER m11e_fail_notice BEFORE INSERT ON public.notifications FOR EACH ROW EXECUTE FUNCTION pg_temp.fail_notice();

SELECT pg_temp.as_actor('doctor');
SET LOCAL ROLE authenticated;
DO $failure$
BEGIN
    PERFORM public.publish_doctor_consultation_version(current_setting('clinic.m11e.version_id')::uuid,current_setting('clinic.m11e.draft_at')::timestamptz);
    RAISE EXCEPTION 'Expected notification failure';
EXCEPTION WHEN SQLSTATE 'P0042' THEN NULL;
END
$failure$;
RESET ROLE;
DROP TRIGGER m11e_fail_notice ON public.notifications;
DO $rollback$
BEGIN
    IF (SELECT status FROM public.appointments WHERE id=pg_temp.fixture_id('appointment')) <> 'in_progress'
        OR (SELECT status FROM public.consultation_versions WHERE id=current_setting('clinic.m11e.version_id')::uuid) <> 'draft'
        OR EXISTS (SELECT 1 FROM public.appointment_history WHERE appointment_id=pg_temp.fixture_id('appointment') AND action='appointment_completed')
    THEN RAISE EXCEPTION 'Publication or history was not rolled back'; END IF;
END
$rollback$;

SET LOCAL ROLE authenticated;
SELECT public.publish_doctor_consultation_version(:'version_id', :'draft_at');
DO $retry$
BEGIN
    PERFORM public.publish_doctor_consultation_version(current_setting('clinic.m11e.version_id')::uuid,current_setting('clinic.m11e.draft_at')::timestamptz);
    RAISE EXCEPTION 'Expected published version retry to reject';
EXCEPTION WHEN serialization_failure THEN NULL;
END
$retry$;
SELECT public.amend_doctor_consultation(current_setting('clinic.m11e.consultation_id')::uuid, 1, 'Synthetic amendment') AS amendment_id \gset
SELECT public.publish_doctor_consultation_version(id,updated_at)
FROM public.consultation_versions WHERE id=:'amendment_id';
RESET ROLE;

DO $assert$
DECLARE target uuid := current_setting('clinic.m11e.consultation_id')::uuid;
BEGIN
    IF (SELECT count(*) FROM public.notifications WHERE reference_id=target AND reference_type='consultation') <> 2
        OR NOT EXISTS (SELECT 1 FROM public.notifications WHERE reference_id=target
            AND type='consultation_published' AND recipient_id=pg_temp.fixture_id('patient') AND NOT is_read
            AND event_key = 'consultation_version:' || current_setting('clinic.m11e.version_id')
            AND message NOT LIKE '%PRIVATE-M11E%')
        OR NOT EXISTS (SELECT 1 FROM public.notifications WHERE reference_id=target
            AND type='consultation_amended' AND recipient_id=pg_temp.fixture_id('patient'))
    THEN RAISE EXCEPTION 'Wrong publication or amendment notices'; END IF;
    IF (SELECT status FROM public.appointments WHERE id=pg_temp.fixture_id('appointment')) <> 'completed'
        OR (SELECT count(*) FROM public.appointment_history WHERE appointment_id=pg_temp.fixture_id('appointment')
            AND action='appointment_completed') <> 1
    THEN RAISE EXCEPTION 'Wrong appointment completion or history'; END IF;
END
$assert$;

SELECT pg_temp.as_actor('patient');
SET LOCAL ROLE authenticated;
DO $owner$
DECLARE summary jsonb := public.get_patient_consultation_summary(current_setting('clinic.m11e.consultation_id')::uuid);
BEGIN
    IF summary IS NULL OR summary::text LIKE '%PRIVATE-M11E%' OR summary ? 'clinical_notes'
    THEN RAISE EXCEPTION 'Wrong owner projection'; END IF;
END
$owner$;
RESET ROLE;
SELECT pg_temp.as_actor('other-patient');
SET LOCAL ROLE authenticated;
DO $foreign_patient$
BEGIN
    IF public.get_patient_consultation_summary(current_setting('clinic.m11e.consultation_id')::uuid) IS NOT NULL
        OR EXISTS (SELECT 1 FROM public.notifications WHERE reference_id=current_setting('clinic.m11e.consultation_id')::uuid)
    THEN RAISE EXCEPTION 'Foreign Patient could see consultation or notification'; END IF;
END
$foreign_patient$;
RESET ROLE;
SELECT 'PASS Package E publication, notification, rollback, retry, amendment and ownership';
