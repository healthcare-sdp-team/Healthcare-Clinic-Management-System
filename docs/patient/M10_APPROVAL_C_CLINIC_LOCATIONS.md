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

## M10.3 final preflight

The exact versioned candidate is [20261217000001_m10_patient_clinic_locations.sql](20261217000001_m10_patient_clinic_locations.sql). Its SHA-256 matches the reviewed draft. Read-only inspection of healthcare-development (xkpikqcytpfjezzgaxgf) found 20 applied versions, latest 20261216000000. The proposed signature was absent. The directory remained postgres-owned with authenticated EXECUTE and matching body hash. The clinic table ACL remained postgres and authenticated SELECT, with row visibility governed by existing RLS.

An isolated CLI dry-run against 127.0.0.1:55322 listed just 20261217000001_m10_patient_clinic_locations.sql. The temporary scope used marker files for the disposable ledger's already-applied versions. The rehearsal did not perform a hosted CLI push. Verify the same one-candidate result against the approved hosted target before applying.

Rollback-only projection testing used a disposable directory response fixture plus disposable clinic rows. It returned the populated active eligible address and excluded inactive, ineligible and blank addresses. An empty array returned no rows. A malformed non-array failed closed and an unavailable directory exception propagated. For an injected duplicate UUID, the SQL returned duplicate rows. The real directory builds distinct clinic records and the Patient lookup also keys by UUID. The SQL draft was preserved byte-for-byte.

If rollback is approved, use a new transactional migration that revokes authenticated EXECUTE and drops public.list_patient_clinic_locations() without CASCADE. The disposable DROP was verified and the enclosing fixture transaction rolled back. The UI should fall back to its existing clinic names.

The database owner's approval of this exact version and checksum and explicit authorization to deploy it to healthcare-development are both outstanding. An authorized existing hosted Patient session is needed to verify the real RPC response after deployment.

The five-page preview reads the RPC only when CLINIC_PATIENT_LOCATIONS_PREVIEW=1 in the local PHP development server, with an authenticated loopback GET and the disposable API at http://127.0.0.1:55321. The service caches the lookup once per request. Doctor Profile and Booking resolve the needed clinic UUID through the directory when addresses are available. Desktop, tablet and mobile browser verification remains pending.

## M10.4 hosted deployment

Database-owner approval and explicit hosted authorization covered only 20261217000001_m10_patient_clinic_locations.sql, SHA-256 A46952F0EA110C9250C3751F2A9AECA9242C84E3E10C91FBB4120DB14731826, on healthcare-development (xkpikqcytpfjezzgaxgf). The final hosted Supabase CLI dry-run listed exactly that file. The subsequent push applied one migration with Vault updates skipped. The read-only post-check showed the prior 20 ledger versions plus 20261217000001, TABLE(clinic_id uuid, address text), owner postgres, STABLE, SECURITY DEFINER and an empty search path. Authenticated EXECUTE is present. Anonymous and service-role EXECUTE are denied. The clinic table ACL and directory body hash matched preflight.

The saved hosted Patient access token had expired. A dedicated private sign-in server is available at http://127.0.0.1:19094/auth/login.php?patient=1. Patient projection, the 15 page-and-viewport checks, activation and acceptance remain pending. The UI remains preview-gated. A post-commit rollback requires separate authorization and would drop only the wrapper in a new approved migration.

The browser redirected the diagnostic to login on 127.0.0.1:19094. The 19093 and 19094 runtimes share the clinic_session cookie name on 127.0.0.1 because browser cookies are scoped by host, not port. The hosted runtime also responds at localhost:19094, which supplies a different cookie scope without changing authentication. A private login and the loopback-only diagnostic on that hostname are pending confirmation.

The dedicated runtime probe subsequently identified the failed sign-in configuration. The project URL was correct and session storage was writable, but the process picked up the repository local publishable credential and the hosted Auth settings request returned 401. The 19094 runtime was restarted with the approved hosted anon key and per-request empty overrides for the local publishable and privileged credentials. The same probe then returned Auth settings HTTP 200, writable session storage and no privileged credentials. Shared Auth source and hosted settings were left untouched.

### Hosted Patient verification and activation

After the dedicated runtime configuration was corrected, the existing Patient signed in successfully at localhost:19094. The authenticated RPC returned HTTP 200 and three unique directory-matched locations. Eastern Family Clinic returned Eravur, Sri Lanka. Batticaloa Medical Centre returned Batticaloa, Sri Lanka. Kalmunai Healthcare Centre returned Kalmunai, Sri Lanka. No hosted record was written by this projection check.

The Patient integration now runs without a preview flag. The same hosted session passed the browser matrix below. Numbers are distinct hosted address strings visible on each page. Every cell passed with no horizontal overflow or recorded browser console errors.

| Page | 1440 px | 768 px | 390 px |
|---|---:|---:|---:|
| Healthcare Services | 3 | 3 | 3 |
| Find Doctors | 3 | 3 | 3 |
| Doctor Profile | 3 | 3 | 3 |
| Book Appointment | 1 | 1 | 1 |
| Appointment Details | 1 | 1 | 1 |

Focused directory tests checked request-scoped caching, UUID deduplication, invalid and blank address exclusion, and a 503 fallback. The temporary loopback diagnostic route was removed. The migration and active UI remain unstaged pending manual acceptance.

Additional read-only browser interaction checks passed service search, Doctor clinic filtering and exact clinic-to-address pairing in Doctor Profile, the selected booking summary and the owned appointment details. No appointment mutations were performed.

## M10.5 final acceptance and Git closure

**Status: COMPLETE.** All five Patient clinic location pages passed manual acceptance (Healthcare Services, Find Doctors, Doctor Profile, Book Appointment, Appointment Details), 15/15 responsive browser checks passed, and 22/22 directory mocked regression checks passed.

The deployed migration (`20261217000001_m10_patient_clinic_locations`, version `20261217000001`) was verified in the hosted `healthcare-development` (`xkpikqcytpfjezzgaxgf`) ledger and retained in the canonical migration directory at [20261217000001_m10_patient_clinic_locations.sql](../../supabase/migrations/20261217000001_m10_patient_clinic_locations.sql) with unchanged SHA-256 `A46952F0EA110C9250C3751F2A9AAECA9242C84E3E10C91FBB4120DB14731826` and no duplicate deployable copy.

Package C was committed to `feature/patient` in two incremental commits (`2e9d81e` Add verified Patient clinic location migration; `cc21437` Display actual clinic addresses across Patient pages) and pushed to `origin/feature/patient`, with remote HEAD independently verified at `cc21437e978ece3964184592fa7588ed5f929eb5`.

## M10.7 preservation

The Package C migration was not replayed. Its canonical SHA-256 and earlier responsive and manual acceptance evidence remain valid.

## M10.8 preservation

The canonical migration and hosted ledger entry still match. The existing authorized Patient loaded Healthcare Services with real clinic addresses under the corrected shared helper. The earlier 15 responsive and five manual checks were reused.
