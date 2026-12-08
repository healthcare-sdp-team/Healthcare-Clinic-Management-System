# M11 final migration approval request

**M11.3G supersession.** E and F were approved and deployed individually. G’s current checksum, exact request and preflight are in the [new Package G approval request](M11_PACKAGE_G_FINAL_DEPLOYMENT_APPROVAL_REQUEST.md). The earlier table below is historical.

Hosted target is healthcare-development (`xkpikqcytpfjezzgaxgf`). No operation below has been executed against hosted. Review exact LF bytes inside [the candidate directory](../shared-migration-candidates/). Deploy E, F, then G if individually approved and ready. Do not infer approval for a later package from an earlier deployment.

| Package | Reviewable candidate | Final SHA-256 | Readiness and explicit approval required |
|---|---|---|---|
| E | [20261217000005_initial_consultation_notification.sql](../shared-migration-candidates/20261217000005_initial_consultation_notification.sql) | `cf889d06cc4549183a36323df0f0cf455b68449e6be7e1dfed2c9f0912335306` | Ready for exact Doctor/database owner deployment review. Preconditions include unchanged publisher fingerprint and grants, existing notify helper and unique recipient/event key. |
| F | [20261217000006_consultation_types.sql](../shared-migration-candidates/20261217000006_consultation_types.sql) | `23414150ccd211a9fe96c5f442280d62479d11cafca6d16f1bd0541e9062f20e` | Eligible for schema-only review with empty catalog and Patient flag disabled. Confirm baseline booking RPC, catalog/eligibility authorization and nullable snapshot. Catalog activation and Doctor display need separate owner decisions. |
| G | [20261217000007_receptionist_canonical_integration.sql](../shared-migration-candidates/20261217000007_receptionist_canonical_integration.sql) | `aac43ba93b8a150a6082f21ed274d21ef370eee184f0d9b677267f8bcd55221b` | Hold deployment for review of revised occurrence display, check-in timing and re-check policy, and pinned Receptionist patch rollout. The prior hash `67be23475cfb1bcbd708a95aed072bc7389039e716367751aed879ff248acf64` is superseded and must not be used for approval. |

## Exact operation after approval

From a dedicated, verified release workdir containing the reconciled, already-applied history by hosted version and **only one** pending reviewed candidate, run `npx.cmd supabase@3.4.0 db push --remote=xkpikqcytpfjezzgaxgf --skip-vault --dry-run --workdir <one-candidate-release-workdir>`. Proceed only if it lists exactly the named version/file, the recomputed SHA-256 matches the approved value, the refreshed remote ledger agrees, and the package has exact operation approval. The single apply invocation is `npx.cmd supabase@3.4.0 db push --remote=xkpikqcytpfjezzgaxgf --skip-vault --workdir <one-candidate-release-workdir> --yes`. Do not use role/seed/bulk include flags, the normal working copy's pending migrations, or manual ledger writes. Rebuild the workdir for the next package after a new ledger read. This plan still requires assembling and verifying the release workdir and running the single-candidate CLI dry run. The completed rehearsal ran exact SQL locally; it did not test hosted CLI ledger reconciliation.

E recovers through a reviewed forward restoration of the original publisher body and unchanged grants, with existing history and notices preserved. F recovers by keeping or turning the feature flag off, halting catalog rollout and using a reviewed forward correction that preserves saved type labels. G recovers by stopping route rollout and approving a forward restriction on the new RPCs while preserving canonical support and appointment history. The new migrations leave the older directory migration intact. No legacy data deletion is involved.

## Verified hosted ledger at start of preflight

```text
20261124000000 create_authentication_foundation
20261124000001 enable_staff_first_login_password_change
20261125113021 20261126000000_create_doctor_shared_foundation
20261125113027 20261126000001_create_doctor_clinical_foundation
20261125113034 20261126000002_add_profile_and_availability_workflows
20261125113040 20261126000003_add_appointment_and_consultation_workflows
20261125113045 20261126000004_configure_doctor_storage
20261125113050 20261126000005_add_doctor_integration_projections
20261125113058 20261126000006_apply_approved_doctor_rules
20261126182224 20261127000001_complete_availability
20261126182823 20261127000002_connect_availability_workflows
20261126183200 20261127000003_preserve_availability_slot_identity
20261127065116 20261127000004_doctor_appointment_management
20261127065348 20261127000005_integrate_patient_and_consultation
20261130000000 mark_patient_notifications_read
20261201000000 update_patient_profile
20261205000000 patient_services_and_availability_directory
20261206000000 patient_reschedule_appointment
20261215000000 patient_support_status_history
20261216000000 existing_patient_preferences
20261217000001 m10_patient_clinic_locations
20261217000002 m10_patient_registration
20261217000003 m10_shared_session_security
20261217000004 m10_patient_reminder_activation
```
