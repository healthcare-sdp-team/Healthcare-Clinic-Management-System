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
