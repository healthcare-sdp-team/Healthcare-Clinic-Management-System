# Approval B · Hosted Patient registration

**Target** · healthcare-development (`xkpikqcytpfjezzgaxgf`). Review only. Registration deployment was deferred. Approve this exact SQL separately before any hosted apply. A hosted test account and any later cleanup require separate authorization.

**Complete SQL** · [m10-registration-proposal.sql](m10-registration-proposal.sql)

**SHA-256** · `B325784F8B915F62C3B0E56D1DEADBC31DECE3E665D8523930151A2555FB6409`

## Database objects and permissions

| Object | Change |
|---|---|
| `public.patient_registration_intents` | Creates normalized-email intents with status, expiry, unique Auth-user binding, RLS and object-shaped `pending_preferences`. Intent access is limited to service-role SELECT, INSERT and UPDATE. |
| `patient_reg_intents_one_active_email_idx`, `patient_reg_intents_email_created_idx` | Enforces one active intent per email and supports email and creation-time lookup. |
| `public.provision_patient_account(uuid,text,date,text,text,text)` | Installs the audit-corrected default provisioning function. |
| `public.provision_patient_account_with_preferences(uuid,text,date,text,text,text,uuid,uuid,boolean,integer)` | Installs audit-corrected provisioning with exact intent-bound preference checks. |
| `public.list_eligible_preference_options()` | Adds EXECUTE for `service_role` to its existing service-role branch. Its body and existing authenticated grant are preserved. |

The provisioning functions are `postgres`-owned security definers with an empty search path. Application EXECUTE is granted only to `service_role`. They validate the trusted Auth app metadata, normalized email, intent ownership, expiry, role and preferences. They lock the intent and enforce a fixed Patient role. Account, profile, intent consumption and the audit event are written in one database transaction. Audit actor is the verified new account. Auth identity creation happens separately before that transaction, and a failed attempt can resume only with the original password-bound identity and intent. Unique constraints and retry handling prevent duplicate app profiles.

Dependencies include auth.users, public.user_accounts, public.patient_profiles, public.audit_logs, public.clinics, public.clinic_services, public.healthcare_services, public.doctor_clinic_assignments, public.doctor_profiles and the existing public.list_eligible_preference_options() RPC. Hosted `20261216000000_existing_patient_preferences.sql` already provides the profile preferences and Patient catalog. The draft takes intent DDL from `20261203000002`, intent preference fields from `20261204000000`, and the final function bodies from `20261212000000`. Apply the single reviewed draft instead of replaying that migration sequence.

This enables the existing simplified Patient flow when the trusted runtime credential is configured. The server confirms the individual Auth identity for immediate email/password login. **Mailbox ownership is not verified.** The migration preserves existing accounts, the registration form, staff authentication and global Auth settings. The provisioning secret stays server-side.

## Verification evidence

- Disposable HTTP covered invalid input, CSRF, successful Patient signup, immediate password login, duplicate rejection and persisted reminder preferences.
- Rollback-only SQL using the complete draft verified service catalog access, exact intent-bound preferences, a single profile on replay, an active Patient role and one correctly attributed profile audit. The 30 registration and 52 preference assertions are recorded in the M10 regression evidence.
- Hosted catalog inspection confirmed the intent table and both functions are absent, and that the provisioning role lacks EXECUTE on the catalog. Hosted Patient signup remains unverified.

## Deployment and rollback

1. Obtain database owner approval, confirm the runtime credential is configured without printing it and recheck the project reference, duplicate objects, target ledger and catalog privileges.
2. Place only the approved versioned draft in the CLI deployment scope. Compare the checksum, dry-run against the named reference and verify only the intended migration would apply. Execute the included transaction only after explicit deployment approval.
3. Verify ledger, owning role, RLS, exact EXECUTE and table grants, and anonymous/authenticated provisioning denial. Conduct one dedicated real signup only after separate approval. Confirm active Patient, profile, saved preferences, audit attribution and immediate login.
4. If the transaction fails, roll it back. For a later separately approved rollback, withdraw service-role EXECUTE on the two provisioning RPCs and on the preference catalog, and withdraw service-role SELECT, INSERT and UPDATE from the intent table in one transaction. Retain existing accounts, profiles, audit events and intent history. Drop newly added objects only with separate approval after assessing dependencies and record retention.

## M10.2 independent review findings

| Finding | Disposition and evidence |
|---|---|
| B01 | Confirmed rollback behavior. Both SQL paths now only reject expired intents. The old UPDATE followed by RAISE could never persist the expiry. Legacy RegistrationService::signUp uses SupabaseClient::expireStaleRegistrationIntents before creating the intent. Its separate PostgREST PATCH releases the partial unique index for that email. Direct RegistrationService::registerDirect uses getActiveRegistrationIntentByEmail and renews an expired intent only after password authentication and exact metadata checks. An expired intent with no recoverable Auth identity can still block a fresh direct attempt. This remains a release blocker. Expiring it blindly could strand a bound identity or an Auth identity created before its response was lost. |
| B02 | Confirmed and corrected. Both RPCs return the existing profile only for an owned consumed intent and active Patient account. A missing account/profile or active intent with an existing profile fails. The default RPC delegates stored preference payloads to the preference validator using legacy defaults, so stored nondefault choices are rejected on that path. Legacy intents without stored preferences retain the original defaults and audit action. |
| B03 | Confirmed and corrected at the RPC boundary. Current eligibility checks occur only after the consumed replay return. Exact stored preference matching, Auth binding, revocation and account/profile checks still precede replay. Public form validation still uses the current catalog for submitted choices. Browser retry with an outdated selection has not been validated. |
| B04 | Pair enforcement is not applicable. The existing update contract in 20261216000000_existing_patient_preferences.sql validates clinic and service independently, as does RegistrationService::validatePreferenceInput. Each preference must independently be eligible. The choices need not form one clinic/service offering. |
| B05 | Email format is validated in RegistrationService::validateProfileFields. SupabaseClient::createPatientAuthUserWithIntent sets the Auth confirmation timestamp through the trusted server for direct registration. Mailbox ownership is not verified. The public form verifies CSRF and calls the registration limiter. Same-attempt retry, password verification and intent metadata reconcile ambiguous Auth creation. A definite duplicate revokes the unused issued intent. No global Auth or credential changes are part of the proposal. |

### Focused isolated verification

The revised draft ran in an explicit rollback transaction in the disposable Supabase database. Six scenarios passed. Expired initiated and bound intents were rejected, their prior states persisted, the partial unique index rejected a duplicate active intent, and a replacement inserted after the equivalent expiry UPDATE. The other scenarios covered default-route preference rejection, preferences provisioning and repeat, default-valued stored preferences and repeat, consumed replay with an inactive clinic fixture and exact preference matching, and missing-profile rejection. Replays left the profile name and single creation audit intact. The inactive-clinic replay used a prepared consumed-state fixture. Concurrent transactions, a real HTTP direct expiry replacement, Auth failure injection, and a create-then-deactivate end-to-end replay remain unverified.

### Hosted preflight criteria

Compare both exact signatures and owning role, the absence or exact definition of the intent table and indexes, RLS and all table/function grants, the catalog body and ACL, doctor_internal.is_directory_doctor and doctor_internal.eligible_service, profile preference column defaults and checks, and audit actor and action compatibility. If any expected new object exists or any dependency differs from the reviewed baseline, stop preparation and reconcile the definitions before approving a migration. IF NOT EXISTS only controls DDL execution. It provides no structural validation.

The M10.2 hosted read-only catalog confirmed both provisioning signatures and the intent table are absent. The existing preference catalog is postgres-owned with EXECUTE for postgres and authenticated. Its body hash fae918c8a1bcd11130084636af5c88d6 matches the repository migration. Both doctor_internal dependencies exist and are postgres-only. Profile preference foreign keys are independent. Reminders default to true with a 24-hour lead, with a nullable lead and consistency/allowed-value constraints. audit_logs.actor_id is required. See the [exact before-and-after patch](m10-registration-m102.patch).

## M10.3 direct expiry recovery

The unstaged Patient PHP change reuses an expired initiated intent on a fresh attempt when its normalized email and stored preferences match and it is still unbound. It reuses the original intent UUID in Auth metadata, so an Auth result lost across the request boundary cannot leave a successful identity bound to a superseded intent. A same-attempt retry can also create the Auth identity on the original initiated intent. Any successful identity still passes the existing email, Auth confirmation, direct-signup metadata and intent checks before the guarded expiry renewal. Bound intents require successful password authentication to resume. Consumed and revoked intents are ineligible for renewal. Existing unrelated Auth identities remain protected by password/metadata checks and Auth email uniqueness.

This is intent reuse. A fresh attempt requesting different preferences still fails safely and requires a lifecycle design that preserves the original Auth binding. Concurrent contenders reuse the same intent, and Auth email uniqueness and the provisioning intent row lock provide the database guards. True concurrent gateway requests were not tested.

The mock suite verified same-preference expiry recovery, different-preference rejection, expired bound recovery and rejection without password proof, recovery when Auth created the identity but lost its response, and recovery after provisioning failure. The previous disposable SQL rollback/idempotence scenarios remain separate evidence. Live direct signup/login, real concurrency, and create-then-deactivate replay for the new runtime change remain pending. The registration SQL and checksum did not change. Mailbox ownership remains unverified.

## M10.4 registration recovery outcome

The Patient-only signup form now tells a returning user to retry with the original email, password and appointment preferences, or sign in if the account already exists. The text applies to the existing conflict response and does not confirm that a particular email or intent exists. There is no safe new intent for a different-preference retry on the current contract while Auth creation might still be in flight. The original metadata and preferences are preserved. The 31 mocked checks passed again. The exact SQL was applied and rolled back in disposable PostgreSQL to check both provisioning ACLs. This verified grants for service_role and denial to anon and authenticated at the database privilege level. It does not count as signed HTTP or concurrency evidence. The registration SQL and checksum are unchanged and hosted deployment remains outside the approval.

## M10.4 live registration matrix

The live checks used the disposable gateway at 127.0.0.1:55321. The deployed disposable provisioning dependencies were used for these PHP workflow checks. The exact review SQL was independently applied in a rollback-only ACL rehearsal.

| ID | Case | Result and evidence |
|---|---|---|
| REG-TC01 | Direct signup | PASS, disposable Auth and provisioning succeeded. |
| REG-TC02 | Immediate login | PASS, GoTrue issued an access token after signup. |
| REG-TC03 | Invalid input | PASS, PHP validation rejected an invalid email before sending a signup request. |
| REG-TC04 | Duplicate email | PASS, direct registration returned conflict. |
| REG-TC05 | Expired unbound | PASS, same-preference direct recovery succeeded. |
| REG-TC06 | Expired bound | PASS, original password recovered and provisioned the identity. |
| REG-TC07 | Incorrect password | PASS, bound retry returned conflict. |
| REG-TC08 | Lost Auth response | PASS, a committed Auth creation response was suppressed locally. Same-attempt retry succeeded with one profile and audit. |
| REG-TC09 | Unrelated identity | PASS, conflicting identity returned conflict. |
| REG-TC10 | Different preferences | PASS, rejected with conflict before a same-preference retry succeeded. |
| REG-TC11 | Concurrent recovery | PASS, two simultaneous workers returned success with one consumed intent, one profile and one creation audit. The first run exposed a transient losing-request error, fixed by password-bound reconciliation after Auth errors. |
| REG-TC12 | Concurrent provisioning | PASS, two simultaneous RPC workers returned success with one profile and one creation audit. |
| REG-TC13 | Auth failure and retry | PASS, injected pre-Auth failure returned 503 and retry succeeded against the real gateway. |
| REG-TC14 | Lost provisioning response | PASS, successful backend response was suppressed. Retry using the same attempt and password replayed the consumed result. |
| REG-TC15 | Consumed replay | PASS, another real service RPC retry retained one profile and one creation audit. |
| REG-TC16 | Create and deactivate preference | PASS in disposable PostgreSQL with the exact proposal. After a successful registration using an eligible offering, service deactivation did not prevent replay or change the profile. |
| REG-TC17 | Transaction rollback | PASS in disposable PostgreSQL. The injected audit failure rolled back account, profile, audit and intent binding. |
| REG-TC18 | Revoked intent | PASS, direct signup refused the attempt. |
| REG-TC19 | Exact preferences | PASS, authenticated profile read confirmed enabled reminders and the requested 48-hour lead. |
| REG-TC20 | Anonymous and authenticated direct denial | PASS at the live gateway. Default RPC HTTP 401 anonymous and 403 authenticated. The exact-proposal ACL rehearsal checked both RPCs. |

A consumed intent can be looked up only by the same server-side attempt ID and email. Password and trusted Auth metadata checks still apply. Retries of that consumed attempt reuse the existing result and skip renewal. The new runtime preserves the generic conflict behavior for fresh duplicate requests and explains how to resume with the original choices.

## M10.5 deployment readiness and preflight

### Hosted preflight (`healthcare-development` / `xkpikqcytpfjezzgaxgf`)

Read-only hosted inspection confirmed:
- `public.patient_registration_intents` is absent (`NULL`).
- `public.provision_patient_account(uuid,text,date,text,text,text)` is absent (`NULL`).
- `public.provision_patient_account_with_preferences(uuid,text,date,text,text,text,uuid,uuid,boolean,integer)` is absent (`NULL`).
- `public.list_eligible_preference_options()` exists with `prosrc` MD5 `fae918c8a1bcd11130084636af5c88d6` and ACL `{postgres=X/postgres,authenticated=X/postgres}` (missing `service_role` EXECUTE).
- Current hosted ledger contains 21 applied versions through `20261217000001` (`m10_patient_clinic_locations`).

### Shared client scope and regression

- `app/services/supabase-client.php` (`getActiveRegistrationIntentByEmail`) is called only by `RegistrationService::registerDirect()` and `tests/patient-registration-mocked.php`; it does not affect Doctor, Administrator, or Receptionist workflows.
- `tests/patient-registration-mocked.php` passed 31/31 checks; PHP lint passed on `app/services/registration-service.php`, `app/services/supabase-client.php`, `public/auth/register.php`, and `tests/patient-registration-mocked.php`.
- The unstaged registration runtime changes remain uncommitted pending hosted database deployment and runtime acceptance.

### Exact hosted migration candidate

- **Source proposal** (kept outside `supabase/migrations/` until hosted approval): [m10-registration-proposal.sql](m10-registration-proposal.sql)
- **SHA-256**: `B325784F8B915F62C3B0E56D1DEADBC31DECE3E665D8523930151A2555FB6409`
- **Target versioned filename when approved**: `supabase/migrations/20261217000002_m10_patient_registration.sql` (must preserve LF line endings so SHA-256 remains `B325784F8B915F62C3B0E56D1DEADBC31DECE3E665D8523930151A2555FB6409`).
- **Disposable verification**: Executed cleanly in a `BEGIN ... ROLLBACK` transaction against `supabase_db_clinic-patient-012-iso`.
- **Trusted runtime configuration**: Requires server-side provisioning credentials configured in the runtime environment outside Git (must NOT be added to the existing read-only hosted verification runtime on `localhost:19094`).
- **Expected changes & ledger**: Creates `public.patient_registration_intents` + indexes + RLS, installs both `provision_patient_account*` RPCs (`service_role` EXECUTE only), grants `service_role` EXECUTE on `list_eligible_preference_options()`, and records version `20261217000002` in `supabase_migrations.schema_migrations`.
- **Dry-run & rollback**: Dry-run via `npx.cmd supabase@3.4.0 db push --dry-run --remote=xkpikqcytpfjezzgaxgf` before applying; rollback via separately approved migration revoking `service_role` EXECUTE on both provisioning RPCs and `list_eligible_preference_options()` and revoking `service_role` SELECT/INSERT/UPDATE on `patient_registration_intents` in one transaction while retaining audit/profile records.
- **Security note**: Mailbox ownership remains unverified under the approved simplified direct-registration scope. Hosted deployment and hosted test-account creation remain unapproved.

## M10.6 deployment and runtime approval

[20261217000002_m10_patient_registration.sql](20261217000002_m10_patient_registration.sql) preserves the reviewed SQL bytes. SHA-256 is B325784F8B915F62C3B0E56D1DEADBC31DECE3E665D8523930151A2555FB6409. The hosted intent table and both provisioning functions remain absent. The hosted preference catalog retains postgres and authenticated execution, the Doctor eligibility helpers remain postgres-only, and account role/status checks, unique profile account linkage, reminder checks and audit dependencies match the reviewed contract. Neither the shared helper correction nor reminder activation is a registration SQL prerequisite. The 20 integrated cases and 31 mocked results are reused.

After exact migration approval, use an isolated CLI scope and require a single-candidate hosted dry-run with --skip-vault. Apply only this migration and verify ledger 20261217000002, RLS, intent indexes and table grants, postgres ownership and service-role-only provisioning EXECUTE, and preservation of the authenticated preference catalog grant. Compare objects structurally if any previously absent object appears. Apply no runtime change while the contract is unavailable.

After runtime acceptance, release the separately reviewed Patient registration PHP and configure SUPABASE_URL, SUPABASE_PUBLISHABLE_KEY or SUPABASE_ANON_KEY, and CLINIC_PATIENT_PROVISIONING_SECRET in server-side secret storage. The provisioning credential must have service-role access to the reviewed intents, provisioning RPCs, catalog and Auth Admin API. Use a dedicated server process with the credential unavailable to browser assets, Git, diagnostics and localhost:19094. Keep the existing staff first-login configuration separate. Check intent table access and the reviewed provisioning and Auth Admin contracts before enabling the Patient register route. Keep the route unavailable if the deployment is incomplete. Intent creation precedes Auth creation. A transport failure can leave a resumable identity, with the original password and metadata needed to reconcile it. Review runtime rollback by disabling Patient registration and restoring the previous application release before withdrawing database grants. Existing sign-in continues via email/password and existing account projection. The server confirms the Auth identity, mailbox ownership is unverified, and public Patient self-service password recovery is unavailable.

Future hosted acceptance requires separate authorization to create one synthetic Patient. Verify direct signup, immediate login, one active Patient account, one profile, exact defaults or selected preferences, consumed intent, one audit, duplicate protection, logout and protected-page denial. Review referenced fixtures and record retention before separately approving cleanup. Keep the pending registration PHP unstaged. Status is BLOCKED — APPROVAL REQUIRED.

## M10.7 hosted registration verification

The approved 20261217000002 migration applied by itself and is recorded in the hosted ledger. The intent table has RLS and the reviewed four indexes. Its ACL gives postgres ownership access and service_role SELECT, INSERT and UPDATE. Both postgres-owned provisioning RPCs are SECURITY DEFINER with empty search paths and EXECUTE for postgres and service_role only. The preference catalog retains authenticated EXECUTE and adds service_role EXECUTE.

A separate loopback-only hosted acceptance runtime used process-local approved provisioning credentials and was stopped after the test. The existing 19094 browser runtime remained isolated. One application signup returned 303 to Patient login, duplicate signup returned 422, and immediate password login returned 303 to Dashboard. Dashboard and own profile returned 200. Logout and the protected signed-out request returned 303. Read-only counts confirmed one Auth identity, one active Patient account, one profile with 24-hour default reminders, one consumed intent and one creation audit attributed to the account and profile. No hosted cross-Patient probe was performed. Desktop and mobile registration and login layouts passed browser checks. Mailbox ownership remains unverified and public Patient recovery unavailable.

The authorized synthetic account remains in place. The restricted local cleanup inventory contains exact account, profile, intent and audit references and foreign-key dependencies. Before any cleanup, confirm dependent records, obtain audit-retention and cleanup authorization, and agree a sequence that preserves required audit history. No cleanup was performed. The acceptance runtime was temporary and permanent runtime release remains a separate checkpoint.

## M10.8 permanent source release and infrastructure handover

The accepted Patient registration source was committed in 3572e5b. The change to SupabaseClient is confined to intent lookup. The optional attempt argument is used by direct Patient registration. Existing callers without it retain their previous active-intent filter. The 31 mocked assertions and lint passed. The authorized synthetic account still exists. No additional signup or cleanup occurred.

Permanent shared runtime deployment is blocked on the infrastructure owner providing the application release target and its authorized persistent secret store. Deploy the accepted commit to the trusted server with the verified hosted SUPABASE_URL and one hosted public SUPABASE_PUBLISHABLE_KEY or SUPABASE_ANON_KEY. Inject CLINIC_PATIENT_PROVISIONING_SECRET from that server's scoped secret store into the PHP process. Preserve existing staff settings and restrict provisioning access to the trusted registration runtime. Keep localhost:19094 separate. Serve only the public document root and exclude environment configuration and logs from served paths. Start or restart the managed PHP service with those process settings, confirm the hosted target and credential presence without printing values, then verify registration and Patient login GET responses and safe missing-secret behavior in an isolated instance. Keep public signup unavailable until the trusted runtime is configured. Reuse the M10.7 hosted write acceptance and check persistence across the owner's controlled restart. Roll back by restoring the prior app release or disabling registration before removing its secret. Existing email/password login remains independent.

Startup and privileged operation were demonstrated by the M10.7 temporary runtime. No permanent hosted infrastructure or persistent provisioning credential was changed in M10.8. Mailbox ownership remains unverified. Public Patient recovery remains unavailable. Separate approval and an audit-retention decision are required for synthetic cleanup.
