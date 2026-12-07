# Approval A · Shared session revocation

**Target** · healthcare-development (`xkpikqcytpfjezzgaxgf`). Review only. Auth and database owners must approve this shared change across all four application roles, then separately authorize the exact migration, deployment and rollback. M10.1 acceptance grants none of those approvals.

## Existing deployed definition

The read-only catalog inspection returned the following definition. It originates in `20261124000001_enable_staff_first_login_password_change.sql`, commit `169331988b5bd58ec54d5c1894b6892da9c101c7`. Execution is granted to `authenticated` and the owner, with no application grant to anonymous or service roles.

```sql
CREATE OR REPLACE FUNCTION public.has_application_access()
 RETURNS boolean
 LANGUAGE sql
 STABLE SECURITY DEFINER
 SET search_path TO ''
AS $function$
    select exists (
        select 1 from public.user_accounts as account
        where account.id = (select auth.uid()) and account.status = 'active'
          and not account.must_change_password
          and (account.password_session_floor is null or exists (
              select 1 from auth.sessions as session
              where session.user_id = account.id
                and session.id::text = (select auth.jwt() ->> 'session_id')
                and session.created_at >= account.password_session_floor
          ))
    );
$function$;
```

## Proposed definition

```sql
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
```

| SQL change | Existing check | Proposed check |
|---|---|---|
| Session existence | A null floor bypasses the session lookup. | An owned session row is required for every application account. |
| Session ID | Text comparison inside the floor lookup. | Guarded UUID comparison against the indexed session ID. Missing and malformed IDs fail closed. |
| Server-side expiry | No `not_after` predicate. | A session is live only if `not_after` is null or in the future. |
| Password floor | Where present, session creation must meet the floor. | Same inclusive comparison, applied after verifying a live session. |
| JWT and role | The gateway verifies token signature and expiry. Callers enforce application role and ownership. | Same division of responsibility. This helper does not authorize cross-role access. |

## Evidence and role impact

In disposable Supabase, the deployed body and proposed body were compared under authenticated synthetic Patient claims. The proposed body ran as a temporary function, leaving the original object untouched. Both accepted a live session. The existing helper accepted expired and deleted sessions with the same claims, and the proposed helper denied both. The proposed helper also denied malformed session IDs, inactive accounts and sessions older than the password floor, and accepted a live session at the floor. Everything rolled back. This does not establish full released-gateway or four-role compatibility.

| Role | Impact to verify |
|---|---|
| Patient | Normal login and refresh retain access with a live session. Expired or revoked tokens with otherwise valid claims lose access through the shared helper, including profile, appointment, notification and support policies and published clinical projections that use it. |
| Doctor | Directory management, calendar, appointment and clinical workflows retain access with a live eligible session. Check first-login restriction and the post-password-change replacement session. |
| Administrator | Normal account-management and support workflows retain access. Check signed-in role navigation, restricted first login and replacement-session access. |
| Receptionist | Role-specific routes and authorized appointment workflows retain access with a live session. Exercise the deployed Receptionist surface with the role owner. |

The helper remains role-neutral and authenticated-only. Server-only provisioning and staff password-completion functions retain their own authorization contracts. Validate that any trusted server function calling this helper on behalf of a user supplies the user's real session context. Staff first-login must still allow the restricted account projection and password change through its separate flow. Do not add an exception for ordinary Auth JWTs without a session ID.

## Deployment and rollback

1. Have Auth, database and all four application role owners approve compatibility. Check assumptions about Auth session issuance and expiry, current function owner and ACL, callers and the expected token claims. Confirm `pg_input_is_valid` and the indexed UUID session ID exist.
2. Validate the versioned, single-object migration in disposable Supabase through the gateway using signed expired JWTs, valid unexpired JWTs after logout and session expiry, invalid and missing session IDs, foreign sessions, inactive accounts, wrong-role RPC calls, valid role sessions and the service-only first-login and provisioning workflows.
3. After separate hosted deployment approval, dry-run only that reviewed migration via the Supabase CLI against the named reference. Apply the replacement in a transaction, preserving signature, owner, empty search path, volatility and authenticated-only grants. Verify ledger, function definition, privileges and authorized smoke checks. Use synthetic hosted accounts only with separate approval.
4. Roll back the transaction if validation fails before commit. After commit, a separately authorized rollback migration restores the exact existing definition above and its captured owner and grants in one transaction. This restores the previous revocation defect, so record that explicitly in the rollback decision and recheck each role afterward.
