# Approval C · Hosted Patient clinic locations

**Target** · healthcare-development (`xkpikqcytpfjezzgaxgf`). Review only. Clinic deployment was deferred. Approve this exact draft separately before hosted apply.

**Complete SQL** · [m10-clinic-locations-proposal.sql](m10-clinic-locations-proposal.sql)

**SHA-256** · `A46952F0EA110C9250C3751F2A9AAECA9242C84E3E10C91FBB4120DB14731826`

## Scope, permissions and dependencies

The transaction creates only `public.list_patient_clinic_locations()`, returning `(clinic_id uuid, address text)`. The function is a `postgres`-owned, stable security definer with an empty search path. Application EXECUTE is granted only to `authenticated` after explicit revokes from PUBLIC, anonymous and service roles. The existing `list_patient_services_and_availability()` RPC checks the live active Patient session and yields clinics with eligible published Doctor offerings. The new function uses those clinic UUIDs to read active, nonblank addresses from `public.clinics`. It does not broaden direct table privileges, alter Doctor eligibility rules or change staff functions.

Dependencies are the existing Patient directory RPC from `20261205000000_patient_services_and_availability_directory.sql` and canonical `public.clinics`. Three active clinics had populated addresses at hosted inspection. The number exposed to a Patient depends on directory eligibility. The database contains no separate canonical consultation type mapping covered by this proposal.

## Verification and Patient integration

Disposable rollback-only verification recovered a synthetic street address for an already eligible clinic, excluded extra clinic IDs and confirmed anonymous and service-role EXECUTE denial. Hosted Patient address visibility remains unverified. After approval, verify an active Patient sees only directory-eligible IDs and valid addresses, and that anonymous, inactive and non-Patient calls are denied. The directory delegates session checks to the shared helper described in Package A. Rejection of an expired or deleted server-side session carrying an otherwise valid JWT requires the separately approved shared correction.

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
