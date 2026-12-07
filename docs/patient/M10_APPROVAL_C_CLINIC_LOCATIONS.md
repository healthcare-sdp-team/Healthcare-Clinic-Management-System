# Approval C · Hosted Patient clinic locations

**Target** · healthcare-development (`xkpikqcytpfjezzgaxgf`). Review only. Clinic deployment was deferred. Approve this exact draft separately before hosted apply.

**Complete SQL** · [m10-clinic-locations-proposal.sql](m10-clinic-locations-proposal.sql)

**SHA-256** · `A46952F0EA110C9250C3751F2A9AAECA9242C84E3E10C91FBB4120DB14731826`

## Scope, permissions and dependencies

The transaction creates only `public.list_patient_clinic_locations()`, returning `(clinic_id uuid, address text)`. The function is a `postgres`-owned, stable security definer with an empty search path. Application EXECUTE is granted only to `authenticated` after explicit revokes from PUBLIC, anonymous and service roles. The existing `list_patient_services_and_availability()` RPC checks the live active Patient session and yields clinics with eligible published Doctor offerings. The new function uses those clinic UUIDs to read active, nonblank addresses from `public.clinics`. It does not broaden direct table privileges, alter Doctor eligibility rules or change staff functions.

Dependencies are the existing Patient directory RPC from `20261205000000_patient_services_and_availability_directory.sql` and canonical `public.clinics`. Three active clinics had populated addresses at hosted inspection. The number exposed to a Patient depends on directory eligibility. The database contains no separate canonical consultation type mapping covered by this proposal.

## Verification and Patient integration

Disposable rollback-only verification recovered a synthetic street address for an already eligible clinic, excluded extra clinic IDs and confirmed anonymous and service-role EXECUTE denial. Hosted Patient address visibility remains unverified. After approval, verify an active Patient sees only directory-eligible IDs and valid addresses, and that anonymous, inactive and non-Patient calls are denied. The directory calls the shared helper and independently requires an owned session row with a live expiry. Package A strengthens the shared helper for its other callers. The reviewed directory already rejects an expired or deleted server-side session, subject to confirming the deployed body matches.

| Patient page | Integration after deployment |
|---|---|
| Healthcare Services · `services.php` | Show addresses alongside eligible clinic locations where the page identifies a specific clinic. |
| Find Doctors · `doctors.php` | Resolve eligible offering clinic IDs for displayed clinic locations. Preserve existing search and filters. |
| Doctor Profile · `doctor-profile.php` | Show an address for eligible clinics in the Doctor's published assignments, keyed by canonical clinic ID. |
| Book Appointment · `book-appointment.php` | Show the selected eligible clinic's address in the existing booking summary. Preserve slot selection and mutation payloads. |
| Appointment Details · `appointment-details.php` | Show an address only if the owned appointment's clinic remains eligible in this directory. Keep existing clinic details usable for historical appointments. Historical-only addresses would need a separate owned projection. |

Use a request-scoped lookup keyed by clinic UUID and escape rendered addresses. An absent address should leave the existing clinic name usable. Avoid lookup by clinic name or exposing any location outside the RPC scope.

## Deployment and rollback

1. Recheck the hosted project, directory RPC behavior and grants, current migration ledger and target function absence. Dry-run only the checksum-verified migration under the official CLI.
2. After explicit deployment approval, apply in its transaction, verify ledger and function ACL, and run the authorized Patient and negative checks. Integrate Patient UI after the contract is available and validate approved layouts and navigation.
3. Roll back the transaction if validation fails before commit. After commit, use a separately approved rollback migration to revoke EXECUTE and drop `public.list_patient_clinic_locations()` in a transaction without CASCADE. The Patient display should fall back to its existing clinic names if the RPC is removed.

## M10.2 isolated preflight

The unchanged SQL retains its original checksum. The source directory returns a JSON object with a clinics array derived from distinct eligible clinic IDs. The nested SECURITY DEFINER call retains the request JWT claims. The directory verifies the authenticated claim, Patient application role, active unrestricted account and owned live session. The wrapper filters for active clinics with nonblank addresses and grants no direct table access.

Disposable rollback tests exercised an active Patient with an empty projection and denied inactive Patient, Doctor, Administrator and Receptionist calls. ACL checks confirmed authenticated EXECUTE and denied anonymous and service-role EXECUTE. The previous isolated populated-address evidence remains recorded above. The current run returned zero rows, so it did not independently exercise active/nonblank filtering on populated results. An empty directory array yields zero rows. Missing clinics also yields zero rows. A non-array or invalid UUID raises a database error, and a directory exception propagates. The Patient lookup should handle an unavailable RPC by retaining the existing clinic names.

The proposal awaits explicit deployment approval and hosted body/ACL verification. Signed gateway checks and malformed-directory fault injection were not run.

The hosted read-only catalog confirmed the directory body hash 7db0f350aa571aec3781594cc03f26a2 matches the reviewed repository migration, including its owned live-session guard. The directory is postgres-owned with EXECUTE for postgres and authenticated. The proposed wrapper is absent on hosted.
