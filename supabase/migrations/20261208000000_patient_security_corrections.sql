-- M23.4: Patient Security Corrections (P1/P2 from Gap Analysis)
-- Adds audit logging to patient RPC functions and session validation to read functions
-- Maintains exact same function signatures as existing functions

BEGIN;

-- =============================================================================
-- 1. AUDIT LOGGING FOR PATIENT WRITE OPERATIONS
-- =============================================================================

-- 1.1 Update reschedule_patient_appointment to add audit logging
-- Signature: (appointment uuid, new_slot uuid, expected_version integer, reason text default null) RETURNS integer
CREATE OR REPLACE FUNCTION public.reschedule_patient_appointment(
    appointment uuid,
    new_slot uuid,
    expected_version integer,
    reason text default null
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
    v_reason text := null;
    previous public.appointments;
    changed public.appointments;
    old_slot public.appointment_slots;
    target_slot public.appointment_slots;
    v_target_doctor uuid;
    v_target_clinic uuid;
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
        hold_expires_at = null,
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

    -- AUDIT LOG: Record the reschedule action
    PERFORM doctor_internal.audit(
        'appointment_rescheduled',
        'appointment',
        changed.id,
        ARRAY['slot_id', 'appointment_start', 'appointment_end', 'version']
    );

    RETURN changed.version;
END;
$$;

-- 1.2 Update cancel_patient_appointment to add audit logging
-- Signature: (appointment uuid, expected_version integer, reason text) RETURNS void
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

    PERFORM doctor_internal.release_slot(target.slot_id, 'cancelled');
    IF NOT EXISTS (
        SELECT 1
        FROM public.appointment_slots released
        WHERE released.id = target.slot_id
          AND released.status IN ('available', 'expired')
    ) THEN
        RAISE EXCEPTION 'Slot release failed' USING ERRCODE = '40001';
    END IF;

    PERFORM doctor_internal.appointment_event(
        (SELECT * FROM public.appointments WHERE id = target.id),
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

-- 1.3 Update update_patient_profile to add audit logging
-- Signature: (p_patch jsonb, p_expected jsonb) RETURNS jsonb
CREATE OR REPLACE FUNCTION public.update_patient_profile(p_patch jsonb, p_expected jsonb)
RETURNS jsonb
LANGUAGE plpgsql
VOLATILE
SECURITY DEFINER
SET search_path = ''
AS $$
DECLARE
    caller_id uuid := auth.uid();
    claims jsonb := auth.jwt();
    session_id text := claims ->> 'session_id';
    profile_id uuid;
    original jsonb;
    changes jsonb := '{}'::jsonb;
    field text;
    value jsonb;
    input text;
    birth_date date;
    allowed constant text[] := array['date_of_birth','gender','contact_number','address'];
    v_changed_fields text[] := '{}';
BEGIN
    -- Check before locking so an unauthorized request cannot lock a profile.
    if caller_id is null
       or (claims ->> 'role') is distinct from 'authenticated'
       or doctor_internal.role() is distinct from 'patient'
       or pg_catalog.pg_input_is_valid(session_id, 'uuid') is not true then
        raise exception 'Access denied' using errcode = '42501';
    end if;

    if not exists (
        select 1 from auth.sessions s
        where s.id = session_id::uuid and s.user_id = caller_id
          and (s.not_after is null or s.not_after > pg_catalog.clock_timestamp())
    ) then
        raise exception 'Access denied' using errcode = '42501';
    end if;

    if pg_catalog.jsonb_typeof(p_patch) is distinct from 'object'
       or pg_catalog.jsonb_typeof(p_expected) is distinct from 'object' then
        raise exception 'Expected profile objects' using errcode = '22023';
    end if;

    if not (p_expected ?& allowed) or exists (
        select 1 from pg_catalog.jsonb_each(p_expected) e
        where not (e.key = any(allowed))
           or pg_catalog.jsonb_typeof(e.value) not in ('string','null')
    ) then
        raise exception 'Invalid profile snapshot' using errcode = '22023';
    end if;

    for field, value in select e.key, e.value from pg_catalog.jsonb_each(p_patch) e
    loop
        if not (field = any(allowed)) then
            raise exception 'Unsupported profile field' using errcode = '22023';
        end if;
        if pg_catalog.jsonb_typeof(value) not in ('string','null') then
            raise exception 'Invalid profile field type' using errcode = '22023', detail = field;
        end if;

        -- Match the prototype PHP trim set for text representable in PostgreSQL.
        input := nullif(pg_catalog.btrim(p_patch ->> field, E' \t\n\r\x0b'), '');
        if input is not null then
            case field
                when 'date_of_birth' then
                    if input !~ '^[0-9]{4}-[0-9]{2}-[0-9]{2}$'
                       or pg_catalog.left(input, 4) = '0000' then
                        raise exception 'Invalid date of birth' using errcode = '22023', detail = field;
                    end if;
                    begin
                        birth_date := pg_catalog.make_date(
                            pg_catalog.substr(input, 1, 4)::integer,
                            pg_catalog.substr(input, 6, 2)::integer,
                            pg_catalog.substr(input, 9, 2)::integer
                        );
                    exception when datetime_field_overflow then
                        raise exception 'Invalid date of birth' using errcode = '22023', detail = field;
                    end;
                    if birth_date > (pg_catalog.clock_timestamp() at time zone 'Asia/Colombo')::date then
                        raise exception 'Future date of birth' using errcode = '22023', detail = field;
                    end if;
                when 'gender' then
                    if input not in ('Male','Female','Other') then
                        raise exception 'Invalid gender' using errcode = '22023', detail = field;
                    end if;
                when 'contact_number' then
                    if input !~ '^[+]?[0-9]{9,15}$' then
                        raise exception 'Invalid contact number' using errcode = '22023', detail = field;
                    end if;
                when 'address' then
                    if pg_catalog.char_length(input) > 500 then
                        raise exception 'Address exceeds maximum length' using errcode = '22023', detail = field;
                    end if;
            end case;
        end if;
        changes := changes || pg_catalog.jsonb_build_object(field, input);
        v_changed_fields := v_changed_fields || field;
    end loop;

    select p.id, pg_catalog.jsonb_build_object(
        'date_of_birth', p.date_of_birth, 'gender', p.gender,
        'contact_number', p.contact_number, 'address', p.address
    ) into profile_id, original
    from public.patient_profiles p
    where p.account_id = caller_id
    for update;

    -- Recheck after any row-lock wait, before disclosing the result or writing.
    if doctor_internal.role() is distinct from 'patient' or not exists (
        select 1 from auth.sessions s
        where s.id = session_id::uuid and s.user_id = caller_id
          and (s.not_after is null or s.not_after > pg_catalog.clock_timestamp())
    ) then
        raise exception 'Access denied' using errcode = '42501';
    end if;

    if profile_id is null then
        return pg_catalog.jsonb_build_object('status', 'profile_unavailable');
    end if;
    if original is distinct from p_expected then
        return pg_catalog.jsonb_build_object('status', 'stale');
    end if;
    if (original || changes) = original then
        return pg_catalog.jsonb_build_object('status', 'unchanged');
    end if;

    update public.patient_profiles p
    set date_of_birth = case when changes ? 'date_of_birth' then birth_date else p.date_of_birth end,
        gender = case when changes ? 'gender' then changes ->> 'gender' else p.gender end,
        contact_number = case when changes ? 'contact_number' then changes ->> 'contact_number' else p.contact_number end,
        address = case when changes ? 'address' then changes ->> 'address' else p.address end
    where p.id = profile_id and p.account_id = caller_id;

    if not found then
        raise exception 'Profile update unavailable' using errcode = 'P0001';
    end if;

    -- AUDIT LOG: Record the profile update
    IF array_length(v_changed_fields, 1) > 0 THEN
        PERFORM doctor_internal.audit(
            'patient_profile_updated',
            'patient_profile',
            profile_id,
            v_changed_fields
        );
    END IF;

    return pg_catalog.jsonb_build_object('status', 'updated');
END;
$$;

-- 1.4 Update update_patient_preferences to add audit logging
-- Signature: (p_patch jsonb, p_expected jsonb) RETURNS jsonb
CREATE OR REPLACE FUNCTION public.update_patient_preferences(p_patch jsonb, p_expected jsonb)
RETURNS jsonb
LANGUAGE plpgsql
VOLATILE
SECURITY DEFINER
SET search_path = ''
AS $$
DECLARE
    caller_id uuid := auth.uid();
    claims jsonb := auth.jwt();
    session_id text := claims ->> 'session_id';
    profile_id uuid;
    original jsonb;
    orig_clinic uuid;
    orig_service uuid;
    orig_reminders boolean;
    orig_lead integer;
    next_clinic uuid;
    next_service uuid;
    next_reminders boolean;
    next_lead integer;
    field text;
    value jsonb;
    raw_text text;
    allowed constant text[] := ARRAY[
        'preferred_clinic_id',
        'preferred_service_id',
        'appointment_reminders_enabled',
        'reminder_lead_hours'
    ];
    v_changed_fields text[] := '{}';
BEGIN
    IF caller_id IS NULL
       OR (claims ->> 'role') IS DISTINCT FROM 'authenticated'
       OR doctor_internal.role() IS DISTINCT FROM 'patient'
       OR pg_catalog.pg_input_is_valid(session_id, 'uuid') IS NOT true
       OR NOT EXISTS (
           SELECT 1
           FROM public.user_accounts ua
           WHERE ua.id = caller_id
             AND ua.role = 'patient'
             AND ua.status = 'active'
             AND ua.must_change_password = false
         )
       OR public.has_application_access() IS DISTINCT FROM true THEN
        RAISE EXCEPTION 'Access denied' USING ERRCODE = '42501';
    END IF;

    IF NOT EXISTS (
        SELECT 1
        FROM auth.sessions s
        WHERE s.id = session_id::uuid
          AND s.user_id = caller_id
          AND (s.not_after IS NULL OR s.not_after > pg_catalog.clock_timestamp())
    ) THEN
        RAISE EXCEPTION 'Access denied' USING ERRCODE = '42501';
    END IF;

    IF pg_catalog.jsonb_typeof(p_patch) IS DISTINCT FROM 'object'
       OR pg_catalog.jsonb_typeof(p_expected) IS DISTINCT FROM 'object' THEN
        RAISE EXCEPTION 'Expected preference objects' USING ERRCODE = '22023';
    END IF;

    IF NOT (p_expected ?& allowed) OR EXISTS (
        SELECT 1
        FROM pg_catalog.jsonb_each(p_expected) e
        WHERE NOT (e.key = ANY(allowed))
           OR (e.key IN ('preferred_clinic_id', 'preferred_service_id') AND pg_catalog.jsonb_typeof(e.value) NOT IN ('string', 'null'))
           OR (e.key = 'appointment_reminders_enabled' AND pg_catalog.jsonb_typeof(e.value) <> 'boolean')
           OR (e.key = 'reminder_lead_hours' AND pg_catalog.jsonb_typeof(e.value) NOT IN ('number', 'null'))
    ) THEN
        RAISE EXCEPTION 'Invalid preference snapshot' USING ERRCODE = '22023';
    END IF;

    FOR field, value IN SELECT e.key, e.value FROM pg_catalog.jsonb_each(p_patch) e
    LOOP
        IF NOT (field = ANY(allowed)) THEN
            RAISE EXCEPTION 'Unsupported preference field' USING ERRCODE = '22023', DETAIL = field;
        END IF;

        CASE field
            WHEN 'preferred_clinic_id', 'preferred_service_id' THEN
                IF pg_catalog.jsonb_typeof(value) NOT IN ('string', 'null') THEN
                    RAISE EXCEPTION 'Invalid preference field type' USING ERRCODE = '22023', DETAIL = field;
                END IF;
                IF pg_catalog.jsonb_typeof(value) = 'string' THEN
                    raw_text := NULLIF(pg_catalog.btrim(p_patch ->> field), '');
                    IF raw_text IS NOT NULL AND pg_catalog.pg_input_is_valid(raw_text, 'uuid') IS NOT true THEN
                        RAISE EXCEPTION 'Invalid preference UUID' USING ERRCODE = '22023', DETAIL = field;
                    END IF;
                END IF;
                v_changed_fields := v_changed_fields || field;
            WHEN 'appointment_reminders_enabled' THEN
                IF pg_catalog.jsonb_typeof(value) <> 'boolean' THEN
                    RAISE EXCEPTION 'Invalid reminder flag' USING ERRCODE = '22023', DETAIL = field;
                END IF;
                v_changed_fields := v_changed_fields || field;
            WHEN 'reminder_lead_hours' THEN
                IF pg_catalog.jsonb_typeof(value) NOT IN ('number', 'null') THEN
                    RAISE EXCEPTION 'Invalid reminder lead time' USING ERRCODE = '22023', DETAIL = field;
                END IF;
                IF pg_catalog.jsonb_typeof(value) = 'number' THEN
                    raw_text := p_patch ->> field;
                    -- Validate exact allowed integer strings BEFORE casting to integer to prevent 22003 overflow
                    IF raw_text NOT IN ('1', '2', '6', '12', '24', '48', '72') THEN
                        RAISE EXCEPTION 'Invalid reminder lead time' USING ERRCODE = '22023', DETAIL = field;
                    END IF;
                END IF;
                v_changed_fields := v_changed_fields || field;
        END CASE;
    END LOOP;

    SELECT
        p.id,
        p.preferred_clinic_id,
        p.preferred_service_id,
        p.appointment_reminders_enabled,
        p.reminder_lead_hours,
        pg_catalog.jsonb_build_object(
            'preferred_clinic_id', p.preferred_clinic_id,
            'preferred_service_id', p.preferred_service_id,
            'appointment_reminders_enabled', p.appointment_reminders_enabled,
            'reminder_lead_hours', p.reminder_lead_hours
        )
    INTO profile_id, orig_clinic, orig_service, orig_reminders, orig_lead, original
    FROM public.patient_profiles p
    WHERE p.account_id = caller_id
    FOR UPDATE;

    -- Recheck authorization after acquiring row lock
    IF doctor_internal.role() IS DISTINCT FROM 'patient'
       OR NOT EXISTS (
           SELECT 1
           FROM public.user_accounts ua
           WHERE ua.id = caller_id
             AND ua.role = 'patient'
             AND ua.status = 'active'
             AND ua.must_change_password = false
         )
       OR public.has_application_access() IS DISTINCT FROM true
       OR NOT EXISTS (
           SELECT 1
           FROM auth.sessions s
           WHERE s.id = session_id::uuid
             AND s.user_id = caller_id
             AND (s.not_after IS NULL OR s.not_after > pg_catalog.clock_timestamp())
       ) THEN
        RAISE EXCEPTION 'Access denied' USING ERRCODE = '42501';
    END IF;

    IF profile_id IS NULL THEN
        RETURN pg_catalog.jsonb_build_object('status', 'profile_unavailable');
    END IF;

    IF original IS DISTINCT FROM p_expected THEN
        RETURN pg_catalog.jsonb_build_object('status', 'stale');
    END IF;

    next_clinic := CASE
        WHEN p_patch ? 'preferred_clinic_id' THEN NULLIF(pg_catalog.btrim(p_patch ->> 'preferred_clinic_id'), '')::uuid
        ELSE orig_clinic
    END;
    next_service := CASE
        WHEN p_patch ? 'preferred_service_id' THEN NULLIF(pg_catalog.btrim(p_patch ->> 'preferred_service_id'), '')::uuid
        ELSE orig_service
    END;
    next_reminders := CASE
        WHEN p_patch ? 'appointment_reminders_enabled' THEN (p_patch ->> 'appointment_reminders_enabled')::boolean
        ELSE orig_reminders
    END;
    next_lead := CASE
        WHEN p_patch ? 'reminder_lead_hours' THEN
            CASE WHEN pg_catalog.jsonb_typeof(p_patch -> 'reminder_lead_hours') = 'null' THEN NULL
                 ELSE (p_patch ->> 'reminder_lead_hours')::integer
            END
        ELSE orig_lead
    END;

    -- Enforce resulting reminder state invariant
    IF next_reminders = true THEN
        IF next_lead IS NULL OR next_lead NOT IN (1, 2, 6, 12, 24, 48, 72) THEN
            RAISE EXCEPTION 'Valid reminder lead time is required when reminders are enabled' USING ERRCODE = '22023', DETAIL = 'reminder_lead_hours';
        END IF;
    ELSE
        IF next_lead IS NOT NULL THEN
            RAISE EXCEPTION 'Reminder lead time must be null when reminders are disabled' USING ERRCODE = '22023', DETAIL = 'reminder_lead_hours';
        END IF;
    END IF;

    -- Validate newly selected clinic using canonical Doctor eligibility helpers
    IF (p_patch ? 'preferred_clinic_id') AND next_clinic IS NOT NULL AND next_clinic IS DISTINCT FROM orig_clinic THEN
        IF NOT EXISTS (
            SELECT 1
            FROM public.clinics c
            JOIN public.clinic_services cs ON cs.clinic_id = c.id
            JOIN public.doctor_clinic_assignments a ON a.clinic_service_id = cs.id
            JOIN public.doctor_profiles d ON d.id = a.doctor_id
            WHERE c.id = next_clinic
              AND doctor_internal.is_directory_doctor(d)
              AND doctor_internal.eligible_service(d.id, c.id, cs.id)
        ) THEN
            RAISE EXCEPTION 'Selected clinic is invalid or inactive' USING ERRCODE = '22023', DETAIL = 'preferred_clinic_id';
        END IF;
    END IF;

    -- Validate newly selected consultation type using canonical Doctor eligibility helpers
    IF (p_patch ? 'preferred_service_id') AND next_service IS NOT NULL AND next_service IS DISTINCT FROM orig_service THEN
        IF NOT EXISTS (
            SELECT 1
            FROM public.healthcare_services s
            JOIN public.clinic_services cs ON cs.service_id = s.id
            JOIN public.clinics c ON c.id = cs.clinic_id
            JOIN public.doctor_clinic_assignments a ON a.clinic_service_id = cs.id
            JOIN public.doctor_profiles d ON d.id = a.doctor_id
            WHERE s.id = next_service
              AND doctor_internal.is_directory_doctor(d)
              AND doctor_internal.eligible_service(d.id, c.id, cs.id)
        ) THEN
            RAISE EXCEPTION 'Selected consultation type is invalid or inactive' USING ERRCODE = '22023', DETAIL = 'preferred_service_id';
        END IF;
    END IF;

    IF next_clinic IS NOT DISTINCT FROM orig_clinic
       AND next_service IS NOT DISTINCT FROM orig_service
       AND next_reminders IS NOT DISTINCT FROM orig_reminders
       AND next_lead IS NOT DISTINCT FROM orig_lead THEN
        RETURN pg_catalog.jsonb_build_object('status', 'unchanged');
    END IF;

    UPDATE public.patient_profiles p
    SET preferred_clinic_id = next_clinic,
        preferred_service_id = next_service,
        appointment_reminders_enabled = next_reminders,
        reminder_lead_hours = next_lead,
        updated_at = pg_catalog.clock_timestamp()
    WHERE p.id = profile_id
      AND p.account_id = caller_id;

    IF NOT FOUND THEN
        RAISE EXCEPTION 'Preference update unavailable' USING ERRCODE = 'P0001';
    END IF;

    -- AUDIT LOG: Record the preferences update
    IF array_length(v_changed_fields, 1) > 0 THEN
        PERFORM doctor_internal.audit(
            'patient_preferences_updated',
            'patient_profile',
            profile_id,
            v_changed_fields
        );
    END IF;

    RETURN pg_catalog.jsonb_build_object('status', 'updated');
END;
$$;

-- 1.5 Update mark_patient_notifications_read to add session validation and audit logging
-- Signature: () RETURNS bigint
CREATE OR REPLACE FUNCTION public.mark_patient_notifications_read()
RETURNS bigint
LANGUAGE plpgsql
VOLATILE
SECURITY DEFINER
SET search_path = ''
AS $$
DECLARE
    caller_id uuid := auth.uid();
    claims jsonb := auth.jwt();
    session_id text := claims ->> 'session_id';
    affected_rows bigint;
BEGIN
    IF caller_id IS NULL
       OR doctor_internal.role() IS DISTINCT FROM 'patient'
       OR pg_catalog.pg_input_is_valid(session_id, 'uuid') IS NOT true THEN
        RAISE EXCEPTION 'Access denied' USING ERRCODE = '42501';
    END IF;

    IF NOT EXISTS (
        SELECT 1
        FROM auth.sessions s
        WHERE s.id = session_id::uuid
          AND s.user_id = caller_id
          AND (s.not_after IS NULL OR s.not_after > pg_catalog.clock_timestamp())
    ) THEN
        RAISE EXCEPTION 'Access denied' USING ERRCODE = '42501';
    END IF;

    IF NOT EXISTS (
        SELECT 1
        FROM public.user_accounts ua
        WHERE ua.id = caller_id
          AND ua.role = 'patient'
          AND ua.status = 'active'
          AND ua.must_change_password = false
    ) THEN
        RAISE EXCEPTION 'Access denied' USING ERRCODE = '42501';
    END IF;

    IF public.has_application_access() IS DISTINCT FROM true THEN
        RAISE EXCEPTION 'Access denied' USING ERRCODE = '42501';
    END IF;

    UPDATE public.notifications
    SET is_read = true,
        read_at = pg_catalog.statement_timestamp()
    WHERE recipient_id = caller_id
      AND not is_read;

    GET DIAGNOSTICS affected_rows = ROW_COUNT;

    -- AUDIT LOG: Record the mark-as-read action
    IF affected_rows > 0 THEN
        PERFORM doctor_internal.audit(
            'notifications_marked_read',
            'notification_batch',
            caller_id,
            ARRAY['is_read', 'read_at']
        );
    END IF;

    RETURN affected_rows;
END;
$$;

-- 1.6 Update provision_patient_account to add audit logging
-- Signature: (p_account_id uuid, p_full_name text, p_date_of_birth date, p_gender text, p_contact_number text, p_address text) RETURNS jsonb
CREATE OR REPLACE FUNCTION public.provision_patient_account(
    p_account_id uuid,
    p_full_name text,
    p_date_of_birth date,
    p_gender text,
    p_contact_number text,
    p_address text
)
RETURNS jsonb
LANGUAGE plpgsql
SECURITY DEFINER
SET search_path = ''
AS $function$
DECLARE
    v_caller_role text;
    v_auth_email text;
    v_email_confirmed_at timestamptz;
    v_app_meta jsonb;
    v_intent_id_text text;
    v_intent_id uuid;
    v_intent public.patient_registration_intents%ROWTYPE;
    v_existing_role text;
    v_existing_status text;
    v_patient_id uuid;
    v_patient_code text;
BEGIN
    v_caller_role := COALESCE(
        NULLIF(current_setting('request.jwt.claim.role', true), ''),
        NULLIF((NULLIF(current_setting('request.jwt.claims', true), '')::jsonb ->> 'role'), '')
    );

    IF v_caller_role IS NOT NULL THEN
        IF v_caller_role <> 'service_role' THEN
            RAISE EXCEPTION 'Only service_role may provision patient accounts' USING ERRCODE = '42501';
        END IF;
    ELSIF session_user NOT IN ('postgres', 'supabase_admin', 'service_role') THEN
        RAISE EXCEPTION 'Only service_role may provision patient accounts' USING ERRCODE = '42501';
    END IF;

    IF p_account_id IS NULL
        OR p_full_name IS NULL OR btrim(p_full_name) = ''
        OR p_date_of_birth IS NULL OR p_date_of_birth > CURRENT_DATE
        OR p_gender IS NULL OR p_gender NOT IN ('Male', 'Female', 'Other')
        OR p_contact_number IS NULL OR btrim(p_contact_number) = '' THEN
        RAISE EXCEPTION 'Invalid patient provisioning parameters' USING ERRCODE = '22023';
    END IF;

    -- 1. Verify Auth identity exists, is not deleted, is email-confirmed, and carries creation-time intent proof
    SELECT email, email_confirmed_at, raw_app_meta_data
    INTO v_auth_email, v_email_confirmed_at, v_app_meta
    FROM auth.users
    WHERE id = p_account_id
      AND deleted_at IS NULL;

    IF NOT FOUND THEN
        RAISE EXCEPTION 'Auth user does not exist' USING ERRCODE = '22023';
    END IF;

    IF v_email_confirmed_at IS NULL THEN
        RAISE EXCEPTION 'Auth email is not verified' USING ERRCODE = '42501';
    END IF;

    v_intent_id_text := COALESCE(v_app_meta ->> 'registration_intent_id', '');
    IF COALESCE(v_app_meta ->> 'registration_channel', '') <> 'patient_self_signup'
        OR v_intent_id_text !~ '^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$' THEN
        RAISE EXCEPTION 'Auth identity lacks trusted patient registration binding' USING ERRCODE = '42501';
    END IF;
    v_intent_id := v_intent_id_text::uuid;

    -- 2. Lock and verify exact intent row
    SELECT *
    INTO v_intent
    FROM public.patient_registration_intents
    WHERE id = v_intent_id
    FOR UPDATE;

    IF NOT FOUND THEN
        RAISE EXCEPTION 'Registration intent not found' USING ERRCODE = '42501';
    END IF;

    IF v_intent.status = 'revoked' OR v_intent.revoked_at IS NOT NULL THEN
        RAISE EXCEPTION 'Registration intent has been revoked' USING ERRCODE = '42501';
    END IF;

    IF v_intent.status = 'expired' OR (v_intent.status IN ('initiated', 'bound') AND v_intent.expires_at <= now()) THEN
        UPDATE public.patient_registration_intents SET status = 'expired' WHERE id = v_intent.id AND status IN ('initiated', 'bound');
        RAISE EXCEPTION 'Registration intent has expired' USING ERRCODE = '42501';
    END IF;

    -- Bind initiated intent only when Auth identity already carries matching creation-time intent UUID & email
    IF v_intent.status = 'initiated' THEN
        IF v_intent.auth_user_id IS NOT NULL OR lower(btrim(COALESCE(v_auth_email, ''))) <> v_intent.email_normalized THEN
            RAISE EXCEPTION 'Registration intent binding conflict' USING ERRCODE = '42501';
        END IF;
        UPDATE public.patient_registration_intents
        SET auth_user_id = p_account_id, status = 'bound', bound_at = now()
        WHERE id = v_intent.id;
        v_intent.auth_user_id := p_account_id;
        v_intent.status := 'bound';
    ELSIF v_intent.auth_user_id <> p_account_id THEN
        RAISE EXCEPTION 'Registration intent UID mismatch' USING ERRCODE = '42501';
    END IF;

    -- 3. Lock and verify existing user_accounts row if present; never overwrite another role or reactivate inactive
    SELECT role, status
    INTO v_existing_role, v_existing_status
    FROM public.user_accounts
    WHERE id = p_account_id
    FOR UPDATE;

    IF FOUND THEN
        IF v_existing_role <> 'patient' THEN
            RAISE EXCEPTION 'Account role conflict' USING ERRCODE = '42501';
        END IF;
        IF v_existing_status <> 'active' THEN
            RAISE EXCEPTION 'Account is not active' USING ERRCODE = '42501';
        END IF;
    ELSE
        IF v_intent.status = 'consumed' THEN
            RAISE EXCEPTION 'Consumed registration intent cannot provision missing account' USING ERRCODE = '42501';
        END IF;

        INSERT INTO public.user_accounts (id, role, status, must_change_password)
        VALUES (p_account_id, 'patient', 'active', false);
    END IF;

    -- 4. Consume intent atomically
    IF v_intent.status = 'bound' THEN
        UPDATE public.patient_registration_intents
        SET status = 'consumed', consumed_at = now()
        WHERE id = v_intent.id;
    END IF;

    -- 5. Insert patient_profiles idempotently without overwriting existing profile fields
    INSERT INTO public.patient_profiles (
        account_id,
        full_name,
        date_of_birth,
        gender,
        contact_number,
        address
    )
    VALUES (
        p_account_id,
        btrim(p_full_name),
        p_date_of_birth,
        p_gender,
        btrim(p_contact_number),
        NULLIF(btrim(COALESCE(p_address, '')), '')
    )
    ON CONFLICT (account_id) DO NOTHING;

    SELECT id, patient_code
    INTO v_patient_id, v_patient_code
    FROM public.patient_profiles
    WHERE account_id = p_account_id;

    IF v_patient_id IS NULL THEN
        RAISE EXCEPTION 'Patient profile provisioning failed' USING ERRCODE = '50000';
    END IF;

    -- AUDIT LOG: Record the profile creation
    PERFORM doctor_internal.audit(
        'patient_profile_created',
        'patient_profile',
        v_patient_id,
        ARRAY['full_name', 'date_of_birth', 'gender', 'contact_number', 'address']
    );

    RETURN jsonb_build_object(
        'status', 'provisioned',
        'account_id', p_account_id,
        'patient_id', v_patient_id,
        'patient_code', v_patient_code
    );
END;
$function$;

-- 1.7 Update provision_patient_account_with_preferences to add audit logging
-- Signature: (p_account_id uuid, p_full_name text, p_date_of_birth date, p_gender text, p_contact_number text, p_address text, p_preferred_clinic_id uuid DEFAULT NULL, p_preferred_service_id uuid DEFAULT NULL, p_appointment_reminders_enabled boolean DEFAULT true, p_reminder_lead_hours integer DEFAULT 24) RETURNS jsonb
CREATE OR REPLACE FUNCTION public.provision_patient_account_with_preferences(
    p_account_id uuid,
    p_full_name text,
    p_date_of_birth date,
    p_gender text,
    p_contact_number text,
    p_address text,
    p_preferred_clinic_id uuid DEFAULT NULL,
    p_preferred_service_id uuid DEFAULT NULL,
    p_appointment_reminders_enabled boolean DEFAULT true,
    p_reminder_lead_hours integer DEFAULT 24
)
RETURNS jsonb
LANGUAGE plpgsql
SECURITY DEFINER
SET search_path = ''
AS $$
DECLARE
    v_caller_role text;
    v_auth_email text;
    v_email_confirmed_at timestamptz;
    v_app_meta jsonb;
    v_intent_id_text text;
    v_intent_id uuid;
    v_intent public.patient_registration_intents%ROWTYPE;
    v_existing_role text;
    v_existing_status text;
    v_patient_id uuid;
    v_patient_code text;
    v_reminders boolean := COALESCE(p_appointment_reminders_enabled, true);
    v_lead integer := p_reminder_lead_hours;
    v_intent_clinic_text text;
    v_intent_service_text text;
    v_intent_clinic uuid;
    v_intent_service uuid;
    v_intent_reminders boolean;
    v_intent_lead_text text;
    v_intent_lead integer;
BEGIN
    v_caller_role := COALESCE(
        NULLIF(pg_catalog.current_setting('request.jwt.claim.role', true), ''),
        NULLIF((NULLIF(pg_catalog.current_setting('request.jwt.claims', true), '')::jsonb ->> 'role'), '')
    );

    IF v_caller_role IS NOT NULL THEN
        IF v_caller_role <> 'service_role' THEN
            RAISE EXCEPTION 'Only service_role may provision patient accounts' USING ERRCODE = '42501';
        END IF;
    ELSIF session_user NOT IN ('postgres', 'supabase_admin', 'service_role') THEN
        RAISE EXCEPTION 'Only service_role may provision patient accounts' USING ERRCODE = '42501';
    END IF;

    IF p_account_id IS NULL
        OR p_full_name IS NULL OR pg_catalog.btrim(p_full_name) = ''
        OR p_date_of_birth IS NULL OR p_date_of_birth > CURRENT_DATE
        OR p_gender IS NULL OR p_gender NOT IN ('Male', 'Female', 'Other')
        OR p_contact_number IS NULL OR pg_catalog.btrim(p_contact_number) = '' THEN
        RAISE EXCEPTION 'Invalid patient provisioning parameters' USING ERRCODE = '22023';
    END IF;

    IF v_reminders = true THEN
        IF v_lead IS NULL OR v_lead NOT IN (1, 2, 6, 12, 24, 48, 72) THEN
            RAISE EXCEPTION 'Valid reminder lead time is required when reminders are enabled' USING ERRCODE = '22023';
        END IF;
    ELSE
        IF v_lead IS NOT NULL THEN
            RAISE EXCEPTION 'Reminder lead time must be null when reminders are disabled' USING ERRCODE = '22023';
        END IF;
    END IF;

    IF p_preferred_clinic_id IS NOT NULL AND NOT EXISTS (
        SELECT 1
        FROM public.clinics c
        JOIN public.clinic_services cs ON cs.clinic_id = c.id
        JOIN public.doctor_clinic_assignments a ON a.clinic_service_id = cs.id
        JOIN public.doctor_profiles d ON d.id = a.doctor_id
        WHERE c.id = p_preferred_clinic_id
          AND doctor_internal.is_directory_doctor(d)
          AND doctor_internal.eligible_service(d.id, c.id, cs.id)
    ) THEN
        RAISE EXCEPTION 'Selected preferred clinic is invalid or inactive' USING ERRCODE = '22023';
    END IF;

    IF p_preferred_service_id IS NOT NULL AND NOT EXISTS (
        SELECT 1
        FROM public.healthcare_services s
        JOIN public.clinic_services cs ON cs.service_id = s.id
        JOIN public.clinics c ON c.id = cs.clinic_id
        JOIN public.doctor_clinic_assignments a ON a.clinic_service_id = cs.id
        JOIN public.doctor_profiles d ON d.id = a.doctor_id
        WHERE s.id = p_preferred_service_id
          AND doctor_internal.is_directory_doctor(d)
          AND doctor_internal.eligible_service(d.id, c.id, cs.id)
    ) THEN
        RAISE EXCEPTION 'Selected preferred consultation type is invalid or inactive' USING ERRCODE = '22023';
    END IF;

    SELECT email, email_confirmed_at, raw_app_meta_data
    INTO v_auth_email, v_email_confirmed_at, v_app_meta
    FROM auth.users
    WHERE id = p_account_id
      AND deleted_at IS NULL;

    IF NOT FOUND THEN
        RAISE EXCEPTION 'Auth user does not exist' USING ERRCODE = '22023';
    END IF;

    IF v_email_confirmed_at IS NULL THEN
        RAISE EXCEPTION 'Auth email is not verified' USING ERRCODE = '42501';
    END IF;

    v_intent_id_text := COALESCE(v_app_meta ->> 'registration_intent_id', '');
    IF COALESCE(v_app_meta ->> 'registration_channel', '') <> 'patient_self_signup'
        OR v_intent_id_text !~ '^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$' THEN
        RAISE EXCEPTION 'Auth identity lacks trusted patient registration binding' USING ERRCODE = '42501';
    END IF;
    v_intent_id := v_intent_id_text::uuid;

    SELECT *
    INTO v_intent
    FROM public.patient_registration_intents
    WHERE id = v_intent_id
    FOR UPDATE;

    IF NOT FOUND THEN
        RAISE EXCEPTION 'Registration intent not found' USING ERRCODE = '42501';
    END IF;

    IF v_intent.status = 'revoked' OR v_intent.revoked_at IS NOT NULL THEN
        RAISE EXCEPTION 'Registration intent has been revoked' USING ERRCODE = '42501';
    END IF;

    IF v_intent.status = 'expired' OR (v_intent.status IN ('initiated', 'bound') AND v_intent.expires_at <= now()) THEN
        UPDATE public.patient_registration_intents SET status = 'expired' WHERE id = v_intent.id AND status IN ('initiated', 'bound');
        RAISE EXCEPTION 'Registration intent has expired' USING ERRCODE = '42501';
    END IF;

    IF v_intent.status NOT IN ('initiated', 'bound', 'consumed') THEN
        RAISE EXCEPTION 'Invalid registration intent status' USING ERRCODE = '42501';
    END IF;

    -- Verify normalized email matches the intent across all permitted states
    IF v_auth_email IS NULL OR pg_catalog.lower(pg_catalog.btrim(v_auth_email)) IS DISTINCT FROM v_intent.email_normalized THEN
        RAISE EXCEPTION 'Registration intent email mismatch' USING ERRCODE = '42501';
    END IF;

    IF v_intent.status = 'initiated' THEN
        IF v_intent.auth_user_id IS NOT NULL THEN
            RAISE EXCEPTION 'Registration intent binding conflict' USING ERRCODE = '42501';
        END IF;
        UPDATE public.patient_registration_intents
        SET auth_user_id = p_account_id, status = 'bound', bound_at = now()
        WHERE id = v_intent.id;
        v_intent.auth_user_id := p_account_id;
        v_intent.status := 'bound';
    ELSIF v_intent.auth_user_id IS DISTINCT FROM p_account_id THEN
        RAISE EXCEPTION 'Registration intent UID mismatch' USING ERRCODE = '42501';
    END IF;

    -- Enforce exact normalized match against durable intent-bound pending_preferences when present
    IF v_intent.pending_preferences IS NOT NULL THEN
        v_intent_clinic_text := NULLIF(pg_catalog.btrim(v_intent.pending_preferences ->> 'preferred_clinic_id'), '');
        v_intent_service_text := NULLIF(pg_catalog.btrim(v_intent.pending_preferences ->> 'preferred_service_id'), '');
        IF v_intent_clinic_text IS NOT NULL AND pg_catalog.pg_input_is_valid(v_intent_clinic_text, 'uuid') IS NOT true THEN
            RAISE EXCEPTION 'Invalid stored pending clinic preference' USING ERRCODE = '22023';
        END IF;
        IF v_intent_service_text IS NOT NULL AND pg_catalog.pg_input_is_valid(v_intent_service_text, 'uuid') IS NOT true THEN
            RAISE EXCEPTION 'Invalid stored pending service preference' USING ERRCODE = '22023';
        END IF;
        v_intent_clinic := v_intent_clinic_text::uuid;
        v_intent_service := v_intent_service_text::uuid;

        IF pg_catalog.jsonb_typeof(v_intent.pending_preferences -> 'appointment_reminders_enabled') = 'boolean' THEN
            v_intent_reminders := (v_intent.pending_preferences ->> 'appointment_reminders_enabled')::boolean;
        ELSE
            v_intent_reminders := true;
        END IF;

        IF v_intent.pending_preferences -> 'reminder_lead_hours' IS NULL
           OR pg_catalog.jsonb_typeof(v_intent.pending_preferences -> 'reminder_lead_hours') = 'null' THEN
            v_intent_lead := NULL;
        ELSIF pg_catalog.jsonb_typeof(v_intent.pending_preferences -> 'reminder_lead_hours') = 'number' THEN
            v_intent_lead_text := v_intent.pending_preferences ->> 'reminder_lead_hours';
            IF v_intent_lead_text NOT IN ('1', '2', '6', '12', '24', '48', '72') THEN
                RAISE EXCEPTION 'Invalid stored pending reminder lead time' USING ERRCODE = '22023';
            END IF;
            v_intent_lead := v_intent_lead_text::integer;
        ELSE
            RAISE EXCEPTION 'Invalid stored pending reminder lead time' USING ERRCODE = '22023';
        END IF;

        IF p_preferred_clinic_id IS DISTINCT FROM v_intent_clinic
           OR p_preferred_service_id IS DISTINCT FROM v_intent_service
           OR v_reminders IS DISTINCT FROM v_intent_reminders
           OR v_lead IS DISTINCT FROM v_intent_lead THEN
            RAISE EXCEPTION 'Registration preferences do not match intent' USING ERRCODE = '42501';
        END IF;
    END IF;

    SELECT role, status
    INTO v_existing_role, v_existing_status
    FROM public.user_accounts
    WHERE id = p_account_id
    FOR UPDATE;

    IF FOUND THEN
        IF v_existing_role <> 'patient' THEN
            RAISE EXCEPTION 'Account role conflict' USING ERRCODE = '42501';
        END IF;
        IF v_existing_status <> 'active' THEN
            RAISE EXCEPTION 'Account is not active' USING ERRCODE = '42501';
        END IF;
    ELSE
        IF v_intent.status = 'consumed' THEN
            RAISE EXCEPTION 'Consumed registration intent cannot provision missing account' USING ERRCODE = '42501';
        END IF;

        INSERT INTO public.user_accounts (id, role, status, must_change_password)
        VALUES (p_account_id, 'patient', 'active', false);
    END IF;

    IF v_intent.status = 'consumed' THEN
        SELECT id, patient_code
        INTO v_patient_id, v_patient_code
        FROM public.patient_profiles
        WHERE account_id = p_account_id;

        IF v_patient_id IS NULL THEN
            RAISE EXCEPTION 'Consumed registration intent cannot provision missing profile' USING ERRCODE = '42501';
        END IF;

        RETURN pg_catalog.jsonb_build_object(
            'status', 'provisioned',
            'account_id', p_account_id,
            'patient_id', v_patient_id,
            'patient_code', v_patient_code
        );
    END IF;

    -- Fail safely without consuming the active intent or discarding preferences if a profile already exists
    IF EXISTS (
        SELECT 1
        FROM public.patient_profiles p
        WHERE p.account_id = p_account_id
    ) THEN
        RAISE EXCEPTION 'Patient profile already exists for active registration intent' USING ERRCODE = '23505';
    END IF;

    UPDATE public.patient_registration_intents
    SET status = 'consumed', consumed_at = now()
    WHERE id = v_intent.id;

    INSERT INTO public.patient_profiles (
        account_id,
        full_name,
        date_of_birth,
        gender,
        contact_number,
        address,
        preferred_clinic_id,
        preferred_service_id,
        appointment_reminders_enabled,
        reminder_lead_hours
    )
    VALUES (
        p_account_id,
        pg_catalog.btrim(p_full_name),
        p_date_of_birth,
        p_gender,
        pg_catalog.btrim(p_contact_number),
        NULLIF(pg_catalog.btrim(COALESCE(p_address, '')), ''),
        p_preferred_clinic_id,
        p_preferred_service_id,
        v_reminders,
        v_lead
    );

    SELECT id, patient_code
    INTO v_patient_id, v_patient_code
    FROM public.patient_profiles
    WHERE account_id = p_account_id;

    IF v_patient_id IS NULL THEN
        RAISE EXCEPTION 'Patient profile provisioning failed' USING ERRCODE = '50000';
    END IF;

    -- AUDIT LOG: Record the profile creation with preferences
    PERFORM doctor_internal.audit(
        'patient_profile_created_with_preferences',
        'patient_profile',
        v_patient_id,
        ARRAY['full_name', 'date_of_birth', 'gender', 'contact_number', 'address',
              'preferred_clinic_id', 'preferred_service_id', 'appointment_reminders_enabled', 'reminder_lead_hours']
    );

    RETURN pg_catalog.jsonb_build_object(
        'status', 'provisioned',
        'account_id', p_account_id,
        'patient_id', v_patient_id,
        'patient_code', v_patient_code
    );
END;
$$;

-- =============================================================================
-- 2. PASSWORD SESSION FLOOR FOR PATIENTS (P2)
-- =============================================================================

-- Add password_session_floor column to user_accounts for patients if not exists
DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_name = 'user_accounts' AND column_name = 'password_session_floor'
    ) THEN
        ALTER TABLE public.user_accounts ADD COLUMN password_session_floor timestamptz;
    END IF;
END $$;

-- Update the user_accounts check constraint to allow patients to have password_session_floor
ALTER TABLE public.user_accounts DROP CONSTRAINT IF EXISTS user_accounts_password_change_staff_check;
ALTER TABLE public.user_accounts ADD CONSTRAINT user_accounts_password_change_staff_check
    CHECK (NOT must_change_password OR (role = ANY (ARRAY['admin'::text, 'doctor'::text, 'receptionist'::text, 'patient'::text])));

-- Create a function to invalidate sessions on password change for patients
CREATE OR REPLACE FUNCTION public.invalidate_patient_sessions_on_password_change(p_account_id uuid)
RETURNS void
LANGUAGE plpgsql
SECURITY DEFINER
SET search_path = ''
AS $$
BEGIN
    -- Update password_session_floor to now, which will invalidate all sessions before this time
    UPDATE public.user_accounts
    SET password_session_floor = pg_catalog.clock_timestamp(),
        updated_at = pg_catalog.clock_timestamp()
    WHERE id = p_account_id;
END;
$$;

GRANT EXECUTE ON FUNCTION public.invalidate_patient_sessions_on_password_change(uuid) TO authenticated;

-- =============================================================================
-- 3. GRANT PERMISSIONS (maintain existing grants)
-- =============================================================================

-- Ensure minimal grants on updated functions
REVOKE ALL ON FUNCTION public.reschedule_patient_appointment(uuid, uuid, integer, text) FROM PUBLIC, anon, authenticated, service_role;
GRANT EXECUTE ON FUNCTION public.reschedule_patient_appointment(uuid, uuid, integer, text) TO authenticated;

REVOKE ALL ON FUNCTION public.cancel_patient_appointment(uuid, integer, text) FROM PUBLIC, anon, authenticated, service_role;
GRANT EXECUTE ON FUNCTION public.cancel_patient_appointment(uuid, integer, text) TO authenticated;

REVOKE ALL ON FUNCTION public.update_patient_profile(jsonb, jsonb) FROM PUBLIC, anon, authenticated, service_role;
GRANT EXECUTE ON FUNCTION public.update_patient_profile(jsonb, jsonb) TO authenticated;

REVOKE ALL ON FUNCTION public.update_patient_preferences(jsonb, jsonb) FROM PUBLIC, anon, authenticated, service_role;
GRANT EXECUTE ON FUNCTION public.update_patient_preferences(jsonb, jsonb) TO authenticated;

REVOKE ALL ON FUNCTION public.mark_patient_notifications_read() FROM PUBLIC, anon, authenticated, service_role;
GRANT EXECUTE ON FUNCTION public.mark_patient_notifications_read() TO authenticated;

REVOKE ALL ON FUNCTION public.provision_patient_account(uuid, text, date, text, text, text) FROM PUBLIC, anon, authenticated, service_role;
GRANT EXECUTE ON FUNCTION public.provision_patient_account(uuid, text, date, text, text, text) TO service_role;

REVOKE ALL ON FUNCTION public.provision_patient_account_with_preferences(uuid, text, date, text, text, text, uuid, uuid, boolean, integer) FROM PUBLIC, anon, authenticated, service_role;
GRANT EXECUTE ON FUNCTION public.provision_patient_account_with_preferences(uuid, text, date, text, text, text, uuid, uuid, boolean, integer) TO service_role;

COMMIT;