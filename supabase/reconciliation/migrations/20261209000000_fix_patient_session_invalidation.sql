-- M23.4-R: Fix Patient Session Invalidation Security Vulnerability
-- Removes insecure publicly-executable function and integrates with trusted password-change mechanism

BEGIN;

-- =============================================================================
-- 1. DROP INSECURE FUNCTION
-- =============================================================================

-- The function invalidate_patient_sessions_on_password_change(uuid) was created in
-- 20261208000000_patient_security_corrections.sql with the following security defects:
-- - SECURITY DEFINER with no authorization checks
-- - EXECUTE granted to PUBLIC, anon, authenticated, service_role
-- - Accepts caller-supplied p_account_id with no ownership verification
-- - Allows any authenticated user to invalidate ANY user's sessions

REVOKE ALL ON FUNCTION public.invalidate_patient_sessions_on_password_change(uuid) FROM PUBLIC, anon, authenticated, service_role;
DROP FUNCTION IF EXISTS public.invalidate_patient_sessions_on_password_change(uuid);

-- =============================================================================
-- 2. EXTEND TRUSTED PASSWORD CHANGE FUNCTION TO SUPPORT PATIENTS
-- =============================================================================

-- The existing complete_first_login_password_change function (from 20261124000001)
-- is the trusted mechanism for completing password changes. It:
-- - Is SECURITY DEFINER but only EXECUTE granted to service_role
-- - Verifies the replacement session belongs to the account
-- - Only processes accounts with must_change_password = true
-- - Sets password_session_floor to the new session's created_at
--
-- We extend it to also handle 'patient' role, following the exact same secure pattern.

CREATE OR REPLACE FUNCTION public.complete_first_login_password_change(
    account_id uuid,
    expected_role text,
    replacement_session_id uuid
)
RETURNS boolean
LANGUAGE sql
VOLATILE
SECURITY DEFINER
SET search_path = ''
AS $$
    WITH completed AS (
        UPDATE public.user_accounts AS account
        SET must_change_password = false,
            password_session_floor = session.created_at,
            updated_at = pg_catalog.clock_timestamp()
        FROM auth.sessions AS session
        WHERE account.id = account_id
          AND account.role = expected_role
          AND account.status = 'active'
          AND account.role IN ('admin', 'doctor', 'receptionist', 'patient')
          AND account.must_change_password
          AND session.id = replacement_session_id
          AND session.user_id = account.id
          AND session.created_at IS NOT NULL
        RETURNING account.id
    )
    SELECT EXISTS (SELECT 1 FROM completed);
$$;

-- Grant remains service_role only (trusted backend after Auth password update)
REVOKE ALL ON FUNCTION public.complete_first_login_password_change(uuid, text, uuid) FROM PUBLIC, anon, authenticated, service_role;
GRANT EXECUTE ON FUNCTION public.complete_first_login_password_change(uuid, text, uuid) TO service_role;

-- =============================================================================
-- 3. ENSURE has_application_access() WORKS FOR PATIENTS
-- =============================================================================

-- The has_application_access() function (from 20261124000001) already checks
-- password_session_floor against the current session. Since we added 'patient'
-- to the user_accounts_password_change_staff_check constraint in the previous
-- migration, patients with password_session_floor will have their sessions
-- validated correctly by this function.
--
-- No changes needed - the function works for all roles with password_session_floor.

-- Verify the function exists and works for patients
-- (This is a no-op verification, the function was created in 20261124000001)

COMMIT;