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

## M10.2 signed gateway verification matrix

The [versioned review SQL](20261217000000_m10_shared_session_security_proposal.sql) contains only the replacement in a transaction. CREATE OR REPLACE retains the owning role and ACL for the existing signature. Before applying, compare the target definition, owner and ACL with the approved baseline.

Repository callers include own-account RLS, shared Doctor/profile/availability policies, combined account access, Patient read bundles, preferences, the directory, appointment rescheduling/cancellation and support. Some Patient RPCs already independently require a live owned session. The central change matters for callers relying solely on the helper and for trusted calls that previously depended on a null floor bypass. Exercise the restricted first-login account projection and server-side password completion with their existing authorization paths.

Run these checks against a disposable gateway using real Auth-issued synthetic sessions and approved gateway fixtures. All signed cases remain pending. The earlier SQL predicate comparison is separate evidence.

| Case | Expected result |
|---|---|
| Valid Patient | Own Patient route and read RPC succeed. |
| Valid Doctor | Authorized Doctor workflow succeeds. |
| Valid Administrator | Authorized Administrator workflow succeeds. |
| Valid Receptionist | Authorized Receptionist workflow succeeds. |
| Expired JWT | Gateway rejects the JWT. |
| Unexpired JWT, expired session | Protected application access denied. |
| Unexpired JWT, deleted session | Protected application access denied after logout. |
| Missing session ID | Protected application access denied. |
| Malformed session ID | Protected application access denied without a UUID cast error. |
| Foreign session ID | Protected application access denied. |
| Inactive account | Protected application access denied. |
| Wrong-role RPC | RPC denies the otherwise eligible signed session. |
| Password-session floor | Earlier session denied. Live session at and after the floor allowed. |
| Staff first login | Regular access denied. Restricted account projection and password completion available. |
| Staff password-change replacement | Prior session denied. Eligible replacement session succeeds. |
| Service-role provisioning | Dedicated provisioning proceeds through its server authorization path. |

Auth, database and four role owners must approve the disposable shared replacement, cross-role acceptance and final deployment. The actual helper was left untouched.

The M10.2 read-only hosted catalog confirmed owner postgres and EXECUTE ACL entries for postgres and authenticated. The function body MD5 was 5f1fd74b3df15328690a6cb13b12afb7.

## M10.4 signed gateway results

Team approval covered disposable replacement and verification only. The SHA-256 of 20261217000000_m10_shared_session_security_proposal.sql is 2FD3F8CB7F6C49846B2293053B7706E1FDFD23206A1E18B24875EF45D70C7500. The disposable baseline was postgres-owned with the authenticated EXECUTE grant and three direct catalog dependents. Replacement preserved the owner, grants, STABLE, SECURITY DEFINER and empty search path. Both transaction rollback and an explicit reinstallation restored the original definition. Hosted Auth was untouched.

| ID | Role and scenario | Expected | Actual | Result |
|---|---|---|---|---|
| SEC-TC01 | Patient, valid signed session | Access | HTTP 200, true | PASS |
| SEC-TC02 | Doctor, valid signed session | Access | HTTP 200, true | PASS |
| SEC-TC03 | Administrator, valid signed session | Access | HTTP 200, true | PASS |
| SEC-TC04 | Receptionist, valid signed session | Access | HTTP 200, true | PASS |
| SEC-TC05 | Expired JWT | Gateway denial | HTTP 401 (`PGRST303: JWT expired`) on `has_application_access`, `user_accounts`, `patient_profiles` GET/PATCH | PASS |
| SEC-TC06 | Patient, expired server-side session | Protected access denied | HTTP 200, false | PASS |
| SEC-TC07 | Patient, deleted server-side session | Protected access denied | HTTP 200, false | PASS |
| SEC-TC08 | Missing session identifier | Protected access denied | Gateway HTTP 200; helper `false`, `patient_profiles` `[]`, PATCH HTTP 403 (`42501`) | PASS |
| SEC-TC09 | Malformed session identifier | Protected access denied | Gateway HTTP 200; helper `false` (no UUID cast SQL error), `patient_profiles` `[]`, PATCH HTTP 403 | PASS |
| SEC-TC10 | Foreign session identifier | Protected access denied | Gateway HTTP 200; helper `false`, `patient_profiles` `[]`, PATCH HTTP 403 | PASS |
| SEC-TC11 | Patient, inactive account | Protected access denied | HTTP 200, false | PASS |
| SEC-TC12 | Doctor, Patient directory RPC | Wrong role denied | HTTP 403 | PASS |
| SEC-TC13 | Patient, password-session floor | Equality allowed and older denied | HTTP 200, true at equality and false below the floor | PASS |
| SEC-TC14 | Doctor and Administrator first login | Restricted account and password completion work | Restricted account projection returned the password-change requirement. Helper HTTP 200, false. Password completion succeeded for both. | PASS |
| SEC-TC15 | Doctor and Administrator replacement session | Eligible replacement works and prior session is denied | Helper accepted the replacement and denied the old session for both roles. | PASS |
| SEC-TC16 | Service-role Patient provisioning | Approved server path works under replacement | Successful gateway provisioning and consumed intent | PASS |

The four role checks were real GoTrue-issued sessions through the disposable REST gateway. They establish shared-helper compatibility for valid sessions. Dashboard and full role workflow compatibility remain unverified. The older SQL predicate comparison provides the recorded before-change evidence, distinct from the new signed corrected-function results. Hosted deployment readiness remains open.

## M10.5 final security verification and hosted candidate

All 16 signed gateway cases (`SEC-TC01`–`SEC-TC16`) now PASS in the disposable Supabase gateway (`http://127.0.0.1:55321`). For `SEC-TC05`, the expired HS256 JWT was rejected at the PostgREST gateway boundary (`HTTP 401`, `PGRST303: JWT expired`). For `SEC-TC08`, `SEC-TC09` and `SEC-TC10`, the gateway accepted the valid JWT (`HTTP 200`) and the proposed `public.has_application_access()` returned `false` with zero `patient_profiles` rows returned (`[]`) and `HTTP 403` on mutation, with no UUID cast exceptions on malformed input.

### Four-role compatibility verification (disposable gateway)

| Role | Workflows verified under proposed helper | Result |
|---|---|---|
| Patient | `has_application_access` (`true`), `get_patient_dashboard_bundle`, `get_patient_appointments_bundle`, `get_patient_notifications_bundle`, `list_patient_consultations`, `get_patient_support_requests`, own `patient_profiles` | PASS (all HTTP 200) |
| Doctor | `has_application_access` (`true`), `list_doctor_appointments`, `list_doctor_consultations`; first-login `must_change_password = true` returns `has_application_access = false` while own `user_accounts` restricted read succeeds (`HTTP 200`) | PASS |
| Administrator | `has_application_access` (`true`), `admin_monitor_users`, `admin_monitor_appointments`, `admin_monitor_services` (`HTTP 200`). `admin_support_*` RPCs are absent in this disposable schema | PASS (monitoring); NOT IMPLEMENTED (disposable support inbox) |
| Receptionist | `has_application_access` (`true`), own `user_accounts` (`HTTP 200`), cross-role `patient_profiles` denied (`[]`). `public/receptionist/index.php` delegates to `role-destination.php` with no Receptionist appointment/check-in RPCs | PASS (auth/landing); NOT IMPLEMENTED (appointment/check-in) |

### Disposable helper restoration

After verification, the exact original `public.has_application_access()` definition was restored in `supabase_db_clinic-patient-012-iso` and verified: owner `postgres`, ACL `{postgres=X/postgres,authenticated=X/postgres}`, `pg_get_functiondef` MD5 `00905c9d2608f7664707e15a39d847bf`.

### Hosted deployment candidate and procedure

- **Candidate file** (held outside `supabase/migrations/` until hosted approval): [20261217000000_m10_shared_session_security_proposal.sql](20261217000000_m10_shared_session_security_proposal.sql)
- **SHA-256**: `2FD3F8CB7F6C49846B2293053B7706E1FDFD23206A1E18B24875EF45D70C7500`
- **Hosted preflight baseline**: `healthcare-development` (`xkpikqcytpfjezzgaxgf`) confirmed `public.has_application_access()` `prosrc` MD5 `5f1fd74b3df15328690a6cb13b12afb7`, ACL `{postgres=X/postgres,authenticated=X/postgres}`.
- **Affected callers**: `user_accounts` / `patient_profiles` / `doctor_profiles` / appointment / consultation / notification / support RLS policies, `list_patient_services_and_availability()`, `reschedule_patient_appointment()`, `update_patient_profile()`, `update_patient_preferences()`, `doctor_internal.role()`, `owns_patient()`, and `admin_monitor_*` callers.
- **Deployment prerequisites**: Auth, database, Patient, Doctor, Administrator and Receptionist owner approval of the shared replacement and explicit hosted deployment authorization.
- **Deployment procedure**: Copy the checksum-verified file into `supabase/migrations/`, run `npx.cmd supabase@3.4.0 db push --dry-run --remote=xkpikqcytpfjezzgaxgf` to confirm only `20261217000000` is pending, apply on explicit approval, and verify ledger, owner (`postgres`), ACL (`{postgres=X/postgres,authenticated=X/postgres}`), and authorized smoke checks.
- **Rollback procedure**: Apply a separately approved transactional migration executing `CREATE OR REPLACE FUNCTION public.has_application_access()` with the exact `20261124000001` body (`5f1fd74b3df15328690a6cb13b12afb7`), preserving `postgres` owner and `authenticated`-only EXECUTE.
- **Remaining limitations**: Hosted deployment is NOT yet approved; the shared session-revocation defect remains active on `healthcare-development` until Package A is deployed.

## M10.6 forward-only deployment candidate

[20261217000003_m10_shared_session_security.sql](20261217000003_m10_shared_session_security.sql) is byte-identical to the reviewed 20261217000000 proposal. SHA-256 is 2FD3F8CB7F6C49846B2293053B7706E1FDFD23206A1E18B24875EF45D70C7500. The current hosted ledger ends at 20261217000001. The hosted helper remains postgres-owned with EXECUTE for postgres and authenticated and body MD5 5f1fd74b3df15328690a6cb13b12afb7. The disposable definition MD5 is still 00905c9d2608f7664707e15a39d847bf, matching the M10.5 restoration. The 16 signed cases are reused.

Hosted Administrator support overview, detail, reply and status RPCs exist. Disposable workflow coverage for them was unavailable. Receptionist check-in and appointment producer coverage remains unavailable. Preserve the Doctor and Administrator password-change workflow and service-role provisioning evidence above. Role owners should confirm any remaining hosted-only caller compatibility and authorize the exact migration before applying. No other package is a SQL prerequisite. The hosted deployment remains BLOCKED — APPROVAL REQUIRED.

Once authorized, recheck the ledger, hosted helper definition, owner and grants. Stage only this candidate plus matching historical ledger entries in an isolated CLI scope. Run db push with --remote=xkpikqcytpfjezzgaxgf --skip-vault --dry-run and require exactly this filename. Apply the same scope with --yes. Verify the new ledger version and preserved metadata. Restore the exact existing definition above in a separately approved forward migration if rollback is needed.

## M10.7 hosted deployment

The approved 20261217000003 migration applied by itself and is present in the hosted ledger. The deployed exact body MD5 is ec51d2f849ce30ee629f2188b48377b2, matching the approved SQL. The function remains postgres-owned, STABLE, SECURITY DEFINER, returns boolean, uses an empty search path, and grants execution to postgres and authenticated. Normal hosted Patient login and authorized Dashboard and profile reads succeeded for the synthetic acceptance account. The 16 signed negative and compatibility scenarios are disposable evidence. No hosted staff sessions were used. Hosted existing-Patient read verification is tracked separately.

## M10.8 legitimate and scoped hosted verification

The existing Patient signed in privately. The deployed helper returned true, own profile query returned one row and the same normal authenticated read targeting the known synthetic account returned zero rows. Two notifications remained unread. The synthetic credential was not retained and its session was logged out after M10.7. Reverse profile and foreign record checks were not run on hosted. The 16 signed disposable cases and prior ownership checks remain separate evidence. No authorized staff session was available.
