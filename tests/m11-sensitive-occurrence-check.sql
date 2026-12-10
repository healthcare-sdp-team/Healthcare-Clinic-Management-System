-- Run after the synthetic E/G fixture setup in a rollback-only E–F–G rehearsal.
DO $boundaries$
DECLARE
    a public.appointments;
    sample record;
BEGIN
    a.status := 'confirmed';
    a.occurrence_number := 1;
    a.appointment_start := '2026-12-08 09:00:00+05:30';
    a.appointment_end := '2026-12-08 09:30:00+05:30';
    FOR sample IN SELECT * FROM (VALUES
        ('2026-12-08 08:29:59.999999+05:30'::timestamptz,'too_early'),
        ('2026-12-08 08:30:00+05:30','eligible'),
        ('2026-12-08 08:59:00+05:30','eligible'),
        ('2026-12-08 09:00:00+05:30','eligible'),
        ('2026-12-08 09:10:00+05:30','eligible'),
        ('2026-12-08 09:30:00+05:30','eligible'),
        ('2026-12-08 09:30:00.000001+05:30','ended')
    ) AS cases(at,expected)
    LOOP
        IF reception_internal.check_in_state(a,'Asia/Colombo',sample.at) IS DISTINCT FROM sample.expected
        THEN RAISE EXCEPTION 'Check-in boundary mismatch at %',sample.at; END IF;
    END LOOP;
    a.appointment_start := '2026-12-08 00:15:00+05:30';
    a.appointment_end := '2026-12-08 00:45:00+05:30';
    IF reception_internal.check_in_state(a,'Asia/Colombo','2026-12-07 23:55:00+05:30') <> 'wrong_date'
    THEN RAISE EXCEPTION 'Prior clinic-local date accepted'; END IF;
    FOR sample IN SELECT unnest(ARRAY['pending','in_progress','cancelled','completed','no_show']) AS status
    LOOP
        a.status := sample.status;
        IF reception_internal.check_in_state(a,'Asia/Colombo','2026-12-08 00:30:00+05:30') <> 'invalid_status'
        THEN RAISE EXCEPTION 'Invalid status accepted: %',sample.status; END IF;
    END LOOP;
END
$boundaries$;

-- Simulate the scheduled tuple writes made by the existing reschedule contracts.
-- Keep both slots within the server-time check-in window.
INSERT INTO public.appointment_slots(id,doctor_id,clinic_id,schedule_id,start_at,end_at,status)
SELECT pg_temp.fixture_id('slot-b'),doctor_id,clinic_id,schedule_id,end_at,end_at+interval '30 minutes','booked'
FROM public.appointment_slots WHERE id=pg_temp.fixture_id('slot');

SELECT pg_temp.as_actor('reception');
SET LOCAL ROLE authenticated;
SELECT public.reception_check_in_appointment(pg_temp.fixture_id('appointment'),1);
RESET ROLE;

UPDATE public.appointments a SET slot_id=b.id,appointment_start=b.start_at,appointment_end=b.end_at,version=a.version+1
FROM public.appointment_slots b WHERE a.id=pg_temp.fixture_id('appointment') AND b.id=pg_temp.fixture_id('slot-b');

SET LOCAL ROLE authenticated;
DO $moved$
DECLARE a uuid := pg_temp.fixture_id('appointment');
BEGIN
    IF public.reception_appointment_detail(a)->'appointment'->>'check_in_state' <> 'eligible'
        OR (public.reception_appointment_detail(a)->'appointment'->>'checked_in_current_occurrence')::boolean
    THEN RAISE EXCEPTION 'Prior occurrence satisfied the moved visit'; END IF;
    BEGIN
        PERFORM public.reception_check_in_appointment(a,2);
        RAISE EXCEPTION 'Stale version accepted';
    EXCEPTION WHEN serialization_failure THEN NULL; END;
    IF public.reception_check_in_appointment(a,3) <> 4
    THEN RAISE EXCEPTION 'Second occurrence was not checked in'; END IF;
    BEGIN
        PERFORM public.reception_check_in_appointment(a,4);
        RAISE EXCEPTION 'Current occurrence checked in twice';
    EXCEPTION WHEN invalid_parameter_value THEN NULL; END;
END
$moved$;
RESET ROLE;

UPDATE public.appointments a SET slot_id=b.id,appointment_start=b.start_at,appointment_end=b.end_at,version=a.version+1
FROM public.appointment_slots b WHERE a.id=pg_temp.fixture_id('appointment') AND b.id=pg_temp.fixture_id('slot');

SET LOCAL ROLE authenticated;
SELECT public.reception_check_in_appointment(pg_temp.fixture_id('appointment'),5);
RESET ROLE;

DO $history$
DECLARE a public.appointments;
BEGIN
    SELECT * INTO STRICT a FROM public.appointments WHERE id=pg_temp.fixture_id('appointment');
    IF a.status <> 'confirmed' OR a.occurrence_number <> 3 OR a.checked_in_occurrence <> 3
        OR (SELECT count(DISTINCT new_values->>'occurrence_number') FROM public.appointment_history
            WHERE appointment_id=a.id AND action='appointment_checked_in'
                AND changed_by=pg_temp.fixture_id('reception') AND new_values->>'clinic_id'=a.clinic_id::text) <> 3
    THEN RAISE EXCEPTION 'Canonical identity/history was lost on A-B-A rescheduling'; END IF;
END
$history$;
SELECT 'PASS exact timing boundaries, clinic date, five denied statuses, three A-B-A occurrences, stale version and canonical history';
