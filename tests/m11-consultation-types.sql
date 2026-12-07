-- Use the synthetic fixture setup from m11-initial-consultation-notification.sql.
UPDATE public.doctor_profiles SET is_public=true WHERE id=pg_temp.fixture_id('doctor-profile');
INSERT INTO public.consultation_types(id,code,name,active)
VALUES (pg_temp.fixture_id('type-active'),'m11f_active','Synthetic type',true),
    (pg_temp.fixture_id('type-inactive'),'m11f_inactive','Inactive fixture type',false),
    (pg_temp.fixture_id('type-wrong'),'m11f_wrong','Unassigned fixture type',true);
INSERT INTO public.doctor_consultation_type_eligibility
VALUES (pg_temp.fixture_id('doctor-profile'),pg_temp.fixture_id('offering'),pg_temp.fixture_id('type-active')),
    (pg_temp.fixture_id('doctor-profile'),pg_temp.fixture_id('offering'),pg_temp.fixture_id('type-inactive'));

-- Use a real candidate time from the Doctor schedule.
CREATE TEMP TABLE m11f_slot AS
SELECT schedule_id,start_at,end_at FROM doctor_internal.slot_candidates(pg_temp.fixture_id('doctor-profile'),
    now(), (now() AT TIME ZONE 'Asia/Colombo')::date + (8 - extract(isodow from now() AT TIME ZONE 'Asia/Colombo')::integer))
ORDER BY start_at LIMIT 1;

INSERT INTO public.appointment_slots(id,doctor_id,clinic_id,schedule_id,start_at,end_at,status)
SELECT pg_temp.fixture_id('typed-slot'),pg_temp.fixture_id('doctor-profile'),pg_temp.fixture_id('clinic'),
    schedule_id,start_at,end_at,'available' FROM m11f_slot;

SELECT pg_temp.as_actor('patient');
SET LOCAL ROLE authenticated;
DO $booking$
DECLARE id uuid := pg_temp.fixture_id('typed-appointment'); slot uuid := pg_temp.fixture_id('typed-slot');
    offering uuid := pg_temp.fixture_id('offering'); chosen uuid := pg_temp.fixture_id('type-active'); rejected uuid;
BEGIN
    IF (SELECT count(*) FROM public.list_patient_consultation_types() t WHERE t.clinic_service_id=offering) <> 1
        OR NOT EXISTS (SELECT 1 FROM public.list_patient_consultation_types() t WHERE t.consultation_type_id=chosen)
    THEN RAISE EXCEPTION 'Wrong public type listing'; END IF;
    BEGIN
        PERFORM public.set_doctor_consultation_type_eligibility(pg_temp.fixture_id('doctor-profile'),offering,chosen,false);
        RAISE EXCEPTION 'Patient modified eligibility';
    EXCEPTION WHEN insufficient_privilege THEN NULL; END;
    FOREACH rejected IN ARRAY ARRAY[pg_temp.fixture_id('type-inactive'),pg_temp.fixture_id('type-wrong')]
    LOOP
        BEGIN
            PERFORM public.book_doctor_appointment_with_type(id,slot,offering,NULL,rejected);
            RAISE EXCEPTION 'Wrong or inactive type booked';
        EXCEPTION WHEN invalid_parameter_value THEN NULL; END;
    END LOOP;
    BEGIN
        PERFORM public.book_doctor_appointment(id,slot,offering,NULL);
        RAISE EXCEPTION 'Legacy RPC bypassed required type';
    EXCEPTION WHEN invalid_parameter_value THEN NULL; END;
    IF public.book_doctor_appointment_with_type(id,slot,offering,NULL,chosen) IS DISTINCT FROM id
        OR public.book_doctor_appointment_with_type(id,slot,offering,NULL,chosen) IS DISTINCT FROM id
    THEN RAISE EXCEPTION 'Typed booking or replay failed'; END IF;
    IF (SELECT consultation_type_name FROM public.appointments WHERE public.appointments.id=pg_temp.fixture_id('typed-appointment'))
        IS DISTINCT FROM 'Synthetic type'
    THEN RAISE EXCEPTION 'Missing appointment type snapshot'; END IF;
END
$booking$;
RESET ROLE;
UPDATE public.consultation_types SET active=false,name='Renamed fixture type' WHERE id=pg_temp.fixture_id('type-active');
DO $legacy$
BEGIN
    IF NOT EXISTS(SELECT 1 FROM public.appointments WHERE id=pg_temp.fixture_id('appointment') AND consultation_type_id IS NULL)
        OR NOT EXISTS(SELECT 1 FROM public.appointments WHERE id=pg_temp.fixture_id('typed-appointment')
            AND consultation_type_name='Synthetic type')
    THEN RAISE EXCEPTION 'Legacy or type snapshot compatibility lost'; END IF;
END
$legacy$;
SELECT 'PASS Package F directory eligibility, booking, replay, authorization and legacy snapshot';
