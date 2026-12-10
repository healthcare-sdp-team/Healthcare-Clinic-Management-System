-- Proposal only. This subset is for existing Patient accounts and omits registration provisioning.
BEGIN;

-- 1. Extend canonical public.patient_profiles with optional appointment preferences
ALTER TABLE public.patient_profiles
    ADD COLUMN IF NOT EXISTS preferred_clinic_id uuid NULL REFERENCES public.clinics(id) ON DELETE SET NULL,
    ADD COLUMN IF NOT EXISTS preferred_service_id uuid NULL REFERENCES public.healthcare_services(id) ON DELETE SET NULL,
    ADD COLUMN IF NOT EXISTS appointment_reminders_enabled boolean NOT NULL DEFAULT true,
    ADD COLUMN IF NOT EXISTS reminder_lead_hours integer DEFAULT 24;

ALTER TABLE public.patient_profiles
    DROP CONSTRAINT IF EXISTS patient_profiles_reminder_lead_hours_check,
    ADD CONSTRAINT patient_profiles_reminder_lead_hours_check
        CHECK (reminder_lead_hours IS NULL OR reminder_lead_hours IN (1, 2, 6, 12, 24, 48, 72));

ALTER TABLE public.patient_profiles
    DROP CONSTRAINT IF EXISTS patient_profiles_reminder_enabled_lead_check,
    ADD CONSTRAINT patient_profiles_reminder_enabled_lead_check
        CHECK (
            (appointment_reminders_enabled = true AND reminder_lead_hours IS NOT NULL)
            OR (appointment_reminders_enabled = false AND reminder_lead_hours IS NULL)
        );

-- 3. Narrowly scoped eligible preference catalog RPC (reuses canonical doctor_internal eligibility helpers)
CREATE OR REPLACE FUNCTION public.list_eligible_preference_options()
RETURNS jsonb
LANGUAGE plpgsql
STABLE
SECURITY DEFINER
SET search_path = ''
AS $$
DECLARE
    v_caller_role text;
    v_uid uuid := auth.uid();
    v_clinics jsonb := '[]'::jsonb;
    v_services jsonb := '[]'::jsonb;
BEGIN
    v_caller_role := COALESCE(
        NULLIF(pg_catalog.current_setting('request.jwt.claim.role', true), ''),
        NULLIF((NULLIF(pg_catalog.current_setting('request.jwt.claims', true), '')::jsonb ->> 'role'), '')
    );

    IF v_caller_role = 'service_role' THEN
        NULL;
    ELSIF v_uid IS NOT NULL
        AND v_caller_role = 'authenticated'
        AND doctor_internal.role() = 'patient'
        AND EXISTS (
            SELECT 1
            FROM public.user_accounts ua
            WHERE ua.id = v_uid
              AND ua.role = 'patient'
              AND ua.status = 'active'
              AND ua.must_change_password = false
        )
        AND public.has_application_access() = true
    THEN
        NULL;
    ELSE
        RAISE EXCEPTION 'Access denied' USING ERRCODE = '42501';
    END IF;

    SELECT COALESCE(pg_catalog.jsonb_agg(pg_catalog.jsonb_build_object('id', c_row.id, 'name', c_row.name)), '[]'::jsonb)
    INTO v_clinics
    FROM (
        SELECT DISTINCT c.id, c.name
        FROM public.clinics c
        JOIN public.clinic_services cs ON cs.clinic_id = c.id
        JOIN public.doctor_clinic_assignments a ON a.clinic_service_id = cs.id
        JOIN public.doctor_profiles d ON d.id = a.doctor_id
        WHERE doctor_internal.is_directory_doctor(d)
          AND doctor_internal.eligible_service(d.id, c.id, cs.id)
        ORDER BY c.name ASC, c.id ASC
    ) AS c_row;

    SELECT COALESCE(pg_catalog.jsonb_agg(pg_catalog.jsonb_build_object('id', s_row.id, 'name', s_row.name)), '[]'::jsonb)
    INTO v_services
    FROM (
        SELECT DISTINCT s.id, s.name
        FROM public.healthcare_services s
        JOIN public.clinic_services cs ON cs.service_id = s.id
        JOIN public.clinics c ON c.id = cs.clinic_id
        JOIN public.doctor_clinic_assignments a ON a.clinic_service_id = cs.id
        JOIN public.doctor_profiles d ON d.id = a.doctor_id
        WHERE doctor_internal.is_directory_doctor(d)
          AND doctor_internal.eligible_service(d.id, c.id, cs.id)
        ORDER BY s.name ASC, s.id ASC
    ) AS s_row;

    RETURN pg_catalog.jsonb_build_object(
        'clinics', v_clinics,
        'services', v_services
    );
END;
$$;

ALTER FUNCTION public.list_eligible_preference_options() OWNER TO postgres;
REVOKE ALL ON FUNCTION public.list_eligible_preference_options() FROM PUBLIC, anon, authenticated, service_role;
GRANT EXECUTE ON FUNCTION public.list_eligible_preference_options() TO authenticated;

-- 4. Dedicated Patient preference update RPC with optimistic concurrency & strict invariant checks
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
            WHEN 'appointment_reminders_enabled' THEN
                IF pg_catalog.jsonb_typeof(value) <> 'boolean' THEN
                    RAISE EXCEPTION 'Invalid reminder flag' USING ERRCODE = '22023', DETAIL = field;
                END IF;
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

    RETURN pg_catalog.jsonb_build_object('status', 'updated');
END;
$$;

ALTER FUNCTION public.update_patient_preferences(jsonb, jsonb) OWNER TO postgres;
REVOKE ALL ON FUNCTION public.update_patient_preferences(jsonb, jsonb) FROM PUBLIC, anon, authenticated, service_role;
GRANT EXECUTE ON FUNCTION public.update_patient_preferences(jsonb, jsonb) TO authenticated;

COMMIT;
