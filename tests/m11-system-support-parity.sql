-- Run after importing the exact approved System Support functions into a disposable database.
-- Prepend the fixture setup from m11-initial-consultation-notification.sql and roll back.
INSERT INTO public.admin_profiles(account_id,full_name,admin_level)
VALUES (pg_temp.fixture_id('admin'),'Synthetic Admin','system');
SELECT pg_temp.as_actor('patient');
SET LOCAL ROLE authenticated;
SELECT (public.submit_support_request('system','inquiry','Synthetic System Inquiry','Synthetic request',
    NULL,NULL,pg_temp.fixture_id('system-submission'))->>'id') AS submission_id \gset
SELECT (public.submit_support_request('system','inquiry','Synthetic System Inquiry','Synthetic request',
    NULL,NULL,pg_temp.fixture_id('system-submission'))->>'duplicate')::boolean AS duplicate \gset
RESET ROLE;
SELECT set_config('clinic.m11f.system_submission', :'submission_id', true);
SELECT set_config('clinic.m11f.system_duplicate', :'duplicate', true);
SELECT pg_temp.as_actor('admin');
SET LOCAL ROLE authenticated;
DO $check$
DECLARE s uuid := current_setting('clinic.m11f.system_submission')::uuid;
BEGIN
    IF NOT current_setting('clinic.m11f.system_duplicate')::boolean
        OR NOT EXISTS (SELECT 1 FROM jsonb_array_elements(public.admin_support_overview(p_search=>'Synthetic System Inquiry')->'rows') r
            WHERE r->>'id'=s::text)
        OR public.admin_support_detail(s)->>'id' IS DISTINCT FROM s::text
    THEN RAISE EXCEPTION 'Canonical submit, replay, inbox or detail mismatch'; END IF;
    PERFORM public.admin_support_reply(s,'Synthetic system reply',false,pg_temp.fixture_id('system-reply'));
    PERFORM public.admin_support_reply(s,'Synthetic system reply',false,pg_temp.fixture_id('system-reply'));
    IF public.admin_support_detail(s)->>'status' IS DISTINCT FROM 'in_progress'
    THEN RAISE EXCEPTION 'Reply did not move request to In Progress'; END IF;
END
$check$;
RESET ROLE;
SELECT pg_temp.as_actor('patient');
SET LOCAL ROLE authenticated;
DO $reader$
DECLARE s uuid := current_setting('clinic.m11f.system_submission')::uuid;
BEGIN
    IF (SELECT status FROM public.support_submissions WHERE id=s) IS DISTINCT FROM 'in_progress'
        OR (SELECT count(*) FROM public.support_messages WHERE submission_id=s AND body='Synthetic system reply') <> 1
        OR (SELECT count(*) FROM public.notifications WHERE reference_type='support_submission' AND reference_id=s AND type='support_reply' AND NOT is_read) <> 1
    THEN RAISE EXCEPTION 'Patient reply, state or notification mismatch'; END IF;
END
$reader$;
RESET ROLE;
SELECT pg_temp.as_actor('admin');
SET LOCAL ROLE authenticated;
SELECT public.admin_support_set_status(:'submission_id','resolved',pg_temp.fixture_id('system-resolve'));
SELECT public.admin_support_set_status(:'submission_id','resolved',pg_temp.fixture_id('system-resolve'));
RESET ROLE;
SELECT pg_temp.as_actor('patient');
SET LOCAL ROLE authenticated;
DO $resolved$
DECLARE s uuid := current_setting('clinic.m11f.system_submission')::uuid;
BEGIN
    IF (SELECT status FROM public.support_submissions WHERE id=s) IS DISTINCT FROM 'resolved'
        OR (SELECT count(*) FROM public.list_patient_support_status_history(s)) <> 2
        OR (SELECT count(*) FROM public.notifications WHERE reference_type='support_submission' AND reference_id=s AND type='support_status' AND NOT is_read) <> 1
    THEN RAISE EXCEPTION 'Patient resolution, history or notification mismatch'; END IF;
END
$resolved$;
SELECT (public.submit_support_request('clinic','inquiry','Synthetic Clinic Only','Synthetic request',
    pg_temp.fixture_id('clinic'),NULL,pg_temp.fixture_id('clinic-only'))->>'id') AS clinic_id \gset
RESET ROLE;
SELECT set_config('clinic.m11f.clinic_only', :'clinic_id', true);
SELECT pg_temp.as_actor('other-patient');
SET LOCAL ROLE authenticated;
DO $foreign_patient$
DECLARE s uuid := current_setting('clinic.m11f.system_submission')::uuid;
BEGIN
    IF EXISTS (SELECT 1 FROM public.support_submissions WHERE id=s)
        OR EXISTS (SELECT 1 FROM public.support_messages WHERE submission_id=s)
    THEN RAISE EXCEPTION 'Foreign Patient can read system support'; END IF;
END
$foreign_patient$;
RESET ROLE;
SELECT pg_temp.as_actor('doctor');
SET LOCAL ROLE authenticated;
DO $foreign_staff$
BEGIN
    PERFORM public.admin_support_overview();
    RAISE EXCEPTION 'Doctor can open System Support';
EXCEPTION WHEN insufficient_privilege THEN NULL;
END
$foreign_staff$;
RESET ROLE;
SELECT pg_temp.as_actor('admin');
SET LOCAL ROLE authenticated;
DO $clinic_boundary$
BEGIN
    IF EXISTS (SELECT 1 FROM jsonb_array_elements(public.admin_support_overview(p_search=>'Synthetic Clinic Only')->'rows'))
    THEN RAISE EXCEPTION 'Clinic support leaked to System Support'; END IF;
    BEGIN
        PERFORM public.admin_support_detail(current_setting('clinic.m11f.clinic_only')::uuid);
        RAISE EXCEPTION 'System Support could open a clinic request';
    EXCEPTION WHEN no_data_found THEN NULL; END;
END
$clinic_boundary$;
RESET ROLE;
SELECT 'PASS System Support canonical submit, same-ID inbox/detail, reply, Patient notification, resolution, history, authorization, routing and replay';
