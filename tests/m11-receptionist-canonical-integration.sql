-- Use the synthetic fixture setup from m11-initial-consultation-notification.sql.
INSERT INTO auth.users(id,email,email_confirmed_at)
SELECT pg_temp.fixture_id(name), name || '-m11g@example.invalid', now()
FROM (VALUES ('reception'),('foreign-reception')) x(name);
INSERT INTO public.user_accounts(id,role,status,must_change_password)
SELECT pg_temp.fixture_id(name),'receptionist','active',false
FROM (VALUES ('reception'),('foreign-reception')) x(name);
INSERT INTO auth.sessions(id,user_id,created_at,updated_at,not_after)
SELECT pg_temp.fixture_id(name || '-session'),pg_temp.fixture_id(name),now(),now(),now()+interval '1 hour'
FROM (VALUES ('reception'),('foreign-reception')) x(name);
INSERT INTO public.clinics(id,name,address,contact_number,operating_hours,timezone,status)
VALUES (pg_temp.fixture_id('foreign-clinic'),'Other fixture clinic','Synthetic address','+15550000000','{}','Asia/Colombo','active');
INSERT INTO public.clinic_receptionists(account_id,clinic_id,assigned_by)
VALUES (pg_temp.fixture_id('reception'),pg_temp.fixture_id('clinic'),pg_temp.fixture_id('admin')),
    (pg_temp.fixture_id('foreign-reception'),pg_temp.fixture_id('foreign-clinic'),pg_temp.fixture_id('admin'));

SELECT pg_temp.as_actor('patient');
SET LOCAL ROLE authenticated;
SELECT public.submit_support_request('clinic','appointment_request','Fixture appointment request',
    'Synthetic question',pg_temp.fixture_id('clinic'),pg_temp.fixture_id('appointment'),pg_temp.fixture_id('clinic-submit'));
RESET ROLE;
SELECT set_config('clinic.m11g.submission',id::text,true) FROM public.support_submissions
WHERE request_key=pg_temp.fixture_id('clinic-submit');

SELECT pg_temp.as_actor('foreign-reception');
SET LOCAL ROLE authenticated;
DO $denials$
BEGIN
    BEGIN
        PERFORM public.reception_check_in_appointment(pg_temp.fixture_id('appointment'),1);
        RAISE EXCEPTION 'Foreign clinic could check in';
    EXCEPTION WHEN no_data_found THEN NULL; END;
    BEGIN
        PERFORM public.reception_reply_inquiry(current_setting('clinic.m11g.submission')::uuid,'Denied',pg_temp.fixture_id('deny'));
        RAISE EXCEPTION 'Foreign clinic could reply';
    EXCEPTION WHEN no_data_found THEN NULL; END;
END
$denials$;
RESET ROLE;

SELECT pg_temp.as_actor('reception');
SET LOCAL ROLE authenticated;
DO $clinic$
DECLARE s uuid := current_setting('clinic.m11g.submission')::uuid;
BEGIN
    IF NOT EXISTS (SELECT 1 FROM jsonb_array_elements(public.reception_list_inquiries()) x WHERE x->>'id'=s::text)
        OR public.reception_inquiry_detail(s)->'request'->>'id' IS DISTINCT FROM s::text
    THEN RAISE EXCEPTION 'Canonical clinic record not returned'; END IF;
    IF public.reception_check_in_appointment(pg_temp.fixture_id('appointment'),1) <> 2
    THEN RAISE EXCEPTION 'Check-in version mismatch'; END IF;
    BEGIN
        PERFORM public.reception_check_in_appointment(pg_temp.fixture_id('appointment'),2);
        RAISE EXCEPTION 'Duplicate check-in accepted';
    EXCEPTION WHEN invalid_parameter_value THEN NULL; END;
    PERFORM public.reception_reply_inquiry(s,'Synthetic clinic reply',pg_temp.fixture_id('reply'));
    PERFORM public.reception_reply_inquiry(s,'Synthetic clinic reply',pg_temp.fixture_id('reply'));
    IF public.reception_inquiry_detail(s)->'request'->>'status' <> 'in_progress'
    THEN RAISE EXCEPTION 'Reply did not move the request to in progress'; END IF;
    PERFORM public.reception_update_inquiry(s,'resolved',pg_temp.fixture_id('resolve'));
    PERFORM public.reception_update_inquiry(s,'resolved',pg_temp.fixture_id('resolve'));
END
$clinic$;
RESET ROLE;

DO $state$
DECLARE s uuid := current_setting('clinic.m11g.submission')::uuid;
BEGIN
    IF NOT EXISTS (SELECT 1 FROM public.appointments WHERE id=pg_temp.fixture_id('appointment')
        AND status='confirmed' AND checked_in_at IS NOT NULL AND checked_in_by=pg_temp.fixture_id('reception'))
        OR (SELECT count(*) FROM public.appointment_history WHERE appointment_id=pg_temp.fixture_id('appointment')
            AND action='appointment_checked_in') <> 1
        OR (SELECT count(*) FROM public.notifications WHERE reference_type='support_submission' AND reference_id=s
            AND recipient_id=pg_temp.fixture_id('patient') AND type IN ('support_reply','support_status') AND NOT is_read) <> 2
    THEN RAISE EXCEPTION 'Wrong appointment history or linked Patient notices'; END IF;
END
$state$;

SELECT pg_temp.as_actor('patient');
SET LOCAL ROLE authenticated;
DO $patient$
DECLARE s uuid := current_setting('clinic.m11g.submission')::uuid;
BEGIN
    IF (SELECT status FROM public.support_submissions WHERE id=s) IS DISTINCT FROM 'resolved'
        OR (SELECT count(*) FROM public.support_messages WHERE submission_id=s AND body='Synthetic clinic reply') <> 1
        OR (SELECT count(*) FROM public.list_patient_support_status_history(s)) <> 2
    THEN RAISE EXCEPTION 'Patient support read-back differs'; END IF;
END
$patient$;
RESET ROLE;

SELECT pg_temp.as_actor('other-patient');
SET LOCAL ROLE authenticated;
DO $foreign_patient$
DECLARE s uuid := current_setting('clinic.m11g.submission')::uuid;
BEGIN
    IF EXISTS (SELECT 1 FROM public.support_submissions WHERE id=s)
        OR EXISTS (SELECT 1 FROM public.support_messages WHERE submission_id=s)
    THEN RAISE EXCEPTION 'Foreign Patient can read clinic request'; END IF;
END
$foreign_patient$;
RESET ROLE;

SELECT pg_temp.as_actor('doctor');
SET LOCAL ROLE authenticated;
SELECT public.start_doctor_consultation(pg_temp.fixture_id('appointment'),2);
RESET ROLE;
SELECT 'PASS Package G clinic support, replay, scope, check-in and Doctor start';
