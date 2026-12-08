-- M10 review draft. Requires the deployed 20261216000000 Patient preferences.
-- Intent table and grants are from 20261203000002, pending preferences are
-- from 20261204000000, and both audit-corrected RPC bodies are from 20261212000000.
BEGIN;

CREATE TABLE IF NOT EXISTS public.patient_registration_intents (
    id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    auth_user_id uuid UNIQUE REFERENCES auth.users(id) ON DELETE CASCADE,
    email_normalized text NOT NULL CHECK (btrim(email_normalized) <> '' AND email_normalized = lower(btrim(email_normalized))),
    status text NOT NULL DEFAULT 'initiated' CHECK (status IN ('initiated', 'bound', 'consumed', 'expired', 'revoked')),
    created_at timestamptz NOT NULL DEFAULT now(),
    expires_at timestamptz NOT NULL DEFAULT (now() + interval '24 hours'),
    bound_at timestamptz,
    consumed_at timestamptz,
    revoked_at timestamptz,
    CHECK (expires_at > created_at),
    CHECK (status <> 'initiated' OR auth_user_id IS NULL),
    CHECK (status NOT IN ('bound', 'consumed') OR auth_user_id IS NOT NULL),
    CHECK ((status = 'consumed') = (consumed_at IS NOT NULL)),
    CHECK ((status = 'revoked') = (revoked_at IS NOT NULL))
);

-- Enforce at most one active (initiated/bound) intent per normalized email
CREATE UNIQUE INDEX IF NOT EXISTS patient_reg_intents_one_active_email_idx
    ON public.patient_registration_intents (email_normalized)
    WHERE status IN ('initiated', 'bound');

CREATE INDEX IF NOT EXISTS patient_reg_intents_email_created_idx
    ON public.patient_registration_intents (email_normalized, created_at DESC);

ALTER TABLE public.patient_registration_intents ENABLE ROW LEVEL SECURITY;
REVOKE ALL ON TABLE public.patient_registration_intents FROM PUBLIC, anon, authenticated, service_role;
GRANT SELECT, INSERT, UPDATE ON TABLE public.patient_registration_intents TO service_role;

-- 2. Extend public.patient_registration_intents for durable, intent-bound non-secret preference storage
ALTER TABLE public.patient_registration_intents
    ADD COLUMN IF NOT EXISTS pending_preferences jsonb NULL;

ALTER TABLE public.patient_registration_intents
    DROP CONSTRAINT IF EXISTS patient_reg_intents_pending_preferences_object_check,
    ADD CONSTRAINT patient_reg_intents_pending_preferences_object_check
        CHECK (pending_preferences IS NULL OR pg_catalog.jsonb_typeof(pending_preferences) = 'object');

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

    -- 1. Verify Auth identity exists, is not deleted, has an Auth confirmation timestamp, and carries creation-time intent proof
    SELECT email, email_confirmed_at, raw_app_meta_data
    INTO v_auth_email, v_email_confirmed_at, v_app_meta
    FROM auth.users
    WHERE id = p_account_id
      AND deleted_at IS NULL;

    IF NOT FOUND THEN
        RAISE EXCEPTION 'Auth user does not exist' USING ERRCODE = '22023';
    END IF;

    IF v_email_confirmed_at IS NULL THEN
        RAISE EXCEPTION 'Auth identity is not confirmed' USING ERRCODE = '42501';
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
        RAISE EXCEPTION 'Registration intent has expired' USING ERRCODE = '42501';
    END IF;

    IF v_auth_email IS NULL OR pg_catalog.lower(pg_catalog.btrim(v_auth_email)) IS DISTINCT FROM v_intent.email_normalized THEN
        RAISE EXCEPTION 'Registration intent email mismatch' USING ERRCODE = '42501';
    END IF;

    -- Match the legacy default payload against stored preferences through the same validator.
    IF v_intent.pending_preferences IS NOT NULL THEN
        RETURN public.provision_patient_account_with_preferences(
            p_account_id, p_full_name, p_date_of_birth, p_gender, p_contact_number, p_address,
            NULL, NULL, true, 24
        );
    END IF;

    -- Bind the initiated intent using the verified Auth user's creation-time metadata.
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
        address
    )
    VALUES (
        p_account_id,
        btrim(p_full_name),
        p_date_of_birth,
        p_gender,
        btrim(p_contact_number),
        NULLIF(btrim(COALESCE(p_address, '')), '')
    );

    SELECT id, patient_code
    INTO v_patient_id, v_patient_code
    FROM public.patient_profiles
    WHERE account_id = p_account_id;

    IF v_patient_id IS NULL THEN
        RAISE EXCEPTION 'Patient profile provisioning failed' USING ERRCODE = '50000';
    END IF;

    INSERT INTO public.audit_logs (actor_id, action, entity_type, entity_id, changed_fields)
    VALUES (v_intent.auth_user_id, 'patient_profile_created', 'patient_profile', v_patient_id,
            ARRAY['full_name', 'date_of_birth', 'gender', 'contact_number', 'address']);

    RETURN jsonb_build_object(
        'status', 'provisioned',
        'account_id', p_account_id,
        'patient_id', v_patient_id,
        'patient_code', v_patient_code
    );
END;
$function$;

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

    SELECT email, email_confirmed_at, raw_app_meta_data
    INTO v_auth_email, v_email_confirmed_at, v_app_meta
    FROM auth.users
    WHERE id = p_account_id
      AND deleted_at IS NULL;

    IF NOT FOUND THEN
        RAISE EXCEPTION 'Auth user does not exist' USING ERRCODE = '22023';
    END IF;

    IF v_email_confirmed_at IS NULL THEN
        RAISE EXCEPTION 'Auth identity is not confirmed' USING ERRCODE = '42501';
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

    INSERT INTO public.audit_logs (actor_id, action, entity_type, entity_id, changed_fields)
    VALUES (v_intent.auth_user_id, 'patient_profile_created_with_preferences', 'patient_profile', v_patient_id,
            ARRAY['full_name', 'date_of_birth', 'gender', 'contact_number', 'address',
                  'preferred_clinic_id', 'preferred_service_id', 'appointment_reminders_enabled', 'reminder_lead_hours']);

    RETURN pg_catalog.jsonb_build_object(
        'status', 'provisioned',
        'account_id', p_account_id,
        'patient_id', v_patient_id,
        'patient_code', v_patient_code
    );
END;
$$;

ALTER FUNCTION public.provision_patient_account(uuid, text, date, text, text, text) OWNER TO postgres;
ALTER FUNCTION public.provision_patient_account_with_preferences(uuid, text, date, text, text, text, uuid, uuid, boolean, integer) OWNER TO postgres;
REVOKE ALL ON FUNCTION public.provision_patient_account(uuid, text, date, text, text, text) FROM PUBLIC, anon, authenticated, service_role;
REVOKE ALL ON FUNCTION public.provision_patient_account_with_preferences(uuid, text, date, text, text, text, uuid, uuid, boolean, integer) FROM PUBLIC, anon, authenticated, service_role;
GRANT EXECUTE ON FUNCTION public.provision_patient_account(uuid, text, date, text, text, text) TO service_role;
GRANT EXECUTE ON FUNCTION public.provision_patient_account_with_preferences(uuid, text, date, text, text, text, uuid, uuid, boolean, integer) TO service_role;
GRANT EXECUTE ON FUNCTION public.list_eligible_preference_options() TO service_role;

COMMIT;
