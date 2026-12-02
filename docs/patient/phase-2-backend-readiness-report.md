# Patient backend readiness and migration reconciliation

Phase 2, Milestone 01. This is a read-only database and Git-reference audit. The checkout was `feature/patient` at `8167a8231047b812245ddb6916ff6773acacd178`. Its tracking comparison was 0 ahead and 0 behind. A live `git ls-remote` confirmed the same commit. Initially the index and tracked working tree were clean and the resolver SQL was the only untracked file.

## Executive summary

Existing deployed contracts cover doctor links, appointment cancellation and reschedule responses, individual notification marking, and published consultations. The existing owned appointment projection can supply the version needed for cancellation. Profile updates and atomic inbox-wide notification marking have no suitable deployed patient write contract in the inspected surfaces. The resolver is deployed but unrecorded, and its local version collides with an Admin migration in team references. Reconcile the canonical migration chain before planning any remote application or ledger repair. The next proposed feature is read-only doctor-link integration after the team agrees how to handle the resolver dependency.

## Connection and database architecture

Authenticated Supabase CLI **3.4.0** completed catalog and ledger queries with `db query --read-only --remote=xkpikqcytpfjezzgaxgf`. The target banner confirmed **healthcare-development**, labelled **production**. Queries read catalog definitions, grants and ledger metadata. They did not read patient or medical rows, impersonate account sessions, or invoke application RPCs.

- **Identity.** `user_accounts` has an own-account policy and active status, mandatory password change and session-floor metadata. `has_application_access()` checks application account and session state. `doctor_internal.role()` derives role from the session, and `owns_patient(uuid)` binds the profile to `auth.uid()`. The patient profile has a unique account link. Appointment and patient profile queries remain subject to ownership even when using an authenticated token.
- **Directory and booking.** `doctor_profiles` is restricted to owner/Admin by RLS. `is_directory_doctor(doctor_profiles)` checks public flag and active doctor-account eligibility. Patient directory and booking use projections over doctor profiles, clinic assignments, clinic services, clinics, healthcare services and slots. Slot RLS restricts raw reads to the owning doctor/Admin. Booking validates patient and request ID, serializes requests and doctor conflicts, locks the slot, rechecks bookability and releases or changes slot state through defined workflows.
- **Scheduling.** `appointments` links patient, doctor, clinic, clinic service and slot. It has unique reference and indexed lookup paths. Status, timing and version constraints and slot uniqueness protect concurrent workflows. Proposals link the appointment and old/new slots with expected version and expiry. Scheduling functions implement transitions. Reschedule response handles accepted, rejected and expired outcomes and detects stale appointment versions or held slots. Cancellation requires future pending/confirmed status, expected version, booked slot and a trimmed 1–500 character reason, closes proposals, releases the slot and emits an event.
- **Notifications.** `notifications` records recipient, type, display text, reference, read state/time and delivery metadata. Recipient RLS also requires application access. Existing per-item RPC checks recipient before updating an unread row. No authenticated table- or column-level UPDATE grant on the inbox was found.
- **Clinical records.** An owned appointment can be linked to a consultation. Versions belong to a consultation and prescription items belong to a version. Raw consultation RLS checks doctor ownership and versions/items inherit that boundary through parent access. A relation-level SELECT grant alone does not make those rows patient-readable. The patient RPCs restrict output to completed consultations and the latest published patient-facing summary and prescriptions. Do not fetch raw clinical records for this integration.
- **Catalog coverage.** The primary query verified RLS on 14 relevant relations, their columns, FK and check constraints, indexes, non-internal triggers, policies and authenticated grants. Representative triggers maintain update timestamps, scheduling integrity and clinical history. The reviewed profile and notification tables granted no patient direct updates. Patient-facing RPCs in the matrix were checked for authenticated execution and anonymous exclusion. That catalog evidence does not replace live tests under two different patient sessions.

## Migration reconciliation

The ledger contains 14 entries. The two auth versions are exact version/name matches, with 14 and 9 recorded statements respectively. Their normalized joined-statement fingerprints differ from the corresponding whole Git files. Statement-boundary handling may account for some differences. Treat those two as version/name matches only until statements are compared with PostgreSQL-aware parsing and deployed definitions.

The twelve other rows each contain one stored statement payload. CRLF and repeated whitespace were normalized for content fingerprinting. Ten match Patient branch blobs, and two match identical blobs on cached `origin/main` (`35d6d20`) and `origin/feature/doctor` (`f757768`). This compares recorded SQL content, not execution provenance or every object's current state.

| Ledger version | Git file version and name | Evidence |
| --- | --- | --- |
| 20261125113021 | 20261126000000 create_doctor_shared_foundation | HEAD fingerprint match |
| 20261125113027 | 20261126000001 create_doctor_clinical_foundation | HEAD fingerprint match |
| 20261125113034 | 20261126000002 add_profile_and_availability_workflows | HEAD fingerprint match |
| 20261125113040 | 20261126000003 add_appointment_and_consultation_workflows | HEAD fingerprint match |
| 20261125113045 | 20261126000004 configure_doctor_storage | HEAD fingerprint match |
| 20261125113050 | 20261126000005 add_doctor_integration_projections | HEAD fingerprint match |
| 20261125113058 | 20261126000006 apply_approved_doctor_rules | HEAD fingerprint match |
| 20261126182224 | 20261127000001 complete_availability | HEAD fingerprint match |
| 20261126182823 | 20261127000002 connect_availability_workflows | HEAD fingerprint match |
| 20261126183200 | 20261127000003 preserve_availability_slot_identity | HEAD fingerprint match |
| 20261127065116 | 20261127000004 doctor_appointment_management | Absent from HEAD. Team blob `fd597b3` matches |
| 20261127065348 | 20261127000005 integrate_patient_and_consultation | Absent from HEAD. Team blob `c7d795b` matches |

The local media-worker migration `20261127000000_prepare_doctor_media_worker.sql` has no ledger match by version or name. Cached doctor branch additionally has `20261127000006_doctor_consultation_management.sql`; cached main/Admin have `20261128000000_admin_operations_monitoring.sql`. No same-name ledger rows were found for these. Ledger absence by itself cannot determine whether every object is deployed. Team references were inspected without checking them out or updating them.

### Resolver reconciliation

The local `supabase/migrations/20261128000000_resolve_patient_appointment_doctor_codes.sql` and deployed function agree on the input, return columns, security and operative logic. The deployed body uses different formatting and PostgreSQL emits `CREATE OR REPLACE` in the catalog rendering. It is `public.resolve_patient_appointment_doctor_codes(appointment_ids uuid[])`, returns `TABLE(appointment_id uuid, doctor_code text)`, is `STABLE SECURITY DEFINER`, owned by `postgres`, and has fixed empty `search_path`. Execute ACL lists owner and authenticated, with effective anon and service-role execution false. Guard checks require role patient, empty/null yields no rows, more than 100 IDs raises `22023`, and rows join qualified appointments and doctor profiles by UUID. Ownership and directory eligibility use the qualified helper functions, including session application access through the role/ownership chain. PL/pgSQL dependencies were verified from its body and the referenced deployed definitions. No cryptographic byte-for-byte comparison of authored and catalog-rendered function SQL is implied.

The ledger has no resolver entry by name or version. The version `20261128000000` also belongs to the Admin monitoring migration on cached main/Admin. Do not schedule the preserved resolver file for application under this version. Its unchanged SHA-256 is `DC4393CF05AC2689A32BFCF48561B81B7CC709FDEBCE3F633ED736FEAC807107`.

### Proposed team procedure

1. Ask scheduling, authentication, Admin and database owners to agree on a canonical version map and source for each recorded migration. Compare auth statements and inspect unmatched media-worker, Admin and consultation changes with their owners. Preserve both ledger and Git evidence.
2. Agree on how to bring the two matching team sources into the Patient baseline and assign any resolver artifact a team-approved, unused version. Review impact across branches. Importing, renaming or changing shared migration files requires team and user approval.
3. Validate a clean install and upgrade path in an explicitly approved disposable database before touching the shared target. Review all objects and rollback implications. Separate a missing ledger entry for an already equivalent object from DDL that is actually missing.
4. Present each proposed migration application or ledger repair with exact project, version, evidence, effect and recovery plan. Obtain explicit approval for each remote write. No blind replay, bulk repair or treating an unrecorded version as proof that its SQL has never run.

## Backend readiness matrix

The class describes the next implementation prerequisite. Existing integrations are marked Ready for integration because their contracts are in place and should be retained. All changes are proposals.

| Order and feature | UI and current PHP service | Deployed contract and ownership | Class, gap and migration decision | Required functional and security tests |
| --- | --- | --- | --- | --- |
| Baseline identity and profile read | All Patient routes, `profile.php`; constructor and `getProfile()` | `patient_profiles.account_id/id/patient_code/full_name` and optional personal fields, own-profile RLS, `user_accounts`, `has_application_access()`, role/session guard | Ready for integration. Reuse authenticated access and profile lookup. No migration | Signed out, wrong role, disabled account/session, unlinked profile, own profile, escaped output |
| Baseline directory/profile | `doctors.php`, `doctor-profile.php`; `getDoctors()`, `getDoctorByCode()` | `list_public_doctors(after_code text, page_size integer)` returns doctor code, name, public picture ID and profile/assignments fields. Public active doctors only | Ready for integration. Keep verified codes, pagination and fallback. No migration | Active vs withdrawn doctors, filters, pagination, missing code, escaping |
| Baseline booking | `book-appointment.php`; `getEligibleClinicServices()`, `getAvailableBookingDates()`, `getBookingSlots()`, `bookAppointment()`, `getAppointmentReferenceById()` | `list_eligible_clinic_services()` yields service UUID and labels. `list_doctor_booking_slots(clinic_service uuid, cursor_at timestamptz, cursor_slot uuid, page_size integer)` yields slot UUID, doctor code, labels and start/end. `book_doctor_appointment(request_id uuid, slot uuid, clinic_service uuid, reason text)` returns UUID. RPC derives owner and validates availability, retry and conflict | Ready for integration. Preserve existing CSRF, request and confirmation behavior. No migration | Invalid service/slot, boundary times, edit/replay, concurrent booking, post-confirm lookup failure |
| Baseline history/detail | `appointments.php`, `appointment-details.php`; `getAppointments()`, `getAppointmentHistory()`, `getAppointmentDetails()` | Owned `appointments` reads and `list_scheduling_patient_appointments()` supply codes, labels, dates, status. Details use own profile filter. `get_patient_appointments(appointment uuid DEFAULT NULL)` also returns ID, code, doctor/clinic/service, timezone, start/end, status, version, reasons and completed consultation ID | Ready for integration. Preserve owned queries, ref validation and safe 404. No migration | Empty list, all supported statuses, stable pagination, error vs empty, cross-account reference |
| 1. Appointment doctor links | History/details fallback; no resolver wrapper | `resolve_patient_appointment_doctor_codes(appointment_ids uuid[])` returns ID/code; joins owned appointments to eligible doctor profiles, 100 IDs max | Blocked pending team approval on authoritative resolver version/dependency. Once cleared, PHP-only batching, mapping and fallback. No new functional DDL needed on inspected target | Multiple doctors, IDs in mixed order, null/empty, 100/101, foreign and ineligible doctor, URL encoding |
| 2. Live proposal display | Appointment Details shows the current window, proposed start, pending status, reason and expiry in Asia/Colombo | `list_scheduling_patient_appointments()` returns pending, unexpired proposals for owned appointments, including `reschedule_id, proposed_start, expires_at, reschedule_reason`. No proposed end in this projection | Implementation and live read-only browser verification complete in Milestone 04. No migration | Live cross-account rejection and expiry behavior are deferred |
| 3. Proposal response | Appointment Details shows live Accept and Decline dialogs. Development previews retain disabled confirmations | `respond_to_doctor_appointment_reschedule(request uuid, accept boolean)` returns accepted/rejected/expired and enforces ownership, locking and transition rules | Implementation and dialog verification complete in Milestone 04. Uses CSRF-protected POST, a single-use token tied to the reviewed state and a redirect to refreshed details. No migration | Live submission and resulting state changes are deferred. See Milestone 04 below |
| 4. Cancellation | Appointment Details confirmation dialog and PatientService cancellation method | `cancel_patient_appointment(appointment uuid, expected_version integer, reason text)` returns void. PHP obtains the UUID and version from the existing owned appointment read. The RPC validates future eligibility, reason, booked slot and version | Implementation complete in Milestone 03. CSRF-protected POST, single-use version-bound confirmation and redirect to refreshed details. No new migration | Live end-to-end verification deferred. See the Milestone 03 results below |
| Baseline inbox and unread count | `notifications.php`, dashboard; `getNotifications()`, `getUnreadNotificationCount()` | `notifications` own-recipient policy and application access; title, message, type, read state and timestamp | Ready for integration. Keep read/count paths. Check paging before claiming total counts. No migration | Empty/failure, unread counts and scope, long/escaped copy, recipient isolation |
| 5. Mark individual read | Inbox has a live per-item action for unread notifications | `mark_doctor_module_notification_read(notification uuid)` returns void. Checks application access and updates only the caller's unread row. Already-read, missing and foreign rows are no-ops | Implementation and manual browser verification complete in Milestone 05. Uses a CSRF-protected POST, recipient-scoped verification and a redirect preserving the filter. No migration | Live mutation and cross-account RPC tests are deferred. See Milestone 05 below |
| 6. Inbox appointment navigation | Generic history fallback; `getAppointmentReferenceById()` usable | Owned notification `reference_type/reference_id` maps an appointment UUID. Owned appointment query resolves code | Requires PHP changes only. Batch owned resolution when appropriate. Keep safe fallback. No migration | Other reference types, own vs foreign IDs, missing mapping, bounded query count |
| 7. Mark all read | Inbox bulk action stays disabled in Milestone 05 | Recipient-bound reads and single-row RPC exist. The read-only Milestone 05 catalog audit found no atomic bulk RPC or authenticated UPDATE grant on the read-status columns | Requires an approved database migration for atomic entire-inbox marking. Confirm scope before defining the contract | Empty/paginated inbox, repeat, concurrent arrivals, cross-account, bounded side effects |
| 8. Consultation history | `consultations.php` lists completed consultations with published summaries, plus isolated previews | `list_patient_consultations()` yields consultation ID/code, appointment ID, completion and publication timestamps. Only owned, completed consultations with a published version are projected | Implemented in Milestone 06. Uses paginated RPC reads, reference search, availability filters and UUID details links. No migration | Manual verification and approved live synthetic fixtures pending |
| 9. Published summary and prescriptions | `consultation-details.php` shows the latest published summary and prescriptions, plus isolated previews | `get_patient_consultation_summary(consultation uuid)` returns JSONB with code/version, summary, advice, follow-up, publication and prescription medicine/dosage/frequency/duration/instructions from the latest owned published version | Implemented in Milestone 06. Uses an owned history lookup for completion metadata and the summary RPC for patient-facing fields. No migration | Live ownership, draft exclusion and published-version selection pending |
| 10. Profile updates | `profile.php` disabled edit/save preview; `getProfile()` read only | Profile ownership already exists. No patient self-update RPC or profile UPDATE grant found | Requires database migration once editable fields and validation are approved. Use allowlisted own-profile update RPC and CSRF POST. Keep account changes separate | Protected fields, invalid data, unlinked/stale account, concurrent edit, cross-patient denial |
| 11. Dashboard completion | `index.php`; `getAppointmentHistory()`, `getNotifications()`, `getUnreadNotificationCount()` already live | Same owned appointment/inbox surfaces plus completed consultation/proposal projections once integrated | Requires PHP changes only after underlying routes. No additional migration anticipated | Counts match history/inbox, nearest dates and timezone, partial failures, links and paging |

## Testing strategy and approvals

- Start with mocks around PatientService and templates for exact RPC parameter names, escaping, defaults, guard outcomes, disabled state and method/CSRF enforcement. Then run signed-in browser verification, comparing dates in Asia/Colombo and checking reference routing and pagination.
- Request authorization and seeded identities for two linked patients, a linked empty-history patient, and eligible/ineligible doctor scenarios. Use each patient's ordinary token to test own versus foreign reads and indistinguishable inaccessible results. Check anonymous and non-patient role handling. Use staged published and unpublished consultations with no real medical information.
- Before testing mutations, obtain explicit approval for the environment, records, account identities and writes. Test single success, retries, duplicate requests, concurrency and stale state, slot lifecycle and unread counts. Exercise denial paths and verify fixture isolation. Plan cleanup separately. The four blocked Phase 1 live scenarios remain unexecuted.
- Keep ledger reconciliation separate from application milestones. Team decisions on the resolver collision, migration provenance and canonical versions are outstanding. New bulk-notification and patient profile contracts require feature and migration approval. Published-only consultation history is the verified contract. Requirements for unpublished indicators or additional proposal fields need confirmation before changing it.

## Milestone 03 appointment cancellation

**Implementation complete. Live end-to-end verification remains pending.** The cancellation flow uses the existing authenticated patient token and owned appointment lookup. The dashboard shows recent cancellations outside Upcoming, and My Appointments uses its existing Cancelled status, count and filter.

| Validation | Result |
| --- | --- |
| Mocked service tests | 18/18 passed |
| Mocked HTTP regression tests | 113/113 passed |
| Headless responsive layout checks with mocked data | 50/50 passed |
| User-confirmed manual browser tests | 16/16 passed |
| Deployed cancellation RPC contract | Verified using read-only catalog inspection |
| Live cancellation testing readiness audit | Complete |

The deployed RPC takes an appointment UUID, expected version and reason and returns void. It verifies that the caller owns the appointment, that the current version matches, and that the appointment is future Pending or Confirmed with a booked slot and a trimmed 1–500 character reason. The RPC handles the cancellation, slot release, proposal closure, history, audit and notification attempts.

Actual live cancellation and database side-effect verification were deferred with user approval to the authorized final integration testing phase. Pending live checks include cross-account ownership, stale-version rejection, duplicate submission replay, appointment status/version/reason, patient and doctor notifications, booked slot release, appointment history, audit records, and closure of a pending reschedule proposal and release of its held slot where applicable. The approved test environment, isolated synthetic appointments, ordinary test accounts and explicit write authorization are prerequisites. Catalog inspection, mocked tests and manual browser results do not establish those live outcomes.

## Milestone 04 appointment reschedule

**Implementation and manual browser verification complete. Live end-to-end write verification is deferred.** Appointment Details loads the proposal through the existing owned appointment lookup and approved read RPC. Before submission, the service rechecks the appointment version and pending proposal against the reviewed state. It sends the response with the authenticated patient token, then redirects to reload the actual appointment. My Appointments and Dashboard continue to read the current appointment through their existing paths.

| Validation | Result |
| --- | --- |
| Mocked service tests | 18/18 passed |
| Mocked HTTP regression tests | 116/116 passed |
| Headless responsive layout checks with mocked data | 50/50 passed |
| User-confirmed manual browser tests | 29/29 passed |
| Total reported checks | 213/213 passed |
| Deployed read and response RPC contracts | Verified through read-only catalog inspection |

User-confirmed cases TC-27, TC-28 and TC-29 covered display of a live pending proposal and the live Accept and Decline confirmation dialogs. These checks verified the live read and dialog behavior. No live response was submitted.

Actual live acceptance and decline, resulting appointment updates and slot transitions, expiry handling, doctor notifications, appointment history, audit records, cross-account ownership, stale requests and replay remain pending for authorized final integration testing. Use isolated synthetic proposals, approved test accounts and an explicitly authorized environment before executing those checks.

## Milestone 05 notification read status

**Implementation and manual browser verification complete. Live database mutation verification is deferred.** The inbox offers an individual Mark as Read action for unread live notifications. The Patient flow verifies ownership before calling the existing RPC and confirms the read status before reporting success. It redirects to the selected filter and reloads the latest 50 notifications. The dashboard continues to use its existing exact unread count. Development previews remain non-operational.

| Validation | Result |
| --- | --- |
| Mocked service tests | 17/17 passed |
| Mocked HTTP regression tests | 119/119 passed |
| Headless responsive layout checks with mocked data | 50/50 passed |
| User-confirmed manual browser tests, TC-01 through TC-36 | 36/36 passed |
| Total reported executed checks | 222/222 passed |

The browser results verify UI behavior. Tests that exercise a submitted update used mocked data. Actual notification mutation, `read_at` timestamp verification, post-submission filter preservation, unread count reduction, duplicate replay, cross-account ownership enforcement and live RPC failure handling remain pending for authorized final integration testing.

Mark All as Read remains disabled until an approved atomic bulk notification RPC is available.

## Milestone 06 published consultation history and details

**Implementation complete. Manual browser and authorized live fixture verification remain pending.** The history page reads the paginated history RPC, calculates counts from the returned published records, and links by consultation UUID. Details validate the UUID, confirm it is present in the owned history RPC, and fetch the latest published summary through the read-only summary RPC. The dashboard's obsolete availability notice was removed because its existing Consultations link now leads to the integrated history.

Read-only catalog inspection confirmed that `list_patient_consultations()` takes no parameters and projects completed, owned consultations with a published version. `get_patient_consultation_summary(consultation uuid)` returns the highest published version as JSONB with prescriptions ordered by display order. Both RPCs are stable security-definer functions with fixed empty search paths, authenticated execution, anonymous exclusion, and patient ownership derived from the session. The content is normalized to patient-facing fields. Responses use private, no-store caching, and the application does not read raw clinical tables or store summaries in the session.

Live history counts apply to completed consultations with published summaries. The RPC does not expose unpublished consultations or doctor, clinic, service, diagnosis or appointment-reference fields. The Unavailable filter can therefore return no matches on the live page. Foreign, nonexistent and unpublished details share a safe unavailable response. The preview retains the sample unavailable-summary state.

| Automated validation | Result |
| --- | --- |
| Mocked service tests | 22/22 passed |
| Mocked HTTP regression tests | 122/122 passed |
| Headless layout checks with mocked data at five widths | 50/50 passed |

The audit queried catalog metadata only. No consultation fixtures or medical records were read or written. Verify real published-summary selection, optional fields and prescription rendering, a newer unpublished version remaining hidden, and cross-account denial using separately authorized synthetic patients and consultations. Include an approved owned consultation with no published version and a second linked account for the access checks.

## Milestone 06A Patient layout standardization

**Implementation and manual browser verification complete.** All ten Patient pages use the centralized Patient shell with the existing dashboard layout. The shell displays the authenticated patient's name and initials, the Patient role, an inbox link with the exact unread count when available, and a profile dropdown with My Profile and CSRF-protected POST logout. The six sidebar destinations, active navigation, breadcrumbs and mobile drawer are preserved. Patient-specific styling and markup remove the duplicate sidebar identity and logout.

| Validation | Result |
| --- | --- |
| Mocked service tests | 22/22 passed |
| Mocked HTTP regression tests | 124/124 passed |
| Headless responsive browser checks with mocked data at 1440, 1024, 768, 390 and 320 px | 50/50 passed |
| User-confirmed manual browser tests, TC-01 through TC-44 | 44/44 passed |
| Total reported checks | 240/240 passed |
| Failed checks | 0 |
| Pending Milestone 06A manual tests | 0 |

TC-42 passed in the signed-in browser. The preview header retained the actual authenticated identity while the page displayed labelled fictional preview content. The manual browser tests verified the layout and its interactions. Previously deferred live backend integration and database security tests remain pending. Migration reconciliation also remains pending. The resolver remains tracked with its original contents, and this milestone did not perform database writes or migration operations.

## Milestones 07A and 07B bulk notification read status

The 07A read-only catalog audit found the individual `mark_doctor_module_notification_read(notification uuid)` RPC and no atomic bulk equivalent. The inbox uses recipient-scoped reads and has no authenticated direct UPDATE grant. The 07B catalog recheck confirmed that `doctor_internal.role()` reads the authenticated account role and calls `public.has_application_access()`, which checks account status, password restrictions and the session floor where applicable.

**Local implementation and mocked validation complete. Live bulk marking remains disabled pending deployment and verification.** The provisional migration `20261130000000_mark_patient_notifications_read.sql` defines the no-argument, Patient-only `public.mark_patient_notifications_read() RETURNS bigint` RPC. It derives ownership from `auth.uid()` and runs one atomic UPDATE on unread rows. Already-read timestamps are preserved. The migration version was unused in the available Git refs and deployed ledger, and the RPC name was unused in the deployed catalog. Confirm the version with the team before deployment.

The server-side capability flag `CLINIC_PATIENT_BULK_NOTIFICATION_READ_ENABLED` defaults off. Set it to the exact value `1` only after an approved database deployment and separate activation approval, or in an isolated mocked test environment. The application checks the flag on both form rendering and submission and never probes availability by calling the mutation. The inbox issues an account-bound single-use token when the feature is enabled and the global unread count is positive. A CSRF-verified POST consumes the token before calling the RPC and redirects with HTTP 303 to the original allowlisted filter. Uncertain results produce a confirmation warning without automatic retry.

The inbox keeps the latest 50 records and distinguishes in-view totals from the global unread count used by the button and the topbar. Bulk marking covers the entire owned inbox. Refreshed counts may remain positive when a notification arrives concurrently. Individual marking and preview isolation remain in place.

| Automated validation | Result |
| --- | --- |
| Checked-in mocked bulk service tests (`tests/patient-bulk-notifications.php`) | 16/16 passed |
| Mocked HTTP regression tests, including eight bulk cases | 130/130 passed |
| Headless browser checks across ten pages and five widths | 50/50 passed |

Before deployment, use an approved disposable database with two synthetic Patient accounts, a synthetic non-Patient account, and fixtures for zero, mixed and more than 50 unread notifications. Verify the function owner, empty search path, effective authenticated/anonymous/service-role execution, absence of direct UPDATE grants, role and ownership isolation, preservation of already-read timestamps, and exact affected counts including zero on repeat. Use isolated transactions to verify atomicity, concurrent arrival, and representative inbox volume and lock duration. These database tests were not executed.

The team must approve the canonical migration chain and version. Shared migration application, ledger repair, flag activation and live mutation testing each require explicit approval. No shared writes, fixture creation or migration application took place. Resolver reconciliation and all previously deferred live integration and access-control tests remain pending.

## Milestone 07C isolated PostgreSQL validation

The checkout and live remote tip matched at `af79f143e0c7c2a2ab84bf9fba4581489a2d936e` on `feature/patient`. The branch was 0 ahead and 0 behind its tracking ref, and the index was clean. The five pending Milestone 07B files were retained. Only this report was edited in 07C.

### Environment and migration

| Check | Evidence |
| --- | --- |
| Local engine | Docker Desktop 4.100.1, client and server 29.9.3, `desktop-linux` via the local named pipe `dockerDesktopLinuxEngine`, Linux on WSL 2, 20 CPUs and 7.605 GiB. Initial inventory showed zero containers and zero images. |
| Container | `clinic-patient-bulk-07c`, ID `c88679d0a21a9f0e45d7d5198a81782c411efab81dbab1c26580e5ad9368b149`, official `postgres:17.12` from digest `sha256:97fb53376be3e4fb1a8a61421daa69dcc3bf2fa39bda3259f5245f9a455af1a9`. |
| Isolation | Inspect showed network mode `none`, port bindings `{}`, and a single tmpfs at `/var/lib/postgresql/data`. PostgreSQL TCP listeners were disabled. Fixtures were synthetic. The local container received zero shared credentials. |
| Connection before test SQL | `docker exec` with psql over `/var/run/postgresql` returned database `patient_bulk_07c`, user `postgres`, NULL `inet_server_addr()`, and version `17.12 (Debian 17.12-1.pgdg13+1)`. |
| Candidate | `20261130000000_mark_patient_notifications_read.sql` applied successfully to the disposable database as supplied. Its SHA-256 was `A9F25AB2CFB6F1D26E643E88F216B90E5ECF8DC83EFCAB85F94204BE679E5B3A`. The version stays provisional. |
| Resolver | SHA-256 matched `DC4393CF05AC2689A32BFCF48561B81B7CC709FDEBCE3F633ED736FEAC807107`. Canonical migration ordering and ledger reconciliation remain pending. |

The harness used the project definitions for `user_accounts`, its trigger, RLS and grants, `public.has_application_access()`, `doctor_internal.role()`, and `notifications` with its constraints, indexes, recipient SELECT policy and authenticated SELECT grant. The existing individual RPC came from the workflow migration, with its authenticated execution grants modeled from the approved Doctor rules. The harness used a UUID-only `auth.users` table, a claim-reading `auth.uid()` shim, and local NOLOGIN roles, including a service role with BYPASSRLS. It used the local `postgres` installation owner and explicitly set the caller role and claims for permission tests. A fixture extraction error was corrected before candidate application. The full migration chain remains pending canonicalization and was outside this validation.

### DB-01 through DB-30

The prior report recorded the cases in ranges. The individual rows below map those ranges to the assertions executed in this run.

| Case | Expected | Actual | Result |
| --- | --- | --- | --- |
| DB-01 | Candidate executes and function exists | Committed and resolved in catalog | Passed |
| DB-02 | Zero arguments, bigint return | Catalog matched | Passed |
| DB-03 | Local migration owner is postgres | postgres | Passed |
| DB-04 | SECURITY DEFINER enabled | Enabled | Passed |
| DB-05 | Empty search_path | `search_path=""` | Passed |
| DB-06 | Authenticated EXECUTE, no PUBLIC EXECUTE | Matched | Passed |
| DB-07 | Anon denied even with a Patient claim | SQLSTATE 42501 | Passed |
| DB-08 | Service role denied even with a Patient claim | SQLSTATE 42501 | Passed |
| DB-09 | Active Patient accepted with empty inbox | 0 | Passed |
| DB-10 | Missing identity denied | SQLSTATE 42501 | Passed |
| DB-11 | Inactive Patient denied | SQLSTATE 42501 | Passed |
| DB-12 | Doctor denied | SQLSTATE 42501. Additional checks denied a password-change-required Doctor and a synthetic Auth user without an account. | Passed |
| DB-13 | Receptionist denied | SQLSTATE 42501 | Passed |
| DB-14 | Admin denied | SQLSTATE 42501 | Passed |
| DB-15 | Mixed inbox returns three affected rows | 3 | Passed |
| DB-16 | All three changed rows marked read | 3 | Passed |
| DB-17 | Three new timestamps set consistently | 3 non-null timestamps, 1 distinct value | Passed |
| DB-18 | Pre-existing read timestamp preserved | Original date retained | Passed |
| DB-19 | Other Patient's two rows stay unread | 2, both timestamps NULL | Passed |
| DB-20 | Doctor's notification stays unread | 1, timestamp NULL | Passed |
| DB-21 | Repeated call returns zero | 0 | Passed |
| DB-22 | Single unread returns one | 1 | Passed |
| DB-23 | Single unread receives a timestamp | Read with non-null timestamp | Passed |
| DB-24 | Bulk action reaches 125 unread rows | 125 | Passed |
| DB-25 | All 125 rows are read and timestamped | 125 | Passed |
| DB-26 | Forced update failure leaves three original unread rows | 3 unread, timestamps NULL | Passed |
| DB-27 | Insert committed after the bulk statement starts stays unread until the next call | First call returned 1. Concurrent writer saw the original row unread and inserted a new row before releasing the synchronization lock. After the first call the original was read and the arrival was unread. The second call returned 1. | Passed |
| DB-28 | Measure representative update, access plan and locking | RPC returned 500 in 11.901 ms with 50,000 other-recipient rows still unread. The equivalent UPDATE used a bitmap scan on `notification_inbox` and took 7.881 ms under EXPLAIN ANALYZE. A granted relation RowExclusiveLock was observed before commit. Lock hold duration and production workload behavior remain unmeasured. | Partial |
| DB-29 | Existing individual RPC still marks own row and leaves foreign row unread | Both matched as authenticated caller | Passed |
| DB-30 | Inbox RLS and ACLs match baseline, foreign read hidden and direct UPDATE denied | Policy, RLS flags, table and column ACLs, and individual RPC definition, owner and ACL matched. Caller saw only own row. Direct UPDATE returned 42501. | Passed |

**Totals** — 29 passed, 0 failed, 1 partial, 0 blocked. The first DB-27 result comparator expected a Boolean from the void-returning `pg_advisory_lock` call. The corrected rerun confirmed the same row outcomes and passed. DB-28 timings are single local observations.

### Regression, limitations and approvals

| Validation | Result |
| --- | --- |
| Historical automated | 196/196 passed, comprising 16 mocked service, 130 mocked HTTP and 50 mocked responsive-browser checks |
| Historical manual browser | 38/38 passed |
| Historical total | 234/234 passed |
| Newly rerun bulk service mocks | 16/16 passed |
| PHP lint | Passed for `app/services/patient-service.php`, `public/patient/notifications.php`, and `tests/patient-bulk-notifications.php` |

The feature flag remained effectively off. The local process and .env had no enabling setting and the implementation enables it only for an explicit `1`. Supabase Auth, PostgREST, HTTP integration, the deployed owner and grants, and shared performance remain outside this PostgreSQL harness. The local grant and RLS checks establish preservation against the modeled baseline.

Next, obtain team agreement on the canonical migration version and resolver ledger reconciliation, then obtain approval for isolated Supabase Auth/PostgREST integration with synthetic accounts. Shared migration application, remote test writes, ledger repair and flag activation each require explicit approval. Milestone 08 remains pending.

The verified disposable container was stopped and removed by ID. A filtered inventory confirmed its absence. Its only mount was tmpfs, so there were no anonymous volumes to remove. The pulled image was retained.

## Milestone 07C final validation

The local branch, tracking ref and live remote tip matched at `af79f143e0c7c2a2ab84bf9fba4581489a2d936e`. The index was empty and the five expected pending paths were present. The earlier automated, browser and service rerun counts remain 196/196, 38/38 and 16/16, respectively.

### Original test traceability

The original “Start Phase 2 – Milestone 07C” instructions supplied all 30 assertions. The executed IDs below refer to the preceding report, whose numbering is preserved. “Final DB-28” refers to the new benchmark.

| Original ID | Original assertion | Executed evidence |
| --- | --- | --- |
| DB-01 | Migration applies | DB-01 |
| DB-02 | RPC signature | DB-02 |
| DB-03 | Correct owner | DB-03, local install owner |
| DB-04 | SECURITY DEFINER | DB-04 |
| DB-05 | Empty search path | DB-05 |
| DB-06 | Authenticated execution grant | DB-06 and successful call in DB-09 |
| DB-07 | Anonymous denied | DB-07 |
| DB-08 | Service role denied | DB-08 |
| DB-09 | Unauthenticated denied | DB-10 |
| DB-10 | Authorized Patient allowed | DB-09 and DB-15 |
| DB-11 | Patient without application access denied | DB-11, inactive Patient |
| DB-12 | Doctor denied | DB-12 |
| DB-13 | Receptionist denied | DB-13 |
| DB-14 | Admin denied | DB-14 |
| DB-15 | Multiple unread updated | DB-15 and DB-16 |
| DB-16 | Single unread updated | DB-22 and DB-23 |
| DB-17 | Zero unread returns zero | DB-09 and DB-21 |
| DB-18 | Mixed read and unread | DB-15 through DB-18 |
| DB-19 | Accurate affected count | DB-15, DB-21, DB-22 and DB-24 |
| DB-20 | Existing timestamps preserved | DB-18 |
| DB-21 | New timestamps valid | DB-17, DB-23 and DB-25 |
| DB-22 | Patient B unchanged | DB-19 |
| DB-23 | Other role unchanged | DB-20 |
| DB-24 | Repeated call returns zero | DB-21 |
| DB-25 | More than 50 updated | DB-24 and DB-25 |
| DB-26 | Failure leaves no partial updates | DB-26 |
| DB-27 | Concurrent arrival and statement visibility | DB-27 |
| DB-28 | Representative performance | DB-28 and final DB-28 below |
| DB-29 | Individual RPC unchanged | DB-29 and DB-30 definition and ACL comparison |
| DB-30 | RLS and direct UPDATE permissions unchanged | DB-30 |

All 30 original assertions now have local evidence. The earlier application-access test exercised an inactive account against the baseline helper. The later Auth migration's `password_session_floor` and actual Auth-issued session handling remain untested. The local performance result also leaves hosted behavior and any application latency target unverified. Auth, PostgREST, PHP live integration and end-to-end browser behavior remain planned below.

### Final DB-28 — Passed in the disposable harness

The recreated `clinic-patient-bulk-07c` used official PostgreSQL `17.12 (Debian 17.12-1.pgdg13+1)`. Docker inspection confirmed network `none`, empty port bindings and one tmpfs mount, with TCP listeners disabled. The verified socket target returned `patient_bulk_07c`, `postgres`, and NULL server address. The prior minimal-schema definitions and candidate SQL were reused with synthetic fixtures.

Each size had 50,000 unrelated unread rows. The harness ran VACUUM ANALYZE per size, executed one rollback-wrapped `EXPLAIN (ANALYZE, BUFFERS)` of the equivalent UPDATE, then ran five RPC samples in separate connections as authenticated with a synthetic Patient claim. Each sample rolled back to restore unread state. A server clock bracketed the RPC and measured elapsed time from BEGIN to the pre-rollback observation. These intervals exclude Docker or psql process startup and the final rollback command. The separate contention run below brackets transaction completion. All values are milliseconds.

| Expected owned unread | Affected in each run | RPC samples | RPC median / max | BEGIN to pre-rollback median / max | Equivalent UPDATE time and access plan |
| ---: | ---: | --- | --- | --- | --- |
| 100 | 100 | 2.889, 2.814, 3.016, 2.669, 2.776 | 2.814 / 3.016 | 4.395 / 4.462 | 1.298, index scan |
| 500 | 500 | 9.867, 8.972, 10.044, 11.250, 8.931 | 9.867 / 11.250 | 11.551 / 12.754 | 6.888, bitmap index + bitmap heap scan |
| 1,000 | 1,000 | 18.042, 20.587, 27.018, 16.650, 16.371 | 18.042 / 27.018 | 19.696 / 28.704 | 10.610, bitmap index + bitmap heap scan |
| 5,000 | 5,000 | 73.374, 71.184, 75.667, 86.440, 110.129 | 75.667 / 110.129 | 77.348 / 111.678 | 60.167, bitmap index + bitmap heap scan |

Every plan used `notification_inbox` on `recipient_id` and applied `NOT is_read` as a filter. The 100-row plan used an index scan. The larger plans rechecked the recipient condition on the heap, with 14, 18 and 83 exact heap blocks, respectively. The UPDATE shared-buffer hits were 1,613, 8,105, 15,825 and 80,504. All 50,000 unrelated rows were still unread after the benchmark.

Three independent sessions measured contention on the 5,000-row fixture. The holder authenticated and updated 5,000 rows in 77.699 ms, then deliberately stayed in its transaction until the waiter was blocked and a two-second observation window elapsed. The server timestamps before and after COMMIT bracketed total holder transaction time at **2,113.130–2,114.546 ms**. The lock holding interval was bounded at **2,030.319–2,109.434 ms**, using RPC completion and pre-COMMIT for the lower bound and pre-RPC and post-COMMIT for the upper bound. The release instant fell inside the COMMIT bracket. This is an observed bound for the intentionally held transaction.

Both sessions had granted relation `RowExclusiveLock` entries. The waiting session had a granted tuple `ExclusiveLock` and an ungranted transaction-ID `ShareLock`, with wait event `Lock/transactionid`. `pg_blocking_pids()` identified the holder. The second bulk call took 2,036.252 ms end to end and returned zero after the first committed. With a 250 ms lock timeout, the unrelated Patient's read returned 50,000 rows in 478.860 ms and its individual RPC updated its own row in 2.078 ms while the waiter was still blocked. The read's elapsed time includes scanning and policy evaluation, and no unrelated latency baseline was collected. Early contention attempts timed out before capture. The successful run restored unread fixtures and gated the waiter on the holder's post-update state.

The tmpfs, compact fixtures, warmed runs, single host and deliberate lock holding limit extrapolation. No production throughput or latency guarantee follows. No migration optimization was needed for the tested cases. Updated totals are **30 passed, 0 failed, 0 partial, 0 blocked** for the isolated PostgreSQL scope.

### Isolated Supabase readiness and proposed commands

The cached CLI is 3.4.0. Docker Desktop Linux engine 29.9.3 is available with 7.605 GiB assigned. Windows reported about 15.70 GiB visible RAM and 1.81 GiB free at inspection. C: had 11.43 GiB free. The Docker VM filesystem reported 954 GiB available on a virtual filesystem. The physical host disk and actual Docker disk-image location are the practical capacity checks. Plan for roughly 4 GiB of free host RAM and 20 GiB of free disk before a cold pull as conservative planning headroom. Recheck usage, Docker storage location and free space before approval to start.

The repository has no `supabase/config.toml`. The CLI lists the hosted project as unlinked here. The repository .env contains Supabase URL, API key, timeout and password-change-related variable names. Values were omitted. The process had no matching Supabase or Patient flag variables, and the normal app flag remained effectively off. No TCP listeners were observed on 55420–55439 or 18087 in the final Windows check. Reserve and recheck 55421 for the gateway, 55422 for PostgreSQL, 55420 for the shadow DB, and 18087 for PHP. Assign any retained optional service a free port within that range.

After approval, use a fresh shell without shared credentials, create a workspace outside the repository, and use a project ID such as `clinic-patient-int-07c-<unique-suffix>`. Restrict host access to loopback, using host firewall rules or a dedicated isolated VM if CLI port bindings are broader, and verify the binding and reachability. Use a generated local config, set the DB major to 17, disable seed auto-load and optional services, and retain PostgreSQL, GoTrue, PostgREST and Kong. Validate config before starting. Proposed PowerShell sequence, pending approval:

```powershell
$work = Join-Path ([IO.Path]::GetTempPath()) ('clinic-patient-int-07c-' + [guid]::NewGuid().ToString('N').Substring(0,12))
New-Item -ItemType Directory -Path $work
npx.cmd --offline supabase@3.4.0 init --workdir $work
# Edit the generated config and verify ports, project ID, host isolation and free resources.
$startOutput = npx.cmd --offline supabase@3.4.0 start --workdir $work -x realtime,storage-api,imgproxy,mailpit,postgres-meta,studio,edge-runtime,logflare,vector,supavisor 2>&1
if ($LASTEXITCODE) { throw "Local stack startup failed. Inspect captured output privately." }
npx.cmd --offline supabase@3.4.0 db query --workdir $work --read-only "select current_database(), current_setting('server_version')"
# Verify the local stack and explicitly target it when loading reviewed schema and fixtures.
npx.cmd --offline supabase@3.4.0 db query --workdir $work --file (Join-Path $work 'reviewed-local-schema.sql')
```

Use real `auth.users`, `auth.uid()`, `auth.jwt()` and `auth.sessions` from the local stack. Prepare a reviewed schema slice ordered as account foundation and session-floor changes, required role helper, inbox schema/indexes/RLS/ACLs, individual RPC and its ACL, then the unchanged candidate. Use local Auth Admin only for synthetic fixture provisioning and obtain normal user tokens through GoTrue sign-in. Keep local keys and tokens in the isolated runner, out of logs and source. Use a separate temporary PHP copy or explicit process-only configuration with a verified loopback Supabase URL, matching local keys and no copied repository .env. Run PHP on `127.0.0.1:18087`; enable the bulk flag only for that test process and repeat the disabled case with `0`. Never link this workspace to the shared project.

The full chain has Auth, Storage, scheduling/clinical schema, `btree_gist` and `pg_cron` dependencies. The slice includes the latest reviewed account-access contract and notification dependencies. Shared schema and PHP auth contracts stay intact. After tests, target this exact workspace for cleanup using the CLI's local stop procedure and verify the selected stack and test volumes before removal.

### Proposed integration tests

All 27 are planned. Verify HTTP responses and database side effects independently against synthetic fixtures. Use two Patients, an inactive Patient, Doctor, Receptionist and Admin, and distinct unread and already-read events.

| Test | Expected evidence |
| --- | --- |
| INT-01 | Local GoTrue password sign-in succeeds for the synthetic Patient |
| INT-02 | Local issuer, expiry, authenticated role, subject and session match the signed-in Patient |
| INT-03 | Authenticated POST to the actual PostgREST RPC returns success |
| INT-04 | Raw wire value is a JSON integer scalar and PHP accepts the decoded count |
| INT-05 | Multiple owned unread rows change and the returned count matches the exact delta |
| INT-06 | Patient B remains unread and hidden from Patient A's queries |
| INT-07 | Doctor JWT denied with zero row changes |
| INT-08 | Receptionist JWT denied with zero row changes |
| INT-09 | Admin JWT denied with zero row changes |
| INT-10 | Inactive Patient JWT denied. Add a separate active-Patient session-floor case using too-old and fresh local sessions. |
| INT-11 | Anonymous API access cannot execute the RPC |
| INT-12 | Local service-role credentials cannot execute the RPC |
| INT-13 | PHP PatientService uses the Patient token and parses the real PostgREST response |
| INT-14 | Invalid or missing CSRF yields no mutation. Valid POST succeeds. |
| INT-15 | Replay of a consumed one-time form token leaves a newly inserted probe row unread |
| INT-16 | Successful POST returns HTTP 303 with an allowlisted inbox location |
| INT-17 | All filter survives redirect and shows correct states |
| INT-18 | Unread filter survives redirect and excludes updated rows |
| INT-19 | Read filter survives redirect and includes updated rows |
| INT-20 | Global badge and visible unread count refresh from the database |
| INT-21 | At least 125 owned unread rows update despite the 50-row display limit |
| INT-22 | Empty unread inbox RPC returns JSON `0` and PHP handles no-op feedback |
| INT-23 | Coordinate a separate insert while the RPC is waiting. The arrival stays unread and the refreshed badge reflects it. |
| INT-24 | Individual Mark as Read updates one owned row with its normal redirect |
| INT-25 | Authenticated loopback development preview stays labelled and performs no local database mutation |
| INT-26 | Explicit flag `0` suppresses the action and prevents mutation on direct POST |
| INT-27 | Local gateway fault injection covers pre-execution failure and lost response after commit. Verify safe feedback, no automatic retry and actual row state. |

### Migration reconciliation decision report

The pinned CLI verified `healthcare-development` (`xkpikqcytpfjezzgaxgf`, dashboard classification production) before querying ledger and catalog metadata read-only. The current ledger still has 14 entries, with two same-version auth entries and twelve legacy versions recorded under different timestamps. The prior fingerprint table above remains the mapping evidence. Appointment and Patient consultation migrations now exist in the current Patient HEAD under authored versions `20261127000004` and `20261127000005`, while the shared ledger uses `20261127065116` and `20261127065348`. The prior paragraph about their absence describes the older audited HEAD. The current checkout has both Admin monitoring and the resolver under `20261128000000`, and cached main also has both. The remote ledger has neither that version nor the candidate version. The catalog returns resolver present and bulk RPC absent. The earlier definition comparison remains the evidence for resolver equivalence.

Proposed canonical dependency order is Auth foundation and staff session controls, Doctor foundations and workflow/projection/storage rules, availability and scheduling/consultation follow-ups, then the independently reviewed Admin and resolver changes under distinct team-approved versions, then the candidate bulk migration once its account/role/inbox prerequisites and version are accepted. Review cross-branch sources and unmatched media-worker, consultation and monitoring objects with their owners before assigning timestamps. Keep already-applied equivalent SQL separate from missing DDL when deciding between a future ledger action and an actual migration. Preserve the original resolver artifact and confirm fresh candidate-version availability after any team decision.

Authentication, Doctor/scheduling/consultation, Admin, Patient and database maintainers must agree on source ownership, the canonical map and the recovery plan. Explicit approval is needed to create the proposed local stack and exercise synthetic integration. Any shared migration, write test, ledger repair or flag activation requires its own separate approval. The normal feature remains off. Milestone 08 was not started.

Cleanup verified removal of only the benchmark container and its tmpfs. The cached PostgreSQL image was retained.

## Milestone 07D.1 resource preflight

**Blocked before provisioning.** On 30 November 2026, `feature/patient`, its tracking ref and the live remote tip matched `af79f143e0c7c2a2ab84bf9fba4581489a2d936e`. The index was empty and exactly the five expected pending paths were present.

| Check | Finding |
| --- | --- |
| Windows physical memory | 15.70 GiB visible, 4.36 GiB available. The snapshot met the 4 GiB planning target. |
| Docker Linux VM | Engine 29.9.3. 7,974,764 KiB total and 7,255,512 KiB available, approximately 7.61 and 6.92 GiB. About 0.69 GiB was outside MemAvailable at inspection. No containers were present, so there was no per-container memory usage. |
| Docker storage | The data VHDX was at `C:\Users\apira\AppData\Local\Docker\wsl\disk\docker_data.vhdx` and occupied 2.10 GiB. C: had 11.47 GiB free of 243.00 GiB, falling 8.53 GiB below the 20 GiB planning target. D: and E: had 7.19 and 2.00 GiB free respectively. |
| Docker inventory | Zero containers, zero local volumes and zero build cache. The sole cached image was `postgres:17.12` at 671.3 MB. The per-image download and unpacked sizes for the CLI-selected stack were unverified. The preflight stopped before image pulls. |
| Supabase CLI and service plan | Cached CLI 3.4.0. Local help confirmed `--workdir` and `--exclude`, including the service names in the 07C proposal. The intended minimum is the CLI-managed PostgreSQL, GoTrue, PostgREST, Kong and any mandatory dependencies. The RAM and disk figures are practical planning targets. |
| Local ports and isolation | No Windows TCP listeners were observed on 55420–55439 or 18087. There was no temporary endpoint to check for loopback binding or database isolation. Both checks remain prerequisites for the eventual stack. |

### Integration status

**0 passed, 0 failed, 0 partial, 27 blocked.** The resource gate blocked every test before execution. The 07C expected results still apply.

| Cases | Result |
| --- | --- |
| INT-01, INT-02, INT-03, INT-04, INT-05, INT-06 | Blocked. Real Auth, RPC serialization and data isolation await the local stack. |
| INT-07, INT-08, INT-09, INT-10, INT-11, INT-12 | Blocked. Real caller denial tests await local Auth and PostgREST. |
| INT-13, INT-14, INT-15, INT-16, INT-17, INT-18, INT-19, INT-20 | Blocked. PHP, POST protections, redirects, filters and counts await an isolated PHP instance. |
| INT-21, INT-22, INT-23, INT-24, INT-25, INT-26, INT-27 | Blocked. Volume, zero-count, concurrency, individual marking, preview, flag and fault-injection tests await the isolated environment. |

The real Auth session-floor and revoked or invalidated session checks are also blocked and sit outside the INT-01–27 tally. Before fixture provisioning, compare the actual account constraints with the requested password-change-required Patient state. The repository account constraint permits mandatory password change for Doctor and Receptionist. Use the supported staff fixture and a Patient with old and fresh sessions against the session floor if the reviewed local schema preserves that constraint. Record an unsupported Patient fixture explicitly.

No temporary workspace, services, PHP instance, browser URL, schema or accounts were created. There are no test resources to clean up or keep running for manual review. The local flag remains off by default. The previous 196/196 automated, 38/38 manual browser, 30/30 plain PostgreSQL and 16/16 mocked service results remain separate. Previously deferred live tests remain pending.

The readiness report was the only file edited. Both migration hashes matched the prior baseline. The resolver SHA-256 was `DC4393CF05AC2689A32BFCF48561B81B7CC709FDEBCE3F633ED736FEAC807107` and the candidate SHA-256 was `A9F25AB2CFB6F1D26E643E88F216B90E5ECF8DC83EFCAB85F94204BE679E5B3A`. The candidate remains provisional and shared ledger and reconciliation findings carry forward from 07C.

Free at least 8.53 GiB more on C: to reach the planning target, or arrange a separately approved Docker storage move to a drive with adequate capacity. Then recheck host RAM, disk and ports, verify endpoint isolation and resume under the conditional local-only approval. Shared migration work, ledger repair and shared activation still require separate approvals.

### 07D.1 resume — blocked on listener isolation

Resource preflight passed. Windows reported 5.095 GiB available of 15.700 GiB RAM, and C: had 58.082 GiB free. D: and E: had 8.474 GiB and 2.003 GiB free. Docker Desktop Linux Engine 29.9.3 reported about 7.61 GiB total and 6.88 GiB available. The C: data VHDX remained at `C:\Users\apira\AppData\Local\Docker\wsl\disk\docker_data.vhdx` and was 2.13 GiB. The baseline had zero containers and volumes, and one 671.3 MB PostgreSQL image. Ports 55420–55439 and 18087 were free. The checkout, tracking ref and live remote matched the expected commit and only the five expected pending paths were present.

The npm cache no longer contained the pinned CLI. The same CLI 3.4.0 was restored, then used to init an unlinked temporary workspace outside the repository and start the approved minimal configuration on a dedicated bridge. The network inspection confirmed `com.docker.network.bridge.host_binding_ipv4=127.0.0.1`. Docker nevertheless registered the PostgreSQL host binding without a HostIp, and the effective bindings were `0.0.0.0:55422` and `[::]:55422`. Therefore the database endpoint was briefly published beyond loopback. No repository schema, bulk migration, synthetic accounts or fixtures were loaded. No PHP server was started. GoTrue, PostgREST and Kong images were downloaded, but no running services other than the temporary PostgreSQL container were observed. The CLI also pulled a Realtime image even though Realtime was excluded from the service configuration.

Startup was terminated and the exact temporary PostgreSQL container, volume and dedicated bridge were removed. Final inventory showed zero containers and volumes, and no TCP listeners on 55421, 55422 or 18087. Images were retained. Docker reported 3.141 GB for six images after cleanup, up from 671.3 MB. The data VHDX was 4.57 GiB and C: had 55.074 GiB free. Full-stack memory usage was unavailable because startup stopped at the isolation check. The isolated PHP copy excluded dotenv files and never ran. The normal feature flag stayed off.

| Case | Scope | Result |
| --- | --- | --- |
| INT-01 | GoTrue Patient login | Blocked before execution |
| INT-02 | Patient token validation | Blocked before execution |
| INT-03 | PostgREST bulk RPC | Blocked before execution |
| INT-04 | Bigint response serialization | Blocked before execution |
| INT-05 | Multiple owned unread updates | Blocked before execution |
| INT-06 | Cross-patient isolation | Blocked before execution |
| INT-07 | Doctor denial | Blocked before execution |
| INT-08 | Receptionist denial | Blocked before execution |
| INT-09 | Admin denial | Blocked before execution |
| INT-10 | Inactive Patient denial | Blocked before execution |
| INT-11 | Anonymous denial | Blocked before execution |
| INT-12 | Service-role denial | Blocked before execution |
| INT-13 | PHP PatientService | Blocked before execution |
| INT-14 | CSRF protection | Blocked before execution |
| INT-15 | Single-use replay protection | Blocked before execution |
| INT-16 | HTTP 303 | Blocked before execution |
| INT-17 | All filter | Blocked before execution |
| INT-18 | Unread filter | Blocked before execution |
| INT-19 | Read filter | Blocked before execution |
| INT-20 | Global unread count | Blocked before execution |
| INT-21 | More than 50 unread | Blocked before execution |
| INT-22 | Zero unread result | Blocked before execution |
| INT-23 | Concurrent arrival | Blocked before execution |
| INT-24 | Individual marking | Blocked before execution |
| INT-25 | Preview isolation | Blocked before execution |
| INT-26 | Disabled feature flag | Blocked before execution |
| INT-27 | Failure and uncertain response | Blocked before execution |

**0 passed, 0 failed, 0 partial, 27 blocked.** Real Auth session-floor and invalidation checks are also blocked. Manual browser testing has no running endpoint or synthetic login. The 264 previously recorded checks are separate.

Both migration hashes matched their baseline, and no project migration ran. The resolver SHA-256 was `DC4393CF05AC2689A32BFCF48561B81B7CC709FDEBCE3F633ED736FEAC807107`. The candidate remains provisional. The readiness report was the only repository path edited.

The next setup must enforce loopback binding at publication or run in a separately isolated local environment. Verify the actual host bindings before loading schema or launching PHP. Shared deployment, ledger reconciliation, and feature activation retain their separate approval requirements.

The temporary workspace and its PHP copy were also removed.

### 07D.1 listener isolation resolved and integration completed

The local and live remote tips matched `af79f143e0c7c2a2ab84bf9fba4581489a2d936e` on `feature/patient`. The index was empty and exactly the five expected pending paths were present. Preflight found 5.059 GiB available of 15.700 GiB Windows RAM, 55.301 GiB free on C:, and Docker Desktop Linux Engine 29.9.3 with 7.61 GiB assigned and 6.92 GiB available. Docker Compose was 5.7.1, the planned local ports were free, and inventory showed six cached images at 3.141 GB and zero containers and volumes. Docker storage remained on C:.

#### Listener root cause and replacement

The pinned Supabase CLI 3.4.0 help exposes `--network-id` and a work directory option. The documented config exposes service port numbers, and the documented loopback recipe relies on a Docker bridge default. No explicit published HostIp setting was found in the reviewed CLI configuration or help for this command. The previous database container recorded an empty `HostIp` request in `HostConfig.PortBindings`. The engine resolved it to IPv4 and IPv6 wildcard listeners despite the inspected bridge default. The observed failure was in effective publication of the unspecified host address. The exact Docker Desktop forwarding internals were outside this test. [Supabase CLI config](https://supabase.com/docs/guides/local-development/cli/config) · [Supabase local development instructions](https://supabase.com/docs/guides/local-development)

A temporary Docker Compose project outside the repository used the compatible cached Supabase images and service ports below. It had a project-scoped bridge, a disposable PostgreSQL volume, randomly generated local credentials, and a read-only Kong route configuration generated inside the temporary workspace. Kong used key authentication on the local Auth and PostgREST routes. PostgreSQL and the other private services had no host publication. [Official Supabase Compose reference](https://github.com/supabase/supabase/blob/master/docker/docker-compose.yml)

| Service | Image version | Container port | Host binding |
| --- | --- | --- | --- |
| PostgreSQL | `supabase/postgres:17.12.0.002` | 5432 | None |
| GoTrue | `supabase/gotrue:v2.198.0` | 9999 | None |
| PostgREST | `supabase/postgrest:v16.6` | 3000 | None |
| Kong | `supabase/kong:2.8.1` | 8000 | `127.0.0.1:55421` |

Resolved Compose JSON showed `127.0.0.1:55421:8000` as the sole publication before startup. All four inspected containers joined only the dedicated Compose bridge. Both Docker binding fields agreed on the sole Kong mapping. Windows showed only `127.0.0.1:55421` on the checked gateway/database ports. TCP probes to the host's non-loopback IPv4 addresses could not connect. The database used only its scoped volume and was reached for setup through `docker exec` and its Unix socket, which returned database `postgres`, user `postgres`, NULL server address and PostgreSQL 17.12. GoTrue health returned HTTP 200 through Kong. There were no wildcard host listeners, no host networking, privileged containers or Docker socket mounts, and no shared project link. The only host bind mount was the temporary read-only Kong config.

The local DB image's existing service roles needed the generated local password. Auth and PostgREST started after that local bootstrap correction. Loading project SQL then used both Auth foundation migrations, reviewed excerpts for the Patient profile query, application role helper, notification table/constraints/indexes, RLS and existing individual RPC, followed by the unchanged bulk candidate. Full Doctor, scheduling, clinical, Storage and migration-history dependencies were omitted. This scope tests the reviewed contracts with real `auth.users`, `auth.sessions`, `auth.uid()` and `auth.jwt()`. The restricted fixture was a Doctor because the actual account constraint permits mandatory password change only for staff roles. Patient application-access coverage used an inactive Patient and real old, fresh and revoked sessions.

#### Actual integration results

All cases below refer to the final run. The first run exposed a Compose harness issuer setting and a whitespace-sensitive HTML counter assertion. An explicit local GoTrue issuer and corrected rendered-counter assertions resolved those findings on rerun. No implementation file was edited.

| Case | Result | Actual evidence |
| --- | --- | --- |
| INT-01 | Passed | GoTrue password login returned HTTP 200. |
| INT-02 | Passed | Exact configured issuer, subject, authenticated role and expiry matched. The token resolved a live session and the expected user. |
| INT-03 | Passed | PostgREST bulk RPC returned HTTP 200. |
| INT-04 | Passed | Raw response was JSON integer `3`. |
| INT-05 | Passed | Three owned rows marked read and the prior timestamp stayed unchanged. |
| INT-06 | Passed | Two foreign rows stayed unread and Patient A's API query returned zero foreign rows. |
| INT-07 | Passed | Doctor received HTTP 403 and SQLSTATE 42501, with no change. |
| INT-08 | Passed | Receptionist received HTTP 403 and SQLSTATE 42501, with no change. |
| INT-09 | Passed | Admin received HTTP 403 and SQLSTATE 42501, with no change. |
| INT-10 | Passed | Inactive Patient received HTTP 403 and SQLSTATE 42501, with no change. |
| INT-11 | Passed | Anonymous received HTTP 401 and SQLSTATE 42501, with no change. |
| INT-12 | Passed | Service role received HTTP 403 and SQLSTATE 42501, with no change. |
| INT-13 | Passed | Real PHP login and PatientService changed three rows and displayed success. |
| INT-14 | Passed | Invalid CSRF returned 403 and preserved three unread rows. Valid form posted successfully. |
| INT-15 | Passed | Replay of the consumed form token left a new probe row unread. |
| INT-16 | Passed | POST returned 303 to `/patient/notifications.php?filter=all`. |
| INT-17 | Passed | All filter persisted and rendered read rows. |
| INT-18 | Passed | Unread filter persisted and dropped the updated row. |
| INT-19 | Passed | Read filter persisted and displayed the updated row. |
| INT-20 | Passed | Global and in-view counts refreshed to zero. Topbar unread label went from 3 to 0. |
| INT-21 | Passed | Page displayed 50 of 125 unread rows and the action marked all 125. |
| INT-22 | Passed | Raw JSON zero and PHP no-unread feedback after an intervening successful call. |
| INT-23 | Passed | PostgREST was observed waiting for a separate row-lock holder. It affected one old row, while the concurrent arrival stayed unread and the UI displayed one unread. |
| INT-24 | Passed | PHP individual action changed exactly one owned row, leaving another unread. |
| INT-25 | Passed | Preview was labelled, had no marking forms, and a preview POST returned 400 with no write. |
| INT-26 | Passed | Flag `0` hid bulk action and a direct POST left the unread row alone. |
| INT-27 | Passed | Local fault injection before forwarding preserved the row. Dropping the response after a real commit changed it. Each case sent one request and presented uncertain-result feedback. |

**27 passed, 0 failed, 0 partial, 0 blocked.** INT-27 is fault injection around the real local flow. The additional session-floor check rejected an old Patient token with HTTP 403 and allowed a fresh session. Local GoTrue logout returned 204 and removed that session. With the former token, application access returned false and the RPC returned 403. The password-change-required staff account also had no application access and received 403.

The isolated PHP copy excluded dotenv files and its effective Supabase URL was verified as `http://127.0.0.1:55421` before starting the enabled process. PHP listened on loopback at port 18087, with separate loopback processes for flag-off and fault injection. A separate real headless Chromium smoke check signed in at `http://127.0.0.1:18087/auth/login.php`, opened the Unread inbox, verified the action rendered at 1280×900, 768×1024 and 390×844, clicked the action, observed the success redirect and zero unread rows, and opened the labelled preview. These dimensions are smoke checks for the workflow. No manual browser session is necessary for this run.

During testing Docker reported about 131.3 MiB for PostgreSQL, 15.64 MiB for GoTrue, 76.96 MiB for PostgREST and 1.721 GiB for Kong. The database volume used 43.7 MB, C: had 55.229 GiB free, and the Docker data VHDX was 4.58 GiB. These are point-in-time measurements.

The readiness report was the sole repository edit. Both migration hashes matched their baselines. The resolver matched `DC4393CF05AC2689A32BFCF48561B81B7CC709FDEBCE3F633ED736FEAC807107`; the bulk candidate remains provisional. The normal bulk feature remained off. The 264 prior checks remain separate. Shared deployment, migration version and resolver reconciliation, ledger repair and shared activation remain subject to their respective team decisions and explicit approvals.

After Chromium verification, the four Compose containers, dedicated bridge, test-only volume and temporary workspace were removed. The workspace included the isolated PHP copy, browser profile and temporary credentials. The gateway, database and PHP/browser test ports had no remaining listeners. The six cached images were retained.

## Milestone 07D.3 team migration approval package

Prepared 1 December 2026. `feature/patient` matched the tracking ref and live remote at `af79f143e0c7c2a2ab84bf9fba4581489a2d936e`, 0 ahead and 0 behind. The index was empty and the five expected pending paths were present. PHP lint passed for the three pending PHP files, the service mock rerun passed 16/16, and `git diff --check` passed. Git reported its usual CRLF conversion warnings. The normal feature flag remains off.

### Final implementation review

| Area | Finding |
| --- | --- |
| Scope | Reviewed the Patient service and inbox diff, the standalone mock test, the entire candidate SQL and the accumulated readiness evidence. Shared authentication and other-role implementation paths have no pending changes. |
| Database authorization | The no-argument, empty-search-path SECURITY DEFINER function derives the recipient from `auth.uid()`. `doctor_internal.role()` calls `has_application_access()`, which enforces active status, password restrictions and session-floor rules when applicable. One qualified UPDATE sets read status and statement timestamp on owned unread rows. The function returns ROW_COUNT as bigint, preserves existing read timestamps and grants execution only to authenticated among the API roles. The candidate adds no direct UPDATE grant or RLS change. |
| PHP and request lifecycle | The service sends one RPC with the signed-in Patient token and accepts only a nonnegative PHP integer. The page requires the Patient role and CSRF protection. It consumes the account-bound form token before the RPC, returns 303 to an allowlisted filter and reloads the inbox and exact global unread count. The flag enables bulk submission only for the exact value `1`. Development preview requires an authenticated Patient, the explicit preview flag and loopback GET to the PHP development server. Preview-tagged POSTs return 400. |
| Failure and existing behavior | Missing RPC and permission/session rejection produce unavailable feedback. Transport and malformed responses produce uncertainty feedback and a fresh read, with no automatic mutation retry. The existing individual action still uses its original owned-notification RPC path. |
| Remaining UI issue | The existing “Total in this view” and “Unread in this view” figures are calculated over the latest 50 loaded records before the active filter is applied. On the Read filter the unread figure can be positive even though every displayed row is read. This predates the bulk action. The global count and the mutation are unaffected. Confirm whether the cards should describe the loaded window or the filtered rows before any separately approved UI edit. No bulk authorization or mutation defect was found in this review. |

### Evidence and browser status

| Counted evidence | Result and scope |
| --- | --- |
| Automated | 196/196 historical checks, comprising 16 mocked service, 130 mocked HTTP and 50 mocked responsive checks |
| Manual browser | 38/38 historical user-confirmed checks |
| Isolated PostgreSQL | 30/30 on PostgreSQL 17.12, including rollback, 125-row coverage, statement visibility and DB-28 contention/performance |
| Real local Supabase | 27/27 with GoTrue, PostgREST and PHP. INT-27 injected transport faults around the real local flow. |
| Total | **291/291**. Repeat service runs and supplementary Auth/browser evidence are outside the tally. |

Additional real Auth checks passed for old-session rejection, fresh-session access, and rejection after logout removed the session. Independent sessions verified a concurrent arrival stayed unread and the count refreshed. The local 5,000-row benchmark had a 75.667 ms median RPC time and 110.129 ms maximum. It separately measured transaction and lock duration under an intentionally held transaction. Compose exposed only Kong on loopback, and cleanup removed the test containers, volume, bridge, PHP copy and workspace. These measurements and assertions describe the isolated environments.

**07D.2 is satisfied by automated browser verification for the isolated workflow.** The prior real Chromium run covered sign-in, the Unread bulk action and redirect, zero unread, and the labelled preview. The action rendered at desktop, tablet and mobile widths. The live local HTTP cases independently covered All, Unread and Read routing, CSRF and token replay, counts, individual marking and disabled behavior. This is automated evidence. The manual count stays at 38.

### Migration comparison and canonical recommendation

On 1 December, pinned CLI 3.4.0 verified the approved `healthcare-development` target and queried only catalog and ledger metadata. The ledger still contains 14 entries. The catalog showed the resolver and Admin helper plus three monitoring RPCs, with the candidate bulk RPC absent. Notification RLS is enabled with the authenticated own-recipient/application-access SELECT policy. Authenticated has neither table nor column UPDATE. The notification state constraint and inbox index exist, and no non-internal notification trigger was present. The resolver's operative body, signature, owner `postgres`, STABLE SECURITY DEFINER, empty search path and effective grants match the previously reviewed contract. The Admin routine names and signatures are present, with security-definer and ACL evidence. Full Admin bodies, grants and dependencies require Admin owner comparison before choosing a ledger or DDL action.

| Migration filename | Authored version | Module | Git status | Shared ledger | Observed deployed evidence | Dependencies | Proposed reconciliation | Approval |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| `20261128000000_resolve_patient_appointment_doctor_codes.sql` | 20261128000000 | Patient | Tracked on Patient and main | No name or version entry | Resolver contract matches on reviewed definition and security metadata | Appointments, doctor profiles, role, ownership and directory helpers | Preserve original artifact. Assign a distinct approved canonical ID, then review whether ledger-only treatment is justified by complete equivalence. | Patient, Scheduling and DB owners |
| `20261128000000_admin_operations_monitoring.sql` | 20261128000000 | Admin | Tracked on Patient, main and Admin | No name or version entry | Admin helper and three monitoring signatures present | Auth/accounts, appointments, profiles, clinics/services, schedules/slots, audit logs | Recommend reserving the existing ID for Admin subject to its owner and DB approval. Verify full DDL and grants before choosing a ledger action. | Admin, Scheduling/Auth dependency owners and DB owner |
| `20261130000000_mark_patient_notifications_read.sql` | 20261130000000 | Patient | Pending untracked candidate, no matching filename version in available refs | Absent | Bulk function absent | `auth.uid()`, role and application access helpers, notifications and privileges | Reserve provisionally after canonical prerequisites. Recheck all refs and ledger before approval and rehearse only in disposable environments first. | Patient, Auth and DB owners |
| `20261124000000_create_authentication_foundation.sql`, `20261124000001_enable_staff_first_login_password_change.sql` | 20261124000000–01 | Auth | Tracked | Same versions, 14 and 9 statements | Account and session-floor definitions observed | Auth users/sessions and database roles | Preserve version mapping. Compare statement content and catalog evidence before treating entire files as equivalent. | Auth and DB owners |
| `20261126000000_create_doctor_shared_foundation.sql` through `20261126000006_apply_approved_doctor_rules.sql` | 20261126000000–06 | Doctor/shared | Tracked | Seven legacy versions `20261125113021`–`20261125113058`; see exact prior mapping | Sampled role, inbox and individual-mark contracts present | Auth, clinical and scheduling foundations, Storage and extensions | Preserve prior fingerprint mapping. Verify complete definitions and use one canonical history entry per accepted payload. | Doctor, Auth, Storage and DB owners |
| `20261127000001_complete_availability.sql`, `20261127000002_connect_availability_workflows.sql`, `20261127000003_preserve_availability_slot_identity.sql` | 20261127000001–03 | Doctor/Scheduling | Tracked | 20261126182224, 20261126182823, 20261126183200 | Existing read and workflow contracts from earlier catalog review | Scheduling availability, slot identity and prior workflow functions | Preserve recorded mapping and check dependencies and payloads before chain replay. | Scheduling and DB owners |
| `20261127000004_doctor_appointment_management.sql`, `20261127000005_integrate_patient_and_consultation.sql` | 20261127000004–05 | Doctor/Patient | Tracked at current HEAD | 20261127065116, 20261127065348 | Existing appointment and consultation contracts sampled earlier | Scheduling, clinical foundation and Auth | Confirm current blobs against recorded payloads and preserve legacy mapping in planning. | Doctor, Patient and DB owners |
| `20261127000000_prepare_doctor_media_worker.sql`, `20261127000006_doctor_consultation_management.sql` | 20261127000000, 20261127000006 | Doctor | Tracked | No same-name/version entries | Full object state unverified in this review | Storage/media infrastructure, cron where applicable, and clinical dependencies | Determine each file's actual deployment state with its owner before assigning chain position or action. | Doctor, infrastructure and DB owners |

Proposed dependency order is Auth foundation and session controls, Doctor/shared and clinical foundations, workflow/Storage/projection and rules changes, reviewed media and availability/appointment/consultation follow-ups in dependency order, then distinct Admin and resolver identities, and finally the bulk candidate. Preserve already-recorded legacy versions as evidence of shared history. Verify dependency ordering and unique versions through both clean-install and upgrade rehearsals. Catalog presence establishes object presence. Matching complete migration payloads and catalog effects remains a separate decision.

### Team decision checklist

| Decision | Requested outcome | Approval owners |
| --- | --- | --- |
| A | Assign a unique unused canonical resolver version and preserve its original source evidence. | Patient lead, Scheduling lead, DB maintainer |
| B | Confirm which migration retains 20261128000000 and how to represent the other in source history. | Admin lead, Patient lead, DB maintainer |
| C | Sign off on deployed resolver definition, ownership, grants, helper dependencies and independent SQL comparison. | Patient and Scheduling leads, DB maintainer |
| D | Accept or replace the provisional bulk version and approve its Patient scope and prerequisites. | Patient lead, Auth owner, DB maintainer |
| E | Approve disposable full-chain clean-install and upgrade replay once the canonical map is agreed. | DB maintainer and affected module owners |
| F | Decide whether each proven equivalent deployment warrants a targeted ledger repair, and approve its version, effect and recovery separately. | Shared DB owner and the relevant migration owner |
| G | Authorize exact shared project, candidate SQL/version, deployment window and rollback plan. | Shared DB owner, release owner and authorized user |
| H | Authorize synthetic shared-target accounts, fixture mutations, identities, scope and cleanup. | Shared DB owner, Auth owner and Patient QA/release owner |
| I | Authorize enabling the application flag after smoke-test review and approve the kill-switch owner. | Patient product owner, QA and release/operations owner |

All A–I remain pending team decisions. The prior isolated test authorizations cover the completed isolated runs.

### Proposed deployment and rollback

1. Once A–G are resolved, the DB maintainer verifies the target with CLI 3.4.0, snapshots the ledger and relevant catalog definitions, and confirms the recovery point and tested restore procedure with the shared DB owner. Compare the approved source checksum and version against all agreed refs and the target ledger. Confirm prerequisites and the absence of the bulk RPC, or halt on any unexpected existing definition or overload. Capture the existing individual function, inbox grants, RLS and read-state constraints as a comparison baseline. Ensure the application flag is off.
2. After separate authorization, apply only the exact approved candidate through the CLI in the agreed window. Confirm the ledger entry, no-argument bigint signature, agreed function owner and required table authority, SECURITY DEFINER, empty search path and effective EXECUTE for authenticated. Verify PUBLIC, anon and service role denial, prior individual RPC, and absence of new table or column UPDATE grants or RLS changes. These catalog checks are read-only.
3. After H, use named synthetic accounts to verify owned counts, cross-Patient and non-Patient denial, inactive/session-floor and revoked-session behavior, individual marking and application error handling. Keep the normal flag off while verifying database behavior. If a feature-enabled UI smoke test is approved, use a separately scoped test instance. Record affected fixtures and evidence without secrets or patient data.
4. After I, the release owner sets `CLINIC_PATIENT_BULK_NOTIFICATION_READ_ENABLED=1` in the authorized server environment, reloads the relevant process and checks the effective value and synthetic workflows. To deactivate, set it to `0`, reload and verify the UI and direct POST stop offering or invoking bulk marking. The direct authenticated RPC remains a separate database surface.
5. For a database security or functional issue, deactivate the application flag first. The DB owner then reviews an explicitly approved, version-controlled rollback such as revoking RPC EXECUTE or dropping only the new zero-argument function after dependency checks. Verify the individual RPC and inbox ACLs afterward. Any ledger repair is a separately approved operation. Flag deactivation and removal of the function leave previously committed read states intact. Any data recovery needs identified affected records, preservation of legitimate concurrent and individual updates, and a separately authorized recovery plan. Avoid blanket resets of `is_read` or `read_at`.

Deferred shared-target work includes bulk and individual mutation smoke tests, real shared identity and cross-account checks, the previously deferred cancellation and reschedule mutation/expiry and affected-side-effect tests, and any remaining authorized Patient consultation access regression. Local performance and security findings are evidence for approval preparation. Shared runtime performance and mutation behavior remain unverified.

### Proposed commit scope and integrity

After explicit Git approval and the applicable manual verification gate, stage only `app/services/patient-service.php`, `public/patient/notifications.php`, `tests/patient-bulk-notifications.php`, `docs/patient/phase-2-backend-readiness-report.md` and the approved canonical candidate migration path. Include the existing candidate filename only if Decision D accepts it. Review the staged diff before any authorized commit or push. The resolver and Admin migration are outside this Patient bulk commit scope.

Only this report was edited in 07D.3. Both SQL files matched their baseline SHA-256 values. Resolver `DC4393CF05AC2689A32BFCF48561B81B7CC709FDEBCE3F633ED736FEAC807107`. Bulk candidate `A9F25AB2CFB6F1D26E643E88F216B90E5ECF8DC83EFCAB85F94204BE679E5B3A`. Next action is team review of A–D and agreement on what to rehearse under E. Deployment and rollback remain proposals.

## Milestone 07D.3A Patient notification counter clarity

The local and live remote tips matched `af79f143e0c7c2a2ab84bf9fba4581489a2d936e` on `feature/patient`. The index was empty, with exactly the five expected pending paths. Only this report and `public/patient/notifications.php` were edited in this milestone.

The summary's old “in this view” labels described the loaded list before filtering. A Read view could therefore show a positive “Unread in this view” figure. The page still loads up to 50 recent records, counts unread across those loaded records, filters that list for display and obtains the entire inbox's unread count separately. The correction adds one count from the already-filtered list and leaves the existing calculations and request paths intact.

| Before | After |
| --- | --- |
| Total in this view | Recent notifications loaded |
| Unread in this view | Unread among recent notifications |
| Unread in entire inbox | Unread in entire inbox |
| Filtered row count absent | “Showing 2 of 5 loaded notifications.” The actual figures, singular form and zero cases are rendered. |

Preview uses “Sample notifications loaded” and “Unread among sample notifications.” The inbox explains the 50-record cap without implying 50 records exist. The count is hidden when loading fails. The existing layout, filters, individual action, bulk gating and RPC paths remain in place.

### Targeted regression results

TC-01–12 exercised the real PHP page and HTTP routes using an isolated copy, mock API, synthetic fixtures and the bulk flag off. TC-13–15 exercised Chromium at three viewport sizes against the same fixture. Counts in the evidence column are loaded / loaded unread / displayed / global unread.

| Case | Result | Evidence |
| --- | --- | --- |
| TC-01 All | Passed | 5 / 2 / 5 / 2 |
| TC-02 Unread | Passed | 5 / 2 / 2 / 2 |
| TC-03 Read | Passed | 5 / 2 / 3 / 2 |
| TC-04 Fewer than 50 | Passed | 1 / 1 / 1 / 1 and singular result wording |
| TC-05 Exactly 50 | Passed | 50 / 25 / 50 / 25 |
| TC-06 More than 50 | Passed | 65 in inbox, 50 / 25 / 25 / 32 |
| TC-07 Empty | Passed | 0 / 0 / 0 / 0 and empty state |
| TC-08 No matching results | Passed | 3 / 0 / 0 / 0 and no-match state |
| TC-09 Global badge | Passed | Read filter displayed 25 and badge still showed 32 unread |
| TC-10 Bulk flag off | Passed | Disabled action, direct POST redirected without a mutation RPC |
| TC-11 Individual mark | Passed | One mock RPC, Unread 303 preserved, refreshed counts 3 / 1 / 1 / 1 |
| TC-12 Preview isolation | Passed | 4 samples / 2 unread / 2 displayed, no live list read or mutation. Preview POST returned 400. The header retains its existing read-only badge lookup. |
| TC-13 Desktop | Passed | Summary and result fit 1280×900 |
| TC-14 Tablet | Passed | Summary and result fit 768×1024 |
| TC-15 Mobile | Passed | Summary and result fit 390×844 |

New targeted checks passed **15/15**, including the relevant mocked Patient inbox HTTP regression paths. The historical full HTTP suite was not rerun. A separate service mock rerun passed **16/16**. These results are separate from the historical **291/291**. The mock initially supplied an invalid token shape, which was corrected before the passing run. PHP lint and `git diff --check` passed.

### Manual review and integrity

On the existing loopback PHP development server, keep the bulk flag at `0`, enable the explicit preview flag for that process, and sign in with an approved Patient account. Open `/patient/notifications.php?ui_preview=mixed&filter=all` and switch to Unread and Read. Expect the sample counters to stay at 4 loaded and 2 unread, with displayed counts of 4, 2 and 2. Open `/patient/notifications.php?ui_preview=no-match&filter=read` and expect zero shown with the no-match message. Review at desktop, tablet and mobile widths, using GET navigation. The temporary automated harness was stopped and removed.

Both migration hashes matched their baselines. Resolver `DC4393CF05AC2689A32BFCF48561B81B7CC709FDEBCE3F633ED736FEAC807107`. Bulk candidate `A9F25AB2CFB6F1D26E643E88F216B90E5ECF8DC83EFCAB85F94204BE679E5B3A`. The normal flag remains off. Team decisions A–I remain pending. Review and explicit approval are still required before any staging or migration operation.

### 07D.3A final sign-off — complete

The user confirmed all 15 manual browser cases passed. The IDs below belong to the manual checklist and are separate from the automated cases above.

| Manual case | Check | User-confirmed result |
| --- | --- | --- |
| TC-01 | All filter counter accuracy | Passed |
| TC-02 | Unread filter counter accuracy | Passed |
| TC-03 | Read filter counter accuracy | Passed |
| TC-04 | No-match filter | Passed |
| TC-05 | Counter label clarity | Passed |
| TC-06 | Filtered result count | Passed |
| TC-07 | Global unread badge | Passed |
| TC-08 | Bulk flag-off behavior | Passed |
| TC-09 | Individual marking disabled in preview | Passed |
| TC-10 | Desktop layout | Passed |
| TC-11 | Tablet layout | Passed |
| TC-12 | Mobile layout | Passed |
| TC-13 | Small mobile layout | Passed |
| TC-14 | No horizontal overflow | Passed |
| TC-15 | Normal inbox unchanged after preview | Passed |

| Evidence | Recorded result |
| --- | ---: |
| Original automated checks | 196/196 |
| Original manual browser checks | 38/38 |
| Isolated PostgreSQL tests | 30/30 |
| Real local Supabase integration | 27/27 |
| Counter correction automated checks | 15/15 |
| Counter correction manual browser checks | 15/15 |
| **Cumulative recorded validation** | **321/321** |

This is cumulative evidence from the respective milestones. The sign-off reviewed the diffs and ran static checks. It did not rerun historical, database or browser cases. Repeated service regression runs remain outside the cumulative total.

The five pending paths were reviewed. The pending implementation is scoped to Patient notifications, with no unrelated, shared authentication or other-role edits. The new labels describe the loaded sample or recent records and the result count describes the filtered list. The global badge, individual marking, existing filters and preview isolation retain their behavior. The bulk feature defaults off and remains effectively off in the normal environment. Only this report was edited during final sign-off.

PHP lint passed for `app/services/patient-service.php`, `public/patient/notifications.php` and `tests/patient-bulk-notifications.php`. `git diff --check` passed with the existing line-ending notices. The branch and live remote matched at `af79f143e0c7c2a2ab84bf9fba4581489a2d936e`, 0 ahead and 0 behind. The index remained empty and the five expected pending paths were preserved. Resolver SHA-256 matched `DC4393CF05AC2689A32BFCF48561B81B7CC709FDEBCE3F633ED736FEAC807107`. Candidate SHA-256 matched `A9F25AB2CFB6F1D26E643E88F216B90E5ECF8DC83EFCAB85F94204BE679E5B3A`.

#### 07D.4 handoff

| Decision | Scope | Status |
| --- | --- | --- |
| A | Canonical resolver version | Pending |
| B | Admin monitoring version collision | Pending |
| C | Deployed resolver SQL sign-off | Pending |
| D | Bulk candidate version | Pending |
| E | Disposable full-chain rehearsal | Pending |
| F | Shared ledger repair | Pending |
| G | Shared deployment | Pending |
| H | Synthetic-account live tests | Pending |
| I | Bulk feature activation | Pending |

The available approval record establishes the manual UI sign-off and prior isolated runs. It contains no approved canonical version for the resolver, Admin or bulk migrations and no authorization for new 07D.4 operations. The duplicate `20261128000000` remains unresolved, and `20261130000000` remains provisional. Deployment awaits the canonical mapping, resolver and Admin verification, the authorized disposable rehearsal and the applicable DB and release approvals. Ledger repair, shared deployment, shared synthetic tests and activation each require their own decision. Seek documented team decisions A–D, then explicit approval for E before taking the next operational step.

## Milestone 07D.4A team approval and canonical version verification

07D.3A remains complete. Its existing 15/15 user-confirmed manual checklist is the browser sign-off record. The cumulative count remains 321/321, with repeat service runs excluded. This audit adds no test passes to that count.

The Patient checkout and live remote matched `af79f143e0c7c2a2ab84bf9fba4581489a2d936e`, with an empty index and the five expected pending paths. A read-only fetch refreshed the remote-tracking inventory. Only this report was edited. The normal bulk flag remains off.

### Approval evidence and execution scope

The user confirmed that the team approved Decisions A–I. That statement is the available approval evidence for all nine. The earlier pending checklist is historical. The names below are owner roles from the prior package, not evidence that a named person signed off. No independent approval record with exact versions, execution scope, dates, named approvers or conditions was supplied or found in the reviewed package. The current authorization covers verification and documentation.

| Decision | User-confirmed approval scope | Details requiring clarification | Owner roles from package |
| --- | --- | --- | --- |
| A | Canonical resolver version | Exact version and filename | Patient, Scheduling, DB |
| B | Admin collision resolution | Which file retains the version and approved source handling | Admin, Patient, DB |
| C | Deployed resolver SQL verification | Independent comparison sign-off and accepted scope | Patient, Scheduling, DB |
| D | Bulk migration version | Exact version, filename and any conditions | Patient, Auth, DB |
| E | Disposable clean/upgrade rehearsal | Approved manifest, environments and execution scope | DB and module owners |
| F | Shared ledger repair | Whether to repair, exact entries, method and recovery | Shared DB and migration owners |
| G | Shared deployment | Exact change, target confirmation, window and rollback authorization | Shared DB and release owners |
| H | Synthetic shared smoke tests | Fixture accounts, allowed mutations and cleanup | Shared DB, Auth, Patient QA |
| I | Feature activation | Release environment, gate and deactivation owner | Patient product, QA and release |

**Exact approved canonical versions are unavailable for all three migrations.** Neither the approval confirmation nor the read-only catalog supplies a canonical mapping or a command authorization.

### Refreshed migration and ledger inventory

Fetched refs include main `bab39ef`, Patient `af79f14`, Admin `76a19e5`, Doctor `f757768`, Auth `e417aba`, Shared UI `acb8d6d`, Receptionist, docs/report and setup. The scanned refs contain 18 distinct SQL filenames and no alternate blobs for the same path. The pending candidate is the nineteenth file. Main and Patient include both files under `20261128000000`. Admin includes the monitoring file and lacks the resolver. No other duplicate version was found. The latest tracked version is `20261128000000`; the local untracked bulk candidate `20261130000000` does not occur in the fetched inventory.

Pinned CLI 3.4.0 verified `healthcare-development` (`xkpikqcytpfjezzgaxgf`) before read-only queries. The ledger contains 14 entries. The two Auth entries match authored versions and contain 14 and 9 statements, respectively. All twelve single-payload legacy entries matched current files by whitespace-normalized MD5. This is payload comparison evidence, with Auth statement equivalence and broader deployed effects still subject to rehearsal. No new shared ledger entries appeared relative to the previous audit.

| Migration filename | Shared ledger version |
| --- | --- |
| `20261124000000_create_authentication_foundation.sql` | 20261124000000 |
| `20261124000001_enable_staff_first_login_password_change.sql` | 20261124000001 |
| `20261126000000_create_doctor_shared_foundation.sql` | 20261125113021 |
| `20261126000001_create_doctor_clinical_foundation.sql` | 20261125113027 |
| `20261126000002_add_profile_and_availability_workflows.sql` | 20261125113034 |
| `20261126000003_add_appointment_and_consultation_workflows.sql` | 20261125113040 |
| `20261126000004_configure_doctor_storage.sql` | 20261125113045 |
| `20261126000005_add_doctor_integration_projections.sql` | 20261125113050 |
| `20261126000006_apply_approved_doctor_rules.sql` | 20261125113058 |
| `20261127000000_prepare_doctor_media_worker.sql` | Absent |
| `20261127000001_complete_availability.sql` | 20261126182224 |
| `20261127000002_connect_availability_workflows.sql` | 20261126182823 |
| `20261127000003_preserve_availability_slot_identity.sql` | 20261126183200 |
| `20261127000004_doctor_appointment_management.sql` | 20261127065116 |
| `20261127000005_integrate_patient_and_consultation.sql` | 20261127065348 |
| `20261127000006_doctor_consultation_management.sql` | Absent |
| `20261128000000_admin_operations_monitoring.sql` | Absent |
| `20261128000000_resolve_patient_appointment_doctor_codes.sql` | Absent |
| `20261130000000_mark_patient_notifications_read.sql` | Absent |

### Deployed definitions, grants and proposed versions

Compared all routine bodies in both colliding files using normalized SQL tokens while preserving string literals, and compared named parameters, defaults, return types, language and volatility. PostgreSQL renders typed defaults such as `NULL::uuid` and `'day'::text`; those deparser casts were accounted for. All five bodies, signatures, defaults and returns matched. All are `postgres`-owned STABLE PL/pgSQL SECURITY DEFINER routines with empty search paths. Table and column metadata included the appointment, slot, schedule, clinic, profile, Auth and audit-log dependencies. Representative prerequisites include appointment codes, doctor codes, schedule clinic-service IDs, Auth session-floor columns and notification read state. The catalog evidence covers definitions and effective access, with runtime behavior left for an authorized rehearsal.

| Routine | PUBLIC | anon | authenticated | service_role |
| --- | --- | --- | --- | --- |
| `doctor_internal.require_admin()` | Denied | Denied | Denied | Denied |
| `public.admin_monitor_appointments(...)` | Denied | Denied | Execute | Denied |
| `public.admin_monitor_services(...)` | Denied | Denied | Execute | Denied |
| `public.admin_monitor_users(...)` | Denied | Denied | Execute | Denied |
| `public.resolve_patient_appointment_doctor_codes(uuid[])` | Denied | Denied | Execute | Denied |

The Admin migration's complete effect list is four CREATE OR REPLACE statements, four REVOKEs and three GRANTs. The helper's deployed ACL is owner-only, and the three public routines have only owner and authenticated ACL entries. Both Admin and resolver rely on the reviewed role/application-access path. The Admin routines check the admin guard before reading operational aggregates. The resolver applies its Patient guard, the 100-ID limit, ownership and directory eligibility. Its authenticated-only grant and explicit revocations match the SQL. Admin SQL does not explicitly revoke service_role, although it is effectively denied on all four deployed functions. Rehearsal must check default, inherited and prior grants because CREATE OR REPLACE preserves an existing routine's ACL. The current schema-specific postgres function default ACL is owner-only. The bulk routine has no catalog row or ledger entry.

| Migration | Existing version | Proposed canonical version | Ordering and reconciliation proposal |
| --- | --- | --- | --- |
| Patient appointment doctor resolver | 20261128000000 | `20261128000001` | Unused in checked refs and ledger. Place after scheduling, profile and directory helpers. If approved, canonical replay would use `20261128000001_resolve_patient_appointment_doctor_codes.sql`. The shared definition matches the reviewed file. Consider a separately authorized ledger-only reconciliation after team acceptance. |
| Admin monitoring | 20261128000000 | Retain `20261128000000` | Place after Auth, scheduling, clinic, profile and audit dependencies. Keep `20261128000000_admin_operations_monitoring.sql` if approved. The observed definitions and ACLs support review of targeted ledger-only reconciliation. |
| Patient bulk notifications | 20261130000000 | Retain `20261130000000` | Place after the Auth helpers, role helper and notification foundation. If approved, keep `20261130000000_mark_patient_notifications_read.sql` for the future approved migration application. |

The proposed resolver version is distinct from current tracked and ledger versions. Recheck it at approval time. None of these recommendations changes current filenames or authorizes a ledger operation.

### Proposed 07D.4B and 07D.4C rehearsal

1. **07D.4B preparation.** Obtain exact filenames, approved local rename scope, treatment of legacy versions and the runnable rehearsal authorization. Pin the main, Patient, Admin, Doctor and Auth commits listed above. Build a temporary manifest from current main/Patient's complete tracked source plus the hash-verified pending candidate. List each canonical filename, source commit or working-file hash, dependency and expected ledger identity. Review the Doctor media and consultation migrations with their owners, including deployment state and whether the chain should load them. Resolve duplicates in the approved temporary manifest before any replay. Confirm the final chain and upgrade mapping separately.
2. **Dependency ordering.** Bring up platform roles, Auth tables/helpers and Storage schemas first. Apply Auth foundation and session floor, Doctor shared and clinical foundations, profile/availability and appointment/consultation workflows, Storage policies, projections and approved rules. Media worker SQL relies on the earlier media/security and Storage contracts. Availability installs cron jobs before subsequent changes adjust their schedule. Verify appointment and consultation follow-ups provide the columns and helper routines used by monitoring and the resolver. Place reviewed Admin and resolver SQL after those prerequisites and bulk last, subject to the approved canonical map.
3. **Disposable platform.** Reuse the explicit-binding Compose approach on a dedicated project and network. Include compatible Supabase PostgreSQL 17, GoTrue, PostgREST, Kong, and a Storage API/backend with platform schema initialization for the Storage migrations. Verify the `extensions` schema, `btree_gist`, UUID/crypto support, and `pg_cron` and its preload/job database before replay. If the data test scope includes media worker execution, use isolated local storage and separate worker identity/scheduler fixtures, with required service and scanner capabilities explicitly approved. The prior four-service minimal integration stack alone does not provide the full Storage and cron rehearsal. Recheck image compatibility and sizes, disk and RAM. The previous 4 GiB host free and 20 GiB Docker-drive free are planning floors, with additional capacity estimated for Storage, image pulls and two disposable passes.
4. **07D.4C execution after approval.** Use a unique temporary workspace with local credentials and synthetic fixtures. Publish only Kong to an explicitly configured `127.0.0.1` port. Keep DB, Auth, REST and Storage on the private bridge and use the DB Unix socket through Docker exec. Check resolved config, actual host bindings, Windows listeners, mount paths, network, non-loopback reachability and target identity before migrations. Run clean installation and upgrade separately. For upgrade, construct the prior state from reviewed repository SQL and local ledger fixtures, without importing shared patient data. Verify applied checksums, order, one entry per version, expected legacy mapping and safe repeat behavior. Inspect roles, ownership, effective ACLs and RLS, cron jobs, Storage policies and shared dependency contracts. Run Patient integration regressions with synthetic accounts, including resolver ownership and directory gates, notification state and concurrent arrival, session floors and individual marking. Record discrepancies as blockers for shared deployment.
5. **Cleanup.** Record catalog and ledger evidence without secrets or personal data. Stop scoped services and remove only the verified rehearsal containers, network, synthetic volumes and temporary workspace. Confirm ports closed and unrelated Docker resources remain.

Both protected files matched baseline SHA-256 values. Resolver `DC4393CF05AC2689A32BFCF48561B81B7CC709FDEBCE3F633ED736FEAC807107`. Bulk candidate `A9F25AB2CFB6F1D26E643E88F216B90E5ECF8DC83EFCAB85F94204BE679E5B3A`. The index remained empty. No local or shared migration SQL was applied and no rehearsal was started.

**07D.4B No-Go for renames or operational work.** Record the exact canonical versions, intended operations and any conditions, then obtain explicit authorization for the next step. The review and proposed rehearsal plan are complete.

### 07D.4A verification refresh

The user explicitly authorized this read-only verification and report update and confirmed team approval for Decisions A through I. Exact canonical versions and detailed operating approvals still await confirmation. Local migration renaming and disposable rehearsal execution remain unauthorized. Shared ledger repair, shared deployment, shared database writes and feature activation are outside this authorization. The 07D.3A sign-off and 321/321 cumulative evidence remain as recorded.

The fetch refreshed the same remote-tracking tips and returned 18 tracked SQL files, one blob per path, with no additional version or branch-only migration relative to the inventory above. The inventory covers main, Patient, Admin, Doctor, Receptionist, Authentication, Shared UI, docs/report and setup. The only collision remains `20261128000000` on main and Patient. Admin carries only its monitoring file for that version. Receptionist has no SQL files under `supabase/migrations`. The latest tracked version remains `20261128000000`; the pending bulk version remains absent from the fetched refs.

| Proposed canonical filename | Availability and order |
| --- | --- |
| `20261128000000_admin_operations_monitoring.sql` | Retain the Admin filename if approved. Auth, clinic, profile, audit and scheduling prerequisites occur earlier, including the appointment and slot schema required by the routines. |
| `20261128000001_resolve_patient_appointment_doctor_codes.sql` | Unused in the fetched refs and shared ledger. The role and ownership helpers are in the shared foundation and the directory helper is in the approved Doctor rules. Plan after the scheduling and profile prerequisites. |
| `20261130000000_mark_patient_notifications_read.sql` | Available across the fetched refs and shared ledger. Keep the local candidate last in the proposed manifest, after Auth application access, the role helper and the inbox schema. |

CLI 3.4.0 confirmed the target `healthcare-development` (`xkpikqcytpfjezzgaxgf`) before reading its ledger, full routine definitions and dependency metadata. All 14 ledger rows, including the 12 normalized legacy fingerprints, matched the prior snapshot. The resolver and four Admin routines returned exactly the same catalog fields as the prior SQL comparison, including full bodies, parameter names, types and defaults, result types, language, volatility, ownership, SECURITY DEFINER, empty search path, explicit ACLs and effective EXECUTE. The comparison above therefore still applies to all Admin migration effects, including its four definitions, four revocations and three grants. The private guard remains owner-only and the public Admin routines and resolver permit authenticated execution, with PUBLIC, anon and service role denied. The SQL guards still determine the allowed application role inside the callable RPCs. The bulk function is absent. All 15 checked relation dependencies exist, including Auth, Storage, scheduling, profile, audit and inbox tables. Notification RLS remains enabled and authenticated has no direct table or column UPDATE. The catalog includes `btree_gist` and `pg_cron`. No personal records were queried.

For the proposed disposable rehearsal, pin the tracked source to main `bab39efe3120a81a634c4c11d661e3f4ce4b5348` and cross-check against Patient `af79f143e0c7c2a2ab84bf9fba4581489a2d936e`, Admin `76a19e57ef2f9bdf84ccbfd312c5188459a5ff1f`, Doctor `f757768ffe968cd84e86285614ecdcf4eee44501` and Auth `e417aba6024a81eec3036cd45f11803a1ef52b57`. Add the pending bulk SQL by its recorded SHA-256. Use the full inventory above for a prospective clean-install manifest. Seed the upgrade case from reviewed SQL and synthetic ledger fixtures that model the 14 entries. Preserve their deployed identifiers in that fixture and explicitly reconcile them to the approved manifest before replay. Keep the media worker and consultation deployment decisions explicit. Confirm real Auth and Storage initialization, PostgreSQL 17 extension and cron support, sufficient host RAM and Docker-drive capacity, and a sole explicit loopback Kong publication. The prior plan specifies ACL, RLS, cron, ledger, regression and cleanup checks. The order is supported by static dependency review and awaits disposable execution evidence.

The resolver and candidate hashes still match the recorded SHA-256 values. Git has the same five pending paths and an empty index. Only this report changed. The normal bulk flag is off. No containers were started and no migrations or ledger operations were executed. **07D.4B remains No-Go for implementation or execution until the team supplies the exact mapping and the user explicitly authorizes the operation.**

## Milestones 07D.4B and 07D.4C canonical reconciliation and rehearsal

The user confirmed team approval for the exact filenames below and authorized a local filename-only resolver rename, disposable clean and synthetic upgrade rehearsals, temporary Docker resources and official images, synthetic accounts, isolated PHP integration and this report update. Shared deployment, shared writes, shared ledger repair, shared account creation, shared feature activation, other-role changes and Git staging/commit/push/merge/reset/rebase remain outside this scope.

- `20261128000000_admin_operations_monitoring.sql`
- `20261128000001_resolve_patient_appointment_doctor_codes.sql`
- `20261130000000_mark_patient_notifications_read.sql`

### 07D.4B complete

The verified workspace was `C:\Desktop\SDP\Healthcare-Clinic-Management-System`. The `feature/patient` checkout, tracking ref and live remote matched `af79f143e0c7c2a2ab84bf9fba4581489a2d936e`. The index was empty and the initial five pending paths matched. Remote tracking refs were refreshed. Main and Patient still carry the historical two-file version collision, while Admin carries only its monitoring file for that version. Matching paths shared the same blob on the scanned refs. The 19-file integrated proposal has no version collisions after the authorized rename.

Used a filesystem rename from `20261128000000_resolve_patient_appointment_doctor_codes.sql` to `20261128000001_resolve_patient_appointment_doctor_codes.sql`. The old local path was absent and the new one existed, with identical bytes. Old-name references remain in historical report sections and the existing AGENTS.md preservation instruction. The repository search found no executable or active config reference to that filename.

| Working-copy migration | SHA-256 before and after |
| --- | --- |
| Patient resolver | `DC4393CF05AC2689A32BFCF48561B81B7CC709FDEBCE3F633ED736FEAC807107` |
| Admin monitoring | `54F4AD77AF1BEDF852939EBFAC33B95A2D7B44F8AF1D82EACEA92F18EC314474` |
| Bulk candidate | `A9F25AB2CFB6F1D26E643E88F216B90E5ECF8DC83EFCAB85F94204BE679E5B3A` |

### Verified manifest and execution status

A temporary workspace outside the repository contained the 19 SQL copies and JSON manifest, totaling 284,824 bytes. Rows 1–17 were extracted byte-for-byte from `origin/main` at `bab39efe3120a81a634c4c11d661e3f4ce4b5348`. The locally renamed resolver in row 18 has byte integrity against the approved resolver SHA-256 and its Git-normalized blob matches the historical source at Patient HEAD `af79f143e0c7c2a2ab84bf9fba4581489a2d936e`. Row 19 is the untracked approved candidate on that same Patient base commit and is pinned by file hash. Admin's manifest hash describes the raw Git blob. Its working-copy hash above describes the checked-out bytes. No SQL was rewritten. Static ordering placed platform Auth, roles, Storage and extensions before the project chain, and the canonical Admin, resolver and bulk migrations after their prerequisites.

| Order | Canonical file (version prefix) | Module | Dependencies | Expected effect | Manifest SHA-256 | Clean install |
| ---: | --- | --- | --- | --- | --- | --- |
| 1 | `20261124000000_create_authentication_foundation.sql` | Auth | Supabase Auth users, API roles | Account identity table, trigger, RLS and access predicate | `4F1962CFC1B38B1502D843313D609FF17BB9B982998C086F183C14F28E560672` | Blocked before execution |
| 2 | `20261124000001_enable_staff_first_login_password_change.sql` | Auth | 24000000, Auth sessions and JWT helpers | Password-change and session-floor enforcement | `3E492652A4CEC09443DEE6810AF116D67E679E2074E26D02FAEBB6A3262D1C5A` | Blocked before execution |
| 3 | `20261126000000_create_doctor_shared_foundation.sql` | Doctor/shared | 24000000–01, extensions schema and btree_gist | Role and ownership helpers, clinic/profile, scheduling and inbox/audit base | `DF57B42CDCF6B8535F14C64A08301422ADAE6AECC7253BFEE6C2250194003607` | Blocked before execution |
| 4 | `20261126000001_create_doctor_clinical_foundation.sql` | Doctor/clinical | 26000000 | Schedules, slots, appointments and clinical tables | `4497B62B1A4A8BFDD18B5039BFDF12266ADE5BDDB7528F7DF964189E789EFBF8` | Blocked before execution |
| 5 | `20261126000002_add_profile_and_availability_workflows.sql` | Doctor | 26000000–01 | Profile/availability routines and individual notification RPC | `1ADE860D3285CC0D6EA5993288E9FE3D6467FBC1DB55FA705098CA72687FE81B` | Blocked before execution |
| 6 | `20261126000003_add_appointment_and_consultation_workflows.sql` | Doctor/scheduling | 26000000–02 | Appointment and consultation workflows | `4A24F6A0178C33FB05A77B82B5BE21FC83EFD7ABB56F808896D6DC75CC2E0FDF` | Blocked before execution |
| 7 | `20261126000004_configure_doctor_storage.sql` | Doctor/Storage | 26000000–03, Storage schemas and roles | Private buckets and object policies | `30211287145442FA993DF6E90D49DC6D420FBDE1FE5C75C2D2D81323EF0FCE82` | Blocked before execution |
| 8 | `20261126000005_add_doctor_integration_projections.sql` | Doctor/Patient | 26000000–04 | Integration read projections | `F66DD8F28FF13C311B33D920A3CE5D12FC9F1A92060A2EB0B00AC3557AF73872` | Blocked before execution |
| 9 | `20261126000006_apply_approved_doctor_rules.sql` | Doctor/Scheduling | 26000000–05, Storage buckets | Approved roles, directory rules, booking and media validation | `CA01CA2F7C79A426449CFD9647D0BB87FD4856A3259139DA95C1EBB82CEBCE75` | Blocked before execution |
| 10 | `20261127000000_prepare_doctor_media_worker.sql` | Doctor/media | 26000006, Storage and Auth sessions | Private worker schema, role and validated media bridge | `C0F3B5332FD1130B1E0B2586B90B3C9A6D6D77E79A36126031BD5B89579E00DE` | Blocked before execution |
| 11 | `20261127000001_complete_availability.sql` | Doctor/Scheduling | 26000006, pg_cron | Availability workflows and expiry/rolling jobs | `25D4840F837E1EF58F26BF04CF4D926038CDB0B26B7477B2603DC35BCFC517E1` | Blocked before execution |
| 12 | `20261127000002_connect_availability_workflows.sql` | Doctor/Scheduling | 27000001 | Connect availability to workflows | `574286ED8124D8A7BA2336B8840B9E6B6B5447CAB5B47BBB2BE6F70EC90D4F22` | Blocked before execution |
| 13 | `20261127000003_preserve_availability_slot_identity.sql` | Doctor/Scheduling | 27000002, existing cron jobs | Preserve slot identity and reschedule cron job | `D78D1B89AE118FD694114C58E0BC3643CB84227B3A6169662A922C5110EA300F` | Blocked before execution |
| 14 | `20261127000004_doctor_appointment_management.sql` | Doctor/Scheduling | 27000003 | Appointment management and lifecycle rules | `8142B08964FB67226192B1B0C649D0DEC12656C36D468F9A2202FA03D3E32A7A` | Blocked before execution |
| 15 | `20261127000005_integrate_patient_and_consultation.sql` | Doctor/Patient | 27000004, clinical contracts | Patient appointment and consultation integration | `9BDA92128C4DBBD5727D556AD4B07D878C92720EBC2EA8019881338F79D7433F` | Blocked before execution |
| 16 | `20261127000006_doctor_consultation_management.sql` | Doctor/clinical | 27000005, clinical foundation | Consultation management contracts | `7332F23612818AFA9676E3D7449D5EE12FDDF73C933B68A50FBED923F26BB352` | Blocked before execution |
| 17 | `20261128000000_admin_operations_monitoring.sql` | Admin | Auth, account, profile, schedules/slots, appointments and audit | Private guard and three monitoring RPCs | `D13096A0584A0397301CDEF5E7492B0C868DC65E990F2C7C3F48564FD395992B` | Blocked before execution |
| 18 | `20261128000001_resolve_patient_appointment_doctor_codes.sql` | Patient | Auth/role, appointment/profile, ownership and directory helpers | Patient-owned appointment doctor-code resolver | `DC4393CF05AC2689A32BFCF48561B81B7CC709FDEBCE3F633ED736FEAC807107` | Blocked before execution |
| 19 | `20261130000000_mark_patient_notifications_read.sql` | Patient | Auth/role and inbox foundation | Atomic authenticated Patient bulk notification RPC | `A9F25AB2CFB6F1D26E643E88F216B90E5ECF8DC83EFCAB85F94204BE679E5B3A` | Blocked before execution |

### 07D.4C resource gate

| Preflight | Actual |
| --- | --- |
| Windows memory | 1.519 GiB free of 15.700 GiB. The required 4 GiB minimum was missed by about 2.48 GiB. |
| Docker VM | Linux engine 29.9.3, approximately 7.61 GiB total and 6.87 GiB available. Compose 5.7.1. |
| Disk | 50.824 GiB free on C:. Docker data VHDX remained on C: at 4,919,918,592 bytes. |
| Inventory | Six cached images, 3.141 GB, with zero containers, volumes or build cache. Only the built-in bridge, host and none networks were listed. |
| Ports and CLI | No listeners observed on TCP 55421, 55422 or 18087. Cached Supabase CLI 3.4.0. |

The expanded stack would add Storage, its private backend and cron capability to the tested four-service setup. The previous four services used roughly 1.94 GiB of container memory at the observed point, excluding Storage, PostgreSQL scheduling load and host-side PHP/browser costs. Plan provisionally for 6 GiB available host RAM and 25 GiB available on C: for a sequential run with Storage provisioning headroom. Confirm chosen image sizes, VM headroom and observed use before execution. These are planning estimates. The measured RAM failed even the user-specified minimum, so provisioning stopped at preflight. C: storage was sufficient for either disk threshold.

The prospective stack remains a unique private Compose network with official pinned PostgreSQL 17, Auth, PostgREST, Kong and Storage services, real platform bootstrap and pg_cron preload/job support. The plan publishes only Kong explicitly to `127.0.0.1`, uses the database socket through Docker exec, and verifies both Docker binding fields, Windows TCP listeners, non-loopback reachability and local database identity before applying migrations. No services were provisioned, so runtime listener isolation, resource consumption and rehearsal duration are unmeasured. No project SQL, fixtures, migrations or ledger operations ran. The shared project `xkpikqcytpfjezzgaxgf` was never a target.

### Individual rehearsal results

Each cell below denotes an unexecuted case blocked by the resource gate. Clean-install migration execution and ACL checks must pass before the synthetic upgrade and PHP stages. No synthetic baseline was constructed. The 14-entry shared audit baseline remains the comparison source. No before/after local ledger, data preservation or clean-install versus upgrade comparison exists for this attempt. The two absent-from-ledger Doctor files still require baseline effect verification. Any extra reconciliation beyond the approved Admin and resolver ledger actions must stop for review.

| Clean install | Result | Synthetic upgrade | Result | Real PHP | Result |
| --- | --- | --- | --- | --- | --- |
| CI-01 | Blocked | UP-01 | Blocked | PR-01 | Blocked |
| CI-02 | Blocked | UP-02 | Blocked | PR-02 | Blocked |
| CI-03 | Blocked | UP-03 | Blocked | PR-03 | Blocked |
| CI-04 | Blocked | UP-04 | Blocked | PR-04 | Blocked |
| CI-05 | Blocked | UP-05 | Blocked | PR-05 | Blocked |
| CI-06 | Blocked | UP-06 | Blocked | PR-06 | Blocked |
| CI-07 | Blocked | UP-07 | Blocked | PR-07 | Blocked |
| CI-08 | Blocked | UP-08 | Blocked | PR-08 | Blocked |
| CI-09 | Blocked | UP-09 | Blocked | PR-09 | Blocked |
| CI-10 | Blocked | UP-10 | Blocked | PR-10 | Blocked |
| CI-11 | Blocked | UP-11 | Blocked | PR-11 | Blocked |
| CI-12 | Blocked | UP-12 | Blocked | PR-12 | Blocked |
| CI-13 | Blocked | UP-13 | Blocked | PR-13 | Blocked |
| CI-14 | Blocked | UP-14 | Blocked | PR-14 | Blocked |
| CI-15 | Blocked | UP-15 | Blocked | PR-15 | Blocked |
| CI-16 | Blocked | UP-16 | Blocked | PR-16 | Blocked |
| CI-17 | Blocked | UP-17 | Blocked | PR-17 | Blocked |
| CI-18 | Blocked | UP-18 | Blocked | PR-18 | Blocked |
| CI-19 | Blocked | UP-19 | Blocked | PR-19 | Blocked |
| CI-20 | Blocked | UP-20 | Blocked | PR-20 | Blocked |
| — | — | UP-21 | Blocked | PR-21 | Blocked |
| — | — | UP-22 | Blocked | PR-22 | Blocked |
| — | — | UP-23 | Blocked | PR-23 | Blocked |
| — | — | UP-24 | Blocked | PR-24 | Blocked |
| — | — | UP-25 | Blocked | PR-25 | Blocked |
| — | — | UP-26 | Blocked | — | — |
| — | — | UP-27 | Blocked | — | — |

**New functional totals** — 0 passed, 0 failed, 0 partial, 72 blocked (20 CI, 27 UP and 25 PR). Historical validation remains **321/321**. Static manifest verification and cleanup are outside that tally. No browser session or regression rerun was started.

**07D.4D No-Go.** Resume 07D.4C after the resource gate passes. Finish the clean chain and real grants checks, verify synthetic baseline fidelity, then complete local reconciliation, bulk upgrade, PHP and parity checks. Shared operations remain separately gated.

Cleanup verified deletion of the temporary manifest workspace. C: had 50.787 GiB free at cleanup. There were no newly provisioned containers, images, volumes, networks, credentials or listeners to remove.


## M08D - Patient Profile source integration and regression verification

The Patient owner confirmed 25/25 manual browser acceptance checks for M08C.2. The accepted hosted test baseline comprises 436 earlier checks, 30/30 CLOUD-05 fixture checks, 60/60 M08C.2 automated integration checks and 25/25 M08C.2 manual checks, for **551/551 historical checks**. The separate M07D.4C rehearsal still has **72 blocked checks**.

Applied the accepted profile page changes and three profile-specific CSS rules. Merged only the profile field policy, snapshot, validation and RPC methods into PatientService. Profile editing requires the environment flag `CLINIC_PATIENT_PROFILE_EDIT_ENABLED=1`. Both Patient feature flags default off and were left disabled in the normal runtime. The regression harness enables profile editing only in a disposable source copy with a loopback mock endpoint. The existing bulk implementation and both M07 migration contents were preserved.

Added the exact unstaged candidate `20261201000000_update_patient_profile.sql` with SHA-256 `CB07137A6532B4ABD20E5B2D1A70AB61AEBA11BFA2BD6EB67502A4694E1F9A4E`. The version is available in the working tree baseline and local Git references. Shared ledger uniqueness and production application remain pending authorized review. The resolver SHA-256 remains `DC4393CF05AC2689A32BFCF48561B81B7CC709FDEBCE3F633ED736FEAC807107`. The bulk migration SHA-256 remains `A9F25AB2CFB6F1D26E643E88F216B90E5ECF8DC83EFCAB85F94204BE679E5B3A`. The recovery snapshot is outside the repository and contains starting source copies and their SHA-256 manifest. It excludes local configuration and runtime secrets.

| Newly executed M08D group | Result |
| --- | --- |
| Profile field validation and default-off PHP checks | 12/12 |
| Profile HTTP and RPC boundary checks with a loopback fixture | 26/26 |
| Existing Patient HTTP smoke and action dispatch | 16/16 |
| Existing bulk notification service regression | 16/16 |
| Chromium form layout at 1440, 1024, 768, 390 and 320px, plus login, edit and save | 6/6 |
| Rejection of a non-loopback API configuration before application dispatch | 1/1 |
| **M08D total** | **77/77** |

Profile checks covered patch and snapshot payloads, nullable fields, protected-field rejection, invalid input, stale edits, unavailable profiles, malformed responses, uncertain saves without retries, account-bound and single-use tokens, CSRF, private caching, redirects, feature flags, preview isolation and output escaping. Existing Patient checks covered dashboard, doctor search, missing doctor and booking inputs, appointment history and details, cancellation and reschedule dispatch, notification actions, consultation history and missing detail ID, profile, shell, and logout. Successful appointment creation and populated doctor and consultation details remain outside the smoke coverage. All M08D functional checks used synthetic fixtures, and the PHP and whitespace checks passed separately.

The four-field snapshot cannot detect an intervening edit that restores all four original values before the next save. The accepted cloud schema covered Profile Editing and did not rehearse the complete application migration chain. Shared deployment, migration ledger and grant review, and live shared testing remain pending. No database connection or migration execution occurred during M08D. Review the unstaged integration before authorizing shared pre-deployment work or staging.


## M08E - Final integrated source review and regression completion

Reviewed the 14 pending paths on feature/patient at af79f143e0c7c2a2ab84bf9fba4581489a2d936e. The live origin tip matched, the index was empty, and all ten entries in the M08D recovery manifest verified. M08D is accepted at 77/77 on top of 551/551 earlier checks, for 628/628 before M08E. The 72 M07D.4C rehearsal cases remain blocked.

| Severity | Review finding |
| --- | --- |
| Critical, high, medium | None identified in the reviewed Patient integration. Profile and bulk handlers require Patient access, CSRF and account-bound single-use form tokens. SQL scopes writes to the authenticated owner or recipient and restricts execute grants. The profile mutation checks its live Auth session before and after acquiring the row lock and inherits the session-floor check through the role helper. PHP constrains the patch and RPC responses and does not retry uncertain profile or bulk writes. |
| Low | REG-13 is partially covered. Doctor Profile lists assigned clinics. Service selection is part of Book Appointment. Approval is needed to split or revise the requested check. |
| Informational | Both flags are application controls. The authorized SQL RPCs enforce their own caller checks. Keep the flags off through database review and deployment sign-off. The untracked approval package contains historical proposals and remains excluded from the commit plan. The four-field snapshot retains its documented intervening-edit limitation. |

The review found no duplicate methods, RPC argument mismatch, protected-field write path, credential or hosted testing configuration in the current integration. Notification counters distinguish loaded, filtered and global inbox counts. The profile CSS additions are scoped to the form.

### Newly executed regressions

Run node tests/fixtures/patient-profile-regression.cjs --final-review with Node 24 and PHP on PATH, or set PATIENT_TEST_PHP to the PHP executable. The runner uses a disposable copy, a loopback-only mock API and synthetic fixtures. It exercises the real PHP routes and validates the request boundaries. The mock does not establish real booking concurrency, database idempotency, or hosted RLS.

| Check | Result | Coverage |
| --- | --- | --- |
| REG-01 | Pass | Eligible doctor and clinic display |
| REG-02 | Pass | Available slot display |
| REG-03 | Pass | Valid preview and confirmation submission |
| REG-04 | Pass | Booking RPC request ID, slot, service and reason |
| REG-05 | Pass | Confirmation and booking reference |
| REG-06 | Pass | HTTP 303 and one-time confirmation display |
| REG-07 | Pass | Unavailable slot rejected |
| REG-08 | Pass | Replayed confirmation triggers no second booking RPC |
| REG-09 | Pass | CSRF and maximum reason size |
| REG-10 | Pass | Safe backend error message |
| REG-11 | Pass | Populated doctor retrieved |
| REG-12 | Pass | Doctor name and specialization |
| REG-13 | Partial | Assigned clinic verified. Service rendering belongs to Book Appointment |
| REG-14 | Pass | Booking action on eligible profile |
| REG-15 | Pass | Owned appointment links to resolved doctor |
| REG-16 | Pass | Ineligible doctor returns 404 |
| REG-17 | Pass | Invalid identifier rejected before directory lookup |
| REG-18 | Pass | Doctor output escaped |
| REG-19 | Pass | Owned consultation renders |
| REG-20 | Pass | Published summary rendered |
| REG-21 | Pass | Advice and follow-up date |
| REG-22 | Pass | Prescription fields |
| REG-23 | Pass | Published version rendered |
| REG-24 | Pass | Unpublished consultation denied before summary lookup |
| REG-25 | Pass | Foreign consultation denied before summary lookup |
| REG-26 | Pass | Invalid consultation ID returns 400 |
| REG-27 | Pass | Clinical output escaped |
| REG-28 | Pass | Private, no-store response |
| REG-29 | Pass | Profile feature disabled when unset |
| REG-30 | Pass | Bulk feature disabled when unset |
| REG-31 | Pass | Individual notification mutation dispatched and verified |
| REG-32 | Pass | Both features dispatch through the same PatientService with isolated flags enabled |
| REG-33 | Pass | Sidebar and topbar |
| REG-34 | Pass | Login, logout and post-logout guard |
| REG-35 | Pass | Unexpected API target rejected before PHP dispatch |

M08E recorded **34 passed, 0 failed, 1 partial, 0 blocked**. The cumulative record is **662 passes across 663 executed checks**, with REG-13 partial. PHP lint on all six pending PHP files, Node syntax checking, and git diff --check passed separately. Standalone whitespace checks on the untracked files flagged three pre-existing Markdown line breaks in the excluded approval draft. The draft was preserved.

### Migration integrity and hosted feasibility

The complete local inventory has 20 SQL migrations and no duplicate version prefix. The final sequence is:

| Filename | SHA-256 |
| --- | --- |
| 20261128000000_admin_operations_monitoring.sql | 54F4AD77AF1BEDF852939EBFAC33B95A2D7B44F8AF1D82EACEA92F18EC314474 |
| 20261128000001_resolve_patient_appointment_doctor_codes.sql | DC4393CF05AC2689A32BFCF48561B81B7CC709FDEBCE3F633ED736FEAC807107 |
| 20261130000000_mark_patient_notifications_read.sql | A9F25AB2CFB6F1D26E643E88F216B90E5ECF8DC83EFCAB85F94204BE679E5B3A |
| 20261201000000_update_patient_profile.sql | CB07137A6532B4ABD20E5B2D1A70AB61AEBA11BFA2BD6EB67502A4694E1F9A4E |

The resolver is byte-identical to the old path after the repository's checkout line-ending filters. Shared ledger uniqueness remains unverified in this milestone. No SQL was executed.

A hosted rehearsal could replace local Docker if two separately authorized disposable environments or one explicitly recyclable disposable environment can supply independent clean and upgrade baselines. Preserve healthcare-patient-testing and its seven synthetic accounts and three profiles. The Supabase Free plan permits two active projects across owned or administered organizations, 500 MB of database capacity per project and 1 GB of file storage. Actual account slots and capacity were not queried. A sequential rehearsal on a separately authorized environment would require explicit reset approval and recording clean-install results before building the synthetic upgrade baseline.

1. Pin the reviewed 20-file manifest and canonical historical labels, with owners deciding the media worker and consultation deployment gaps. Verify hosted PostgreSQL 17 compatibility, the migration role, managed Auth grants, Auth session-floor and profile-writer semantics, Auth triggers and managed Storage policies and buckets. Verify btree_gist, pg_cron scheduling and job ownership, and private synthetic object access. Use hosted role capabilities and escalate permission mismatches to the owning team.
2. For clean install, start with an empty application schema on an initialized platform, apply the canonical chain in order, and validate Admin guard and aggregate dependencies, RLS, grants, Auth and Storage ownership, cron behavior and ledger identities. Run the 20 clean-install cases.
3. For upgrade, recreate the independently reviewed historical schema and 14-entry ledger with synthetic data. Validate the approved Admin and resolver reconciliation, data preservation, single-application and repeat behavior, then run 27 upgrade and 25 regression cases and compare with the clean install.
4. In each rehearsal, verify the exact profile candidate after its dependencies and confirm managed Auth, ownership and concurrent edit behavior. Leave the M07 result counts distinct from any new profile checks. No rehearsal environment is authorized or provisioned in M08E.

Platform references: [Free plan](https://supabase.com/pricing), [billing limits](https://supabase.com/docs/guides/platform/billing-on-supabase), [managed schemas](https://supabase.com/docs/guides/platform/permissions), [extensions](https://supabase.com/docs/guides/database/extensions), and [Cron](https://supabase.com/docs/guides/cron/install).

### Proposed commit sequence

1. Commit the resolver filename-only correction independently. Verify old and new names and a 100% rename.
2. Commit Bulk Notification migration, notification page changes and only the bulk method hunk in PatientService.
3. Commit Profile Editing migration, profile page, profile-scoped CSS and only the profile method hunk in PatientService.
4. Commit Patient tests and the readiness report. If release owners want documentation split, build each milestone's complete report version in a temporary copy and apply reviewed index-only patches after approval. Save a full pre-staging diff or recovery copy, review each staged delta, and verify the remaining working-tree delta after each commit. Keep the draft approval package, secrets, local instructions, provisioning scripts, runtime and recovery files out of Git.

Only the readiness report and regression runner changed in M08E. The index remains empty. **Go** for review of the integrated source and fixture evidence. **No-Go** for shared deployment, ledger repair or feature activation pending approval of the REG-13 scope, separate rehearsal environment authorization, completed full-chain rehearsal, shared ledger and grant review and explicit release authorization.


## M08E.1 - Regression closure and cloud rehearsal readiness

The approved REG-13 split preserves the application contract. The targeted run used Node and PHP against the existing disposable source copy and fail-closed loopback mock. REG-13A passed for assigned clinic display and exclusion of an unassigned clinic. REG-13B passed for the eligible doctor's service selector, matching clinic and service ID and name, and exclusion of the service from the unassigned clinic. Both are assertions within original REG-13. This closes the original REG-01?35 matrix at **35/35** with 0 failed, 0 partial and 0 blocked. The historical 628/628 were not rerun. The cumulative unique matrix record is **663/663**. All 72 M07D.4C cases remain blocked and unexecuted.

### Hosted capacity and creation gate

Authenticated Supabase CLI 3.4.0 organization and project metadata listings returned two visible organizations, Healthcare Management and Your personal organization, each with one visible active healthy project. No healthcare-patient-rehearsal project was listed. The accepted testing project reports PostgreSQL 17.12.0.002 in Tokyo. PostgreSQL 17 is therefore demonstrated on this account. The CLI lists do not expose organization billing plans, quota-counting ownership roles, free-project eligibility, or live region and version options for a new project. Available Free capacity is unverified. General published choices include Mumbai, Singapore and Tokyo. Free allows two active projects subject to ownership, 500 MB database capacity per project, 1 GB file storage and a 50 MB single-upload ceiling.

**One dashboard action.** Open the New Project form, select the intended organization and verify Free creation eligibility and the available PostgreSQL and region options where shown. Leave the form unsubmitted. Do not pause an existing project to make room. [Billing FAQ](https://supabase.com/docs/guides/platform/billing-faq) ? [Regions](https://supabase.com/docs/guides/platform/regions) ? [Pricing](https://supabase.com/pricing) ? [Upload limits](https://supabase.com/docs/guides/storage/uploads/file-limits)

### Rehearsal manifest and compatibility preflight

Verified all 20 SHA-256 manifest entries with unique version prefixes. Rows 1?17 match the previously recorded raw blobs from main bab39efe3120a81a634c4c11d661e3f4ce4b5348, and the current working copies match after line-ending normalization. Rows 18?19 match the approved local byte hashes in the 07D.4C manifest above. Row 20 is 20261201000000_update_patient_profile.sql with SHA-256 CB07137A6532B4ABD20E5B2D1A70AB61AEBA11BFA2BD6EB67502A4694E1F9A4E. Preserve the recorded historical mapping, including the two original Auth versions and twelve distinct legacy ledger timestamps. Keep Admin at 20261128000000, resolver at 20261128000001, bulk at 20261130000000 and profile at 20261201000000.

| Preflight area | Required evidence on a future authorized disposable target |
| --- | --- |
| PostgreSQL and extensions | PostgreSQL 17 or separately reviewed equivalent. Verify pg_input_is_valid, UUID helpers, btree_gist in extensions and the hosted pg_cron installation and effective grants. |
| Managed Auth | Verify auth.users foreign-key access, auth.uid and auth.jwt, auth.sessions read access for the floor and profile checks, the media helper's FOR SHARE privilege, and supported synthetic Auth provisioning. Confirm current hosted session shape and avoid assuming paid session settings. |
| Managed Storage | 20261126000004 creates policies on storage.objects and inserts storage.buckets rows. 20261126000006 updates storage.buckets limits and reads storage.objects. Supabase directs users to treat Storage metadata as read-only and use the Storage API. A full unchanged hosted replay is gated on an approved compatibility decision for those SQL writes. An API-based equivalent requires explicit owner approval and separate evidence. |
| Cron and worker | 20261127000000 requires CREATE ROLE and grants for doctor_media_worker. Confirm the hosted migration role can create the required nonlogin role and grant only the required access. 20261127000001 schedules expiry and rolling-window jobs. 20261127000003 reads cron.job and reschedules the rolling job. Confirm effective ownership, visibility, same-owner schedule replacement, and private job dependencies. |
| Security and Admin | Verify actual migration and definer owners, ALTER FUNCTION OWNER TO postgres for the profile RPC, empty search paths, effective EXECUTE grants including hosted defaults, RLS and direct table privileges. Confirm Admin monitoring depends on the existing account, appointment, schedule and audit objects and can read auth.users.last_sign_in_at under its reviewed guard. |
| Ledger | Confirm a fresh application ledger with managed platform history intact. Capture ordered filenames, hashes, definitions, effective ACLs and ledger snapshots. Any unsupported privilege or unreconciled history blocks the affected required check. |

Hosted postgres has managed-role limits. A public-schema reset alone cannot reproduce the Auth, Storage, role, extension, cron or ledger starting state. Free-plan project cloning via physical backup is unavailable. Use separate disposable environments. If only one Free slot is available, a separately authorized disposal and fresh provision of the rehearsal environment may be considered after evidence export. It requires explicit lifecycle approval and a fresh full-platform baseline. Preserve both existing cloud projects. [Managed permissions](https://supabase.com/docs/guides/platform/permissions) ? [Storage schema](https://supabase.com/docs/guides/storage/schema/design) ? [Cron](https://supabase.com/docs/guides/cron/install) ? [Project cloning](https://supabase.com/docs/guides/platform/clone-project)

### Run A - Clean installation

1. Obtain project creation and migration approval, confirm Free quota and hosted compatibility, then verify a new disposable reference against the denylist of both existing reference IDs before authenticating a test runtime. Pin the 20-file manifest and select the disposable target explicitly from a temporary workspace.
2. Capture the untouched hosted baseline, including database version, managed Auth and Storage, roles, extensions and cron, empty application schema and application ledger. Verify DNS, credentials/role, and target identity separately. Keep both normal application flags disabled.
3. Apply the approved chain through the CLI in recorded order. Auth and session-floor support precede Doctor shared and clinical foundations. Scheduling, Storage, media, availability and consultation precede Admin and resolver, then bulk and profile. Stop at any privilege, checksum or ordering failure.
4. Run CI-01 through CI-20 unchanged. Capture the ledger, definitions, jobs, Storage behavior, RLS, effective grants and fixture outcomes. Archive the clean endpoint and measurements before any separately approved recycling.

### Run B - Synthetic upgrade

1. Verify an independent fresh hosted starting state. Build the historical application definition from reviewed source and the normalized fingerprint mapping with synthetic fixtures only. Reproduce 14 historical ledger entries, preserving the original labels, equivalent Admin and resolver catalog effects if the approved baseline calls for them, and an absent bulk RPC. Obtain owner decisions for the media worker and consultation files missing from the historical ledger before advancing.
2. Capture pre-upgrade synthetic data, grants, ledger and catalog fingerprints. Reconcile only the explicitly approved Admin and resolver entries when definitions and effective ACLs are equivalent. Apply bulk and profile after prerequisites, then compare pre- and post-upgrade data, repeat behavior and ledger identities. Halt on any unexpected reconciliation requirement.
3. Run UP-01 through UP-27 and PR-01 through PR-25 unchanged against the disposable target, including isolated Patient PHP and synthetic Auth. Compare the final catalog, effective access and application behavior with Run A. Capture evidence before requesting cleanup authorization.
4. Track profile checks separately in each run. Verify exact migration hash and single application, postgres ownership and grants, Auth expiry and floor, invalidated sessions, non-Patient and cross-account denial, no direct table UPDATE, partial and null patch, stale snapshot handling under concurrent writers, and persistence/parity between paths.

### Source and Git status

The 10-entry M08D recovery manifest verified. Only the Patient regression runner and this readiness report changed. Commit order stays resolver rename, bulk integration, profile integration, then tests and documentation. At a separately approved staging step, isolate the two non-overlapping PatientService hunks and review the index after each. Put the entire readiness report in the final documentation commit, or use reviewed index-only patches from temporary complete milestone versions if a split is requested. Exclude the draft approval package and local artifacts.

**No-Go for project creation.** Capacity and managed Storage compatibility remain open and explicit creation approval is still required. This milestone performed no database connection, migration, reset, project creation, or Git staging.
