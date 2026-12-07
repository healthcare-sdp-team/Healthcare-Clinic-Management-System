# Approval B · Hosted Patient registration

**Target** · healthcare-development (`xkpikqcytpfjezzgaxgf`). Review only. Registration deployment was deferred. Approve this exact SQL separately before any hosted apply. A hosted test account and any later cleanup require separate authorization.

**Complete SQL** · [m10-registration-proposal.sql](m10-registration-proposal.sql)

**SHA-256** · `ADB741A07D468492B55370A6A7110D7751475E0296D5E657B430C345805CD92C`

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
