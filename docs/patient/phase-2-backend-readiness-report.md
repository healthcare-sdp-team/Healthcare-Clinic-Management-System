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
