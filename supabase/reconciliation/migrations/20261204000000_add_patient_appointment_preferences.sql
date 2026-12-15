-- M18.2 Patient Appointment Preferences (Additive, Non-Destructive)
-- Target: public.patient_profiles & public.patient_registration_intents
-- Preserves existing 6-arg public.provision_patient_account and 4-field public.update_patient_profile contracts.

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

-- 2. Extend public.patient_registration_intents for durable, intent-bound non-secret preference storage
ALTER TABLE public.patient_registration_intents
    ADD COLUMN IF NOT EXISTS pending_preferences jsonb NULL;

ALTER TABLE public.patient_registration_intents
    DROP CONSTRAINT IF EXISTS patient_reg_intents_pending_preferences_object_check,
    ADD CONSTRAINT patient_reg_intents_pending_preferences_object_check
        CHECK (pending_preferences IS NULL OR pg_catalog.jsonb_typeof(pending_preferences) = 'object');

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
GRANT EXECUTE ON FUNCTION public.list_eligible_preference_options() TO authenticated, service_role;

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

-- 5. Uniquely named preference-aware provisioning RPC (zero overload on existing 6-arg provision_patient_account)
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

    RETURN pg_catalog.jsonb_build_object(
        'status', 'provisioned',
        'account_id', p_account_id,
        'patient_id', v_patient_id,
        'patient_code', v_patient_code
    );
END;
$$;

ALTER FUNCTION public.provision_patient_account_with_preferences(uuid, text, date, text, text, text, uuid, uuid, boolean, integer) OWNER TO postgres;
REVOKE ALL ON FUNCTION public.provision_patient_account_with_preferences(uuid, text, date, text, text, text, uuid, uuid, boolean, integer) FROM PUBLIC, anon, authenticated;
GRANT EXECUTE ON FUNCTION public.provision_patient_account_with_preferences(uuid, text, date, text, text, text, uuid, uuid, boolean, integer) TO service_role;

COMMIT;
