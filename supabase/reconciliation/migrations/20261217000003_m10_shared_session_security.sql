-- Review only. Preserve the existing owner and ACL with CREATE OR REPLACE.
BEGIN;
CREATE OR REPLACE FUNCTION public.has_application_access()
RETURNS boolean
LANGUAGE sql
STABLE SECURITY DEFINER
SET search_path = ''
AS $function$
    SELECT EXISTS (
        SELECT 1
        FROM public.user_accounts AS account
        JOIN auth.sessions AS session ON session.user_id = account.id
        WHERE account.id = (SELECT auth.uid())
          AND account.status = 'active'
          AND NOT account.must_change_password
          AND session.id = CASE
              WHEN pg_catalog.pg_input_is_valid((SELECT auth.jwt() ->> 'session_id'), 'uuid')
              THEN (SELECT auth.jwt() ->> 'session_id')::uuid
          END
          AND (session.not_after IS NULL OR session.not_after > pg_catalog.statement_timestamp())
          AND (account.password_session_floor IS NULL OR session.created_at >= account.password_session_floor)
    );
$function$;
COMMIT;
