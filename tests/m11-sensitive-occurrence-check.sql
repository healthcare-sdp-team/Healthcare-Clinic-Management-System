-- Rollback-only occurrence verification on the disposable browser fixture.
DO $setup$
DECLARE a public.appointments; starts record;
BEGIN
    SELECT * INTO STRICT a FROM public.appointments WHERE patient_id=md5('m11-package-e:patient-profile')::uuid
      AND consultation_type_id=md5('m11-package-e:type-active')::uuid AND status='pending'
      AND id<>md5('m11f-book-first')::uuid;
    PERFORM set_config('clinic.m11.occurrence_appointment',a.id::text,true);
    PERFORM set_config('clinic.m11.occurrence_original',a.slot_id::text,true);
    SELECT * INTO STRICT starts FROM doctor_internal.slot_candidates(a.doctor_id,now(),(a.appointment_start AT TIME ZONE 'Asia/Colombo')::date) c
      WHERE c.start_at > a.appointment_start AND NOT EXISTS (
        SELECT 1 FROM public.appointment_slots x WHERE x.doctor_id=a.doctor_id AND x.start_at=c.start_at)
      ORDER BY c.start_at LIMIT 1;
    INSERT INTO public.appointment_slots(id,doctor_id,clinic_id,schedule_id,start_at,end_at,status)
    VALUES (md5('m11f-occurrence-target')::uuid,a.doctor_id,a.clinic_id,starts.schedule_id,starts.start_at,starts.end_at,'available');
    UPDATE public.appointments SET status='confirmed',confirmed_at=now() WHERE id=a.id;
END
$setup$;

CREATE FUNCTION pg_temp.occurrence_actor(label text) RETURNS void LANGUAGE sql AS $$
  SELECT set_config('request.jwt.claims',jsonb_build_object('sub',md5('m11-package-e:'||label)::uuid,
    'role','authenticated','session_id',md5('m11-package-e:'||label||'-session')::uuid)::text,true)::text
$$;

SELECT pg_temp.occurrence_actor('patient');
SET LOCAL ROLE authenticated;
DO $denial$
BEGIN
    PERFORM public.reception_check_in_appointment(current_setting('clinic.m11.occurrence_appointment')::uuid,1);
    RAISE EXCEPTION 'Non-receptionist check-in allowed';
EXCEPTION WHEN insufficient_privilege THEN NULL;
END
$denial$;
RESET ROLE;

-- Move first while unchecked, then check in the current occurrence.
SET LOCAL ROLE authenticated;
SELECT public.reschedule_patient_appointment(current_setting('clinic.m11.occurrence_appointment')::uuid,
    md5('m11f-occurrence-target')::uuid,1,'Synthetic move before check-in');
RESET ROLE;
SELECT pg_temp.occurrence_actor('reception');
SET LOCAL ROLE authenticated;
SELECT public.reception_check_in_appointment(current_setting('clinic.m11.occurrence_appointment')::uuid,2);
DO $current$
BEGIN
    IF (public.reception_appointment_detail(current_setting('clinic.m11.occurrence_appointment')::uuid)
        ->'appointment'->>'checked_in_current_occurrence')::boolean IS DISTINCT FROM true
    THEN RAISE EXCEPTION 'Current occurrence should display checked in'; END IF;
END
$current$;
RESET ROLE;

-- Move again. Capture the current behavior without choosing a replacement business rule.
SELECT pg_temp.occurrence_actor('patient');
SET LOCAL ROLE authenticated;
SELECT public.reschedule_patient_appointment(current_setting('clinic.m11.occurrence_appointment')::uuid,
    current_setting('clinic.m11.occurrence_original')::uuid,3,'Synthetic move after check-in');
RESET ROLE;
DO $state$
DECLARE a public.appointments;
BEGIN
    SELECT * INTO STRICT a FROM public.appointments WHERE id=current_setting('clinic.m11.occurrence_appointment')::uuid;
    IF a.slot_id <> current_setting('clinic.m11.occurrence_original')::uuid OR a.checked_in_at IS NULL OR a.status <> 'confirmed'
    THEN RAISE EXCEPTION 'Expected current historical stamp behavior changed'; END IF;
    IF NOT EXISTS (SELECT 1 FROM public.appointment_history WHERE appointment_id=a.id
        AND action='appointment_checked_in' AND new_values->>'slot_id'=md5('m11f-occurrence-target')::uuid::text)
    THEN RAISE EXCEPTION 'Original occurrence missing from check-in evidence'; END IF;
END
$state$;
SELECT pg_temp.occurrence_actor('reception');
SET LOCAL ROLE authenticated;
SELECT public.reception_check_in_appointment(current_setting('clinic.m11.occurrence_appointment')::uuid,4);
DO $moved$
BEGIN
    IF (public.reception_appointment_detail(current_setting('clinic.m11.occurrence_appointment')::uuid)
        ->'appointment'->>'checked_in_current_occurrence')::boolean IS DISTINCT FROM false
    THEN RAISE EXCEPTION 'Earlier check-in must not indicate presence at a moved occurrence'; END IF;
END
$moved$;
RESET ROLE;
DO $single$
BEGIN
    IF (SELECT count(*) FROM public.appointment_history WHERE appointment_id=current_setting('clinic.m11.occurrence_appointment')::uuid
        AND action='appointment_checked_in') <> 1
    THEN RAISE EXCEPTION 'Expected one historical check-in'; END IF;
END
$single$;
SELECT 'OBSERVED checked-in timestamp carries to a different slot; later check-in is treated as replay';

SELECT pg_temp.occurrence_actor('patient');
SET LOCAL ROLE authenticated;
SELECT public.cancel_patient_appointment(current_setting('clinic.m11.occurrence_appointment')::uuid,4,'Synthetic checked-in cancellation');
SELECT public.cancel_patient_appointment(md5('m11f-book-first')::uuid,1,'Synthetic unchecked cancellation');
RESET ROLE;

INSERT INTO public.appointment_slots(id,doctor_id,clinic_id,schedule_id,start_at,end_at,status)
VALUES (md5('m11f-noshow-slot')::uuid,md5('m11-package-e:doctor-profile')::uuid,
    md5('m11-package-e:clinic')::uuid,md5('m11-package-e:schedule')::uuid,
    now()-interval '2 hours',now()-interval '90 minutes','booked');
INSERT INTO public.appointments(id,patient_id,doctor_id,clinic_id,clinic_service_id,slot_id,
    appointment_start,appointment_end,status,created_by)
VALUES (md5('m11f-noshow-appointment')::uuid,md5('m11-package-e:patient-profile')::uuid,
    md5('m11-package-e:doctor-profile')::uuid,md5('m11-package-e:clinic')::uuid,
    md5('m11-package-e:offering')::uuid,md5('m11f-noshow-slot')::uuid,
    now()-interval '2 hours',now()-interval '90 minutes','pending',md5('m11-package-e:patient')::uuid);
UPDATE public.appointments SET status='confirmed',confirmed_at=now() WHERE id=md5('m11f-noshow-appointment')::uuid;

SELECT pg_temp.occurrence_actor('reception');
SET LOCAL ROLE authenticated;
SELECT public.reception_mark_no_show(md5('m11f-noshow-appointment')::uuid,1);
DO $terminal$
DECLARE a uuid;
BEGIN
    FOREACH a IN ARRAY ARRAY[md5('m11f-book-first')::uuid,md5('m11f-noshow-appointment')::uuid]
    LOOP
        BEGIN
            PERFORM public.reception_check_in_appointment(a,2);
            RAISE EXCEPTION 'New check-in accepted in terminal state';
        EXCEPTION WHEN serialization_failure THEN NULL; END;
    END LOOP;
    IF public.reception_check_in_appointment(current_setting('clinic.m11.occurrence_appointment')::uuid,5) <> 5
       OR public.reception_check_in_appointment(md5('m11-package-e:appointment')::uuid,4) <> 4
    THEN RAISE EXCEPTION 'Existing check-in replay changed in terminal state'; END IF;
END
$terminal$;
RESET ROLE;
SELECT 'PASS terminal cases: cancelled/no-show deny new check-in; cancelled/completed replay preserves historical record';
