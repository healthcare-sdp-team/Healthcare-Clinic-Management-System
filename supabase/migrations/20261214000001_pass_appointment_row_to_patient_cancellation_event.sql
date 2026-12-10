-- Pass a single appointment composite value to the existing shared event helper.
BEGIN;

CREATE OR REPLACE FUNCTION public.cancel_patient_appointment(
    appointment uuid,
    expected_version integer,
    reason text
)
RETURNS void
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
    v_reason text;
    target public.appointments;
    v_locked_doctor uuid;
    v_doctor_account uuid;
BEGIN
    IF v_uid IS NULL
       OR (v_claims ->> 'role') IS DISTINCT FROM 'authenticated'
       OR doctor_internal.role() IS DISTINCT FROM 'patient'
       OR v_session_id IS NULL
       OR pg_catalog.pg_input_is_valid(v_session_id, 'uuid') IS NOT true THEN
        RAISE EXCEPTION 'Access denied' USING ERRCODE = '42501';
    END IF;

    v_session_uuid := v_session_id::uuid;

    v_reason := NULLIF(
        pg_catalog.regexp_replace(reason, '^[[:space:]]+|[[:space:]]+$', '', 'g'),
        ''
    );
    IF v_reason IS NULL OR pg_catalog.char_length(v_reason) > 500 THEN
        RAISE EXCEPTION 'Invalid cancellation reason' USING ERRCODE = '22023';
    END IF;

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

    IF appointment IS NULL OR expected_version IS NULL OR expected_version <= 0 THEN
        RAISE EXCEPTION 'Invalid cancellation request' USING ERRCODE = '22023';
    END IF;

    SELECT * INTO target FROM public.appointments WHERE id = appointment;
    IF NOT FOUND OR NOT COALESCE(doctor_internal.owns_patient(target.patient_id), false) THEN
        RAISE EXCEPTION 'Access denied' USING ERRCODE = '42501';
    END IF;

    v_locked_doctor := target.doctor_id;
    PERFORM doctor_internal.lock_doctor(v_locked_doctor);
    SELECT * INTO target FROM public.appointments WHERE id = appointment FOR UPDATE;

    IF NOT FOUND OR target.doctor_id IS DISTINCT FROM v_locked_doctor THEN
        RAISE EXCEPTION 'Appointment changed' USING ERRCODE = '40001';
    END IF;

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
       OR NOT COALESCE(doctor_internal.owns_patient(target.patient_id), false) THEN
        RAISE EXCEPTION 'Access denied' USING ERRCODE = '42501';
    END IF;

    IF target.version IS DISTINCT FROM expected_version THEN
        RAISE EXCEPTION 'Stale appointment' USING ERRCODE = '40001';
    END IF;

    IF target.status NOT IN ('pending', 'confirmed') THEN
        RAISE EXCEPTION 'Appointment cannot be cancelled' USING ERRCODE = '22023';
    END IF;

    PERFORM doctor_internal.expire_doctor_requests(target.doctor_id, appointment);

    IF EXISTS (
        SELECT 1
        FROM public.appointment_reschedule_requests rr
        WHERE rr.appointment_id = appointment
          AND rr.status = 'pending'
    ) THEN
        RAISE EXCEPTION 'Active reschedule request must be resolved first' USING ERRCODE = '40001';
    END IF;

    -- Confirm authorization and session validity immediately before mutation.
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
       OR NOT COALESCE(doctor_internal.owns_patient(target.patient_id), false) THEN
        RAISE EXCEPTION 'Access denied' USING ERRCODE = '42501';
    END IF;

    UPDATE public.appointments
    SET status = 'cancelled',
        cancellation_reason = v_reason,
        cancelled_at = pg_catalog.clock_timestamp(),
        version = version + 1,
        updated_at = pg_catalog.clock_timestamp()
    WHERE id = target.id;

    PERFORM doctor_internal.release_slot(target.slot_id, 'booked');
    IF NOT EXISTS (
        SELECT 1
        FROM public.appointment_slots released
        WHERE released.id = target.slot_id
          AND released.status IN ('available', 'expired')
    ) THEN
        RAISE EXCEPTION 'Slot release failed' USING ERRCODE = '40001';
    END IF;

    PERFORM doctor_internal.appointment_event(
        (SELECT a FROM public.appointments AS a WHERE a.id = target.id),
        target,
        'appointment_cancelled',
        v_reason
    );

    SELECT dp.account_id
    INTO v_doctor_account
    FROM public.doctor_profiles dp
    WHERE dp.id = target.doctor_id;

    IF v_doctor_account IS NOT NULL THEN
        PERFORM doctor_internal.notify(
            v_doctor_account,
            'appointment:' || target.id || ':' || (target.version + 1),
            'appointment_cancelled',
            'Appointment cancelled',
            'A Patient has cancelled their appointment.',
            'appointment',
            target.id
        );
    END IF;

    -- AUDIT LOG: Record the cancellation action
    PERFORM doctor_internal.audit(
        'appointment_cancelled',
        'appointment',
        target.id,
        ARRAY['status', 'cancellation_reason', 'cancelled_at', 'version']
    );
END;
$$;

COMMIT;
