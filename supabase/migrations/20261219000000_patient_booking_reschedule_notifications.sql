-- PF02: Persistent Patient inbox notifications for Patient-initiated booking and rescheduling.
-- Preserves all existing function signatures, permissions, RLS policies, Doctor notifications,
-- staff-initiated reschedule behavior, and recipient-scoped deduplication.

BEGIN;

CREATE OR REPLACE FUNCTION doctor_internal.appointment_event(
    a public.appointments,
    previous public.appointments,
    kind text,
    note text DEFAULT NULL
)
RETURNS void
LANGUAGE plpgsql
SET search_path = ''
AS $$
DECLARE
    recipient uuid;
    doctor_account uuid;
BEGIN
    INSERT INTO public.appointment_history(appointment_id, action, old_values, new_values, reason, changed_by, created_at)
    VALUES(
        a.id,
        kind,
        CASE WHEN previous.id IS NOT NULL THEN
            jsonb_build_object('status', previous.status, 'slot_id', previous.slot_id, 'version', previous.version)
        END,
        jsonb_build_object('status', a.status, 'slot_id', a.slot_id, 'version', a.version, 'actor_role', doctor_internal.role()),
        note,
        auth.uid(),
        clock_timestamp()
    );
    PERFORM doctor_internal.audit(kind, 'appointment', a.id, ARRAY['status', 'slot_id', 'version']);

    IF kind IN ('appointment_created', 'appointment_confirmed', 'appointment_cancelled') THEN
        BEGIN
            SELECT account_id INTO recipient FROM public.patient_profiles WHERE id = a.patient_id;
            PERFORM doctor_internal.notify(
                recipient,
                'appointment:' || a.id || ':' || a.version,
                kind,
                CASE kind
                    WHEN 'appointment_created' THEN 'Appointment booked'
                    WHEN 'appointment_confirmed' THEN 'Appointment confirmed'
                    ELSE 'Appointment cancelled'
                END,
                CASE kind
                    WHEN 'appointment_created' THEN
                        CASE WHEN a.status = 'pending'
                            THEN 'Your appointment ' || a.appointment_code || ' request has been successfully submitted and is pending confirmation.'
                            ELSE 'Your appointment ' || a.appointment_code || ' has been booked.'
                        END
                    WHEN 'appointment_confirmed' THEN 'Appointment ' || a.appointment_code || ' has been confirmed.'
                    ELSE 'Appointment ' || a.appointment_code || ' has been cancelled.'
                END,
                'appointment',
                a.id
            );
        EXCEPTION WHEN OTHERS THEN
            RAISE LOG 'Patient appointment notification failed. SQLSTATE %', SQLSTATE;
        END;
    END IF;

    IF kind IN ('appointment_created', 'appointment_cancelled') THEN
        BEGIN
            SELECT account_id INTO doctor_account FROM public.doctor_profiles WHERE id = a.doctor_id;
            PERFORM doctor_internal.notify(
                doctor_account,
                'appointment:' || a.id || ':' || a.version,
                kind,
                'Appointment update',
                'An assigned appointment has been updated.',
                'appointment',
                a.id
            );
        EXCEPTION WHEN OTHERS THEN
            RAISE LOG 'Doctor appointment notification failed. SQLSTATE %', SQLSTATE;
        END;
    END IF;
END
$$;

CREATE OR REPLACE FUNCTION public.reschedule_patient_appointment(
    appointment uuid,
    new_slot uuid,
    expected_version integer,
    reason text DEFAULT NULL
)
RETURNS integer
LANGUAGE plpgsql
VOLATILE
SECURITY DEFINER
SET search_path = ''
AS $$
DECLARE
    v_uid uuid := auth.uid();
    v_claims jsonb := auth.jwt();
    v_session_id text := v_claims ->> 'session_id';
    v_session_uuid uuid;
    v_reason text := NULL;
    previous public.appointments;
    changed public.appointments;
    old_slot public.appointment_slots;
    target_slot public.appointment_slots;
    v_target_doctor uuid;
    v_target_clinic uuid;
    v_locked_doctor uuid;
    v_doctor_account uuid;
    v_patient_account uuid;
BEGIN
    IF v_uid IS NULL
       OR (v_claims ->> 'role') IS DISTINCT FROM 'authenticated'
       OR doctor_internal.role() IS DISTINCT FROM 'patient'
       OR v_session_id IS NULL
       OR pg_catalog.pg_input_is_valid(v_session_id, 'uuid') IS NOT true THEN
        RAISE EXCEPTION 'Access denied' USING ERRCODE = '42501';
    END IF;

    v_session_uuid := v_session_id::uuid;

    IF NOT EXISTS (
           SELECT 1
           FROM public.user_accounts ua
           WHERE ua.id = v_uid
             AND ua.role = 'patient'
             AND ua.status = 'active'
             AND ua.must_change_password = false
       )
       OR public.has_application_access() IS DISTINCT FROM true
       OR NOT EXISTS (
           SELECT 1
           FROM auth.sessions s
           WHERE s.id = v_session_uuid
             AND s.user_id = v_uid
             AND (s.not_after IS NULL OR s.not_after > pg_catalog.clock_timestamp())
       ) THEN
        RAISE EXCEPTION 'Access denied' USING ERRCODE = '42501';
    END IF;

    IF appointment IS NULL OR new_slot IS NULL OR expected_version IS NULL OR expected_version <= 0 THEN
        RAISE EXCEPTION 'Invalid rescheduling request' USING ERRCODE = '22023';
    END IF;

    IF reason IS NOT NULL THEN
        v_reason := NULLIF(
            pg_catalog.regexp_replace(reason, '^[[:space:]]+|[[:space:]]+$', '', 'g'),
            ''
        );
        IF v_reason IS NOT NULL AND pg_catalog.char_length(v_reason) > 500 THEN
            RAISE EXCEPTION 'Invalid rescheduling reason' USING ERRCODE = '22023';
        END IF;
    END IF;

    SELECT * INTO previous FROM public.appointments WHERE id = appointment;
    IF NOT FOUND OR NOT COALESCE(doctor_internal.owns_patient(previous.patient_id), false) THEN
        RAISE EXCEPTION 'Access denied' USING ERRCODE = '42501';
    END IF;

    v_locked_doctor := previous.doctor_id;
    PERFORM doctor_internal.lock_doctor(v_locked_doctor);
    SELECT * INTO previous FROM public.appointments WHERE id = appointment FOR UPDATE;

    IF NOT FOUND OR previous.doctor_id IS DISTINCT FROM v_locked_doctor THEN
        RAISE EXCEPTION 'Appointment changed' USING ERRCODE = '40001';
    END IF;

    -- Revalidate full authorization and ownership after acquiring locks.
    IF doctor_internal.role() IS DISTINCT FROM 'patient'
       OR NOT EXISTS (
           SELECT 1
           FROM public.user_accounts ua
           WHERE ua.id = v_uid
             AND ua.role = 'patient'
             AND ua.status = 'active'
             AND ua.must_change_password = false
         )
       OR public.has_application_access() IS DISTINCT FROM true
       OR NOT EXISTS (
           SELECT 1
           FROM auth.sessions s
           WHERE s.id = v_session_uuid
             AND s.user_id = v_uid
             AND (s.not_after IS NULL OR s.not_after > pg_catalog.clock_timestamp())
       )
       OR NOT COALESCE(doctor_internal.owns_patient(previous.patient_id), false) THEN
        RAISE EXCEPTION 'Access denied' USING ERRCODE = '42501';
    END IF;

    IF previous.version IS DISTINCT FROM expected_version THEN
        RAISE EXCEPTION 'Stale appointment' USING ERRCODE = '40001';
    END IF;

    IF previous.status NOT IN ('pending', 'confirmed')
       OR previous.appointment_start <= pg_catalog.clock_timestamp() THEN
        RAISE EXCEPTION 'Appointment unavailable for rescheduling' USING ERRCODE = '22023';
    END IF;

    PERFORM doctor_internal.expire_doctor_requests(previous.doctor_id, appointment);

    IF EXISTS (
        SELECT 1
        FROM public.appointment_reschedule_requests rr
        WHERE rr.appointment_id = appointment
          AND rr.status = 'pending'
    ) THEN
        RAISE EXCEPTION 'Active reschedule request must be resolved first' USING ERRCODE = '40001';
    END IF;

    IF new_slot = previous.slot_id THEN
        RAISE EXCEPTION 'Please select a different appointment slot' USING ERRCODE = '22023';
    END IF;

    -- Reject missing or wrong-doctor/wrong-clinic target slots before acquiring row locks.
    SELECT sl.doctor_id, sl.clinic_id
    INTO v_target_doctor, v_target_clinic
    FROM public.appointment_slots sl
    WHERE sl.id = new_slot;

    IF NOT FOUND OR (v_target_doctor, v_target_clinic) IS DISTINCT FROM (previous.doctor_id, previous.clinic_id) THEN
        RAISE EXCEPTION 'Slot unavailable' USING ERRCODE = '40001';
    END IF;

    IF previous.slot_id < new_slot THEN
        SELECT * INTO old_slot FROM public.appointment_slots WHERE id = previous.slot_id FOR UPDATE;
        SELECT * INTO target_slot FROM public.appointment_slots WHERE id = new_slot FOR UPDATE;
    ELSE
        SELECT * INTO target_slot FROM public.appointment_slots WHERE id = new_slot FOR UPDATE;
        SELECT * INTO old_slot FROM public.appointment_slots WHERE id = previous.slot_id FOR UPDATE;
    END IF;

    IF old_slot.id IS NULL
       OR old_slot.status IS DISTINCT FROM 'booked'
       OR (old_slot.doctor_id, old_slot.clinic_id, old_slot.start_at, old_slot.end_at)
          IS DISTINCT FROM (previous.doctor_id, previous.clinic_id, previous.appointment_start, previous.appointment_end) THEN
        RAISE EXCEPTION 'Original appointment slot is no longer eligible' USING ERRCODE = '40001';
    END IF;

    IF previous.appointment_start <= pg_catalog.clock_timestamp() THEN
        RAISE EXCEPTION 'Appointment unavailable for rescheduling' USING ERRCODE = '22023';
    END IF;

    IF target_slot.id IS NULL
       OR (target_slot.doctor_id, target_slot.clinic_id) IS DISTINCT FROM (previous.doctor_id, previous.clinic_id)
       OR target_slot.start_at <= pg_catalog.clock_timestamp()
       OR NOT COALESCE(doctor_internal.bookable_slot(target_slot, previous.clinic_service_id, false), false) THEN
        RAISE EXCEPTION 'Slot unavailable' USING ERRCODE = '40001';
    END IF;

    IF EXISTS (
        SELECT 1
        FROM public.appointments other
        WHERE other.patient_id = previous.patient_id
          AND other.id <> previous.id
          AND other.status IN ('pending', 'confirmed', 'in_progress')
          AND pg_catalog.tstzrange(other.appointment_start, other.appointment_end, '[)')
              && pg_catalog.tstzrange(target_slot.start_at, target_slot.end_at, '[)')
    ) THEN
        RAISE EXCEPTION 'Overlapping active appointment' USING ERRCODE = '23P01';
    END IF;

    -- Confirm authorization and session validity immediately before mutation after slot locking.
    IF doctor_internal.role() IS DISTINCT FROM 'patient'
       OR NOT EXISTS (
           SELECT 1
           FROM public.user_accounts ua
           WHERE ua.id = v_uid
             AND ua.role = 'patient'
             AND ua.status = 'active'
             AND ua.must_change_password = false
         )
       OR public.has_application_access() IS DISTINCT FROM true
       OR NOT EXISTS (
           SELECT 1
           FROM auth.sessions s
           WHERE s.id = v_session_uuid
             AND s.user_id = v_uid
             AND (s.not_after IS NULL OR s.not_after > pg_catalog.clock_timestamp())
       )
       OR NOT COALESCE(doctor_internal.owns_patient(previous.patient_id), false) THEN
        RAISE EXCEPTION 'Access denied' USING ERRCODE = '42501';
    END IF;

    UPDATE public.appointments
    SET slot_id = target_slot.id,
        appointment_start = target_slot.start_at,
        appointment_end = target_slot.end_at,
        version = version + 1,
        updated_at = pg_catalog.clock_timestamp()
    WHERE id = previous.id
    RETURNING * INTO changed;

    UPDATE public.appointment_slots
    SET status = 'booked',
        hold_expires_at = NULL,
        version = version + 1,
        updated_at = pg_catalog.clock_timestamp()
    WHERE id = target_slot.id;

    PERFORM doctor_internal.release_slot(previous.slot_id, 'booked');
    IF NOT EXISTS (
        SELECT 1
        FROM public.appointment_slots released
        WHERE released.id = previous.slot_id
          AND released.status IN ('available', 'expired')
    ) THEN
        RAISE EXCEPTION 'Original slot release failed' USING ERRCODE = '40001';
    END IF;

    PERFORM doctor_internal.appointment_event(changed, previous, 'appointment_rescheduled', v_reason);

    SELECT pp.account_id
    INTO v_patient_account
    FROM public.patient_profiles pp
    WHERE pp.id = changed.patient_id;

    IF v_patient_account IS NULL THEN
        RAISE EXCEPTION 'Patient notification recipient missing' USING ERRCODE = '40001';
    END IF;

    PERFORM doctor_internal.notify(
        v_patient_account,
        'appointment:' || changed.id || ':' || changed.version,
        'appointment_rescheduled',
        'Appointment rescheduled',
        'Your appointment ' || changed.appointment_code || ' has been successfully rescheduled.',
        'appointment',
        changed.id
    );

    IF NOT EXISTS (
        SELECT 1
        FROM public.notifications n
        WHERE n.recipient_id = v_patient_account
          AND n.event_key = 'appointment:' || changed.id || ':' || changed.version
    ) THEN
        RAISE EXCEPTION 'Patient notification creation failed' USING ERRCODE = '40001';
    END IF;

    SELECT dp.account_id
    INTO v_doctor_account
    FROM public.doctor_profiles dp
    WHERE dp.id = changed.doctor_id;

    IF v_doctor_account IS NULL THEN
        RAISE EXCEPTION 'Doctor notification recipient missing' USING ERRCODE = '40001';
    END IF;

    PERFORM doctor_internal.notify(
        v_doctor_account,
        'appointment:' || changed.id || ':' || changed.version,
        'appointment_rescheduled',
        'Appointment rescheduled',
        'A Patient has rescheduled their appointment.',
        'appointment',
        changed.id
    );

    IF NOT EXISTS (
        SELECT 1
        FROM public.notifications n
        WHERE n.recipient_id = v_doctor_account
          AND n.event_key = 'appointment:' || changed.id || ':' || changed.version
    ) THEN
        RAISE EXCEPTION 'Doctor notification creation failed' USING ERRCODE = '40001';
    END IF;

    RETURN changed.version;
END;
$$;

REVOKE ALL ON FUNCTION public.reschedule_patient_appointment(uuid, uuid, integer, text) FROM PUBLIC, anon, authenticated, service_role;
GRANT EXECUTE ON FUNCTION public.reschedule_patient_appointment(uuid, uuid, integer, text) TO authenticated;

COMMIT;
