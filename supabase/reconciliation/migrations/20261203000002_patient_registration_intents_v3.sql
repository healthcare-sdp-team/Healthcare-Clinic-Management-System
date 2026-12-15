-- Proposed M09C.1J.2 Revised Migration (V2): Initiated-First Trusted Registration Intent & UID Binding
-- Preserves baseline 20261202000000_provision_patient_account.sql (6EEC9C14ABD659E5A33ED674F9B6E64F0A311A1C9C4193731FBE8CAF88463CB4)
-- Preserves V1 proposal 20261203000000_patient_registration_intents.sql (87C5983237E0AA113E167A4DFA7EAEDA0516FB66FADCC38B97D3DEFB9DD32948)
-- Status: PROPOSED / NOT EXECUTED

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

DROP FUNCTION IF EXISTS public.provision_patient_account(uuid, text, date, text, text, text);

CREATE FUNCTION public.provision_patient_account(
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

    RETURN jsonb_build_object(
        'status', 'provisioned',
        'account_id', p_account_id,
        'patient_id', v_patient_id,
        'patient_code', v_patient_code
    );
END;
$function$;

REVOKE ALL ON FUNCTION public.provision_patient_account(uuid, text, date, text, text, text) FROM PUBLIC, anon, authenticated;
GRANT EXECUTE ON FUNCTION public.provision_patient_account(uuid, text, date, text, text, text) TO service_role;

COMMIT;
