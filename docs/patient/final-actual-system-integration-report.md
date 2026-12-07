# Patient actual-system integration report

## Status on 6 December 2026

Patient runtime cleanup is implemented. Final application acceptance is pending confirmation of the team-approved Supabase project, an authorized Patient sign-in path and verification against that project. This checkpoint started from clean `feature/patient` at `73b4e554c72b582dd34d1306149eaae720f277a8`. The final commit and verified remote hash are provided in the handoff.

## Backend and runtime

| Environment | Observed configuration and purpose |
| --- | --- |
| Final team backend | Project and normal Patient sign-in route await confirmation. No endpoint selection, hosted record reads, hosted database writes or hosted migration applications occurred during this checkpoint. |
| Team development inspection | Repository instructions identify `healthcare-development` (`xkpikqcytpfjezzgaxgf`) as a read-only catalog inspection target. Current production designation and deployed contract parity are unverified. |
| Hosted Patient testing | Past Patient checkpoints identify `healthcare-patient-testing` (`npraiavmlofapoxbvzof`). Prior verification on that project is testing evidence. |
| Original local development | The ignored workspace environment fallback points to API port 54321. |
| Isolated local development | M02 verified PHP on `http://127.0.0.1:19091`, API on `http://127.0.0.1:55321`, PostgreSQL on 55322 and Mailpit on 55324 for `clinic-patient-012-iso`. The M02 migration ledger matched the 37 repository versions. |
| Automated fixtures | Loopback servers under `tests/` exercise the normal Patient PHP entry points with test responses. These are regression checks. |

The shared Supabase configuration reads process settings before the ignored repository `.env` fallback. The application uses the configured API URL and publishable or legacy anon credential with the signed-in Patient’s access token. Keep deployment credentials in environment configuration. Configure the Patient callback and allowed origin to match the deployed HTTPS app and the confirmed project's Auth settings. The actual-data application URL is pending with the backend confirmation.

## Patient routes and current source contracts

All 16 routes are present. The contracts below describe repository calls, including existing compatible fallbacks where implemented. Hosted rendering, authorized values and relationships, and deployed permissions remain unverified for every route. M02 verified isolated Chrome rendering for all 16 routes before this cleanup.

| Route | Source contract and live acceptance needed |
| --- | --- |
| Dashboard | `get_patient_dashboard_bundle` or existing owned profile, appointment, inbox and eligible service reads. Match displayed identity, history, activity and counts after refresh. |
| Healthcare Services | `list_patient_services_and_availability` and eligible clinic-service fallback. Confirm Administrator-managed eligibility, descriptions, filters and associations. |
| Find Doctors | `list_public_doctors` and services directory. Confirm published profile projection, neutral image fallback, availability and combined filters. |
| Doctor Profile | Published directory projection selected by validated Doctor code. Verify public fields, active assignments and the selected booking link. |
| Book Appointment | Eligible clinic services, Doctor booking slots and `book_doctor_appointment`. Preserve the server-validated appointment review. Verify actual eligibility and initial status under the appointed test procedure. |
| My Appointments | `get_patient_appointments_bundle` or owned history, with approved Doctor-code resolution. Verify staff state changes, filters, sorting and pagination. |
| Appointment Details | `get_patient_appointment_detail_bundle` and owned detail fallbacks. Verify permitted actions, Doctor proposals, versions and foreign-reference denial. |
| Reschedule Appointment | Owned appointment context, eligible slot reads and `reschedule_patient_appointment`. Verify the RPC is deployed and authorized. Mutation requires a designated transaction. |
| Notifications | `get_patient_notifications_bundle` or recipient-scoped reads, existing mark-read RPCs and owned appointment reference lookup. Confirm producers, unread totals and link ownership. |
| Consultations | `list_patient_consultations` supplies consultation ID, reference and completion/publication timestamps. The current projection does not expose Doctor, clinic, service or appointment labels. Obtain an authorized projection if those fields are required in history. |
| Consultation Details | `get_patient_consultation_detail_bundle` or published summary RPC. Verify summary, advice, follow-up and prescription items. Request a permitted field contract before showing any additional clinical notes. |
| My Profile | Authenticated account email/status, owned profile and preference catalog. Verify account status and approved edit/preference contracts. |
| Support Centre | Static 21 approved FAQs, search, categories, expandable answers and existing links, with the authenticated Patient shell. |
| Submit Support Request | Active support clinics, owned appointment choices and `create_patient_support_request`. Verify exact approved staff workflow before hosted acceptance. |
| My Support Requests | `get_patient_support_requests` and `count_patient_support_requests` for owned search, filtering and paging. |
| Support Request Details | `get_patient_support_request` for owned details and retained response fields. Staff replies and status history need an agreed deployment contract. |

## Cleanup and scope

- Removed fictional runtime branches from Appointment Details, My Appointments, Consultations, Consultation Details, Notifications and My Profile. The controllers now enter their existing authorized backend paths. The former consultation preview retry is replaced with a retry retaining the existing validated real consultation ID. The stale preview POST guards remain to reject requests from old preview URLs or forms.
- Removed unreferenced `app/data/patient-appointments.php` and `app/data/patient-doctors.php`. Searches found no source or test dependencies. Kept the server-validated booking review, static FAQ content, approved Patient layout and controls, and meaningful regression suites.
- Updated the existing Patient regression fixture for the retired preview URLs, current services directory response and paginated consultation history. There were no Patient screenshots, logs or browser scripts under the Patient document root requiring removal. Evidence, tests and all 37 historical migrations remain in source control.
- Shared authentication, shared components, RLS, staff source and repository configuration were outside the patch. Account roles, ownership, protected reference handling, CSRF, validation and output escaping retain their existing code paths. Test results cover these boundaries in the mocked harness. Deployed grants and policies still require read-only catalog and Patient-session verification.

## Verification executed for this checkpoint

- PHP lint passed on all six modified Patient controllers. JavaScript syntax and Git whitespace checks passed.
- The existing loopback suite passed 26 profile cases, 16 HTTP smoke assertions and 35 final-review assertions. Those counts refer to test assertions and do not represent coverage of all 16 actual-backend pages.
- Mock-backed Chromium passed profile edit layout and form interaction at desktop, tablet and mobile widths from 320px to 1440px.
- Patient read bundles, service filters, rescheduling, preferences, bulk notifications and owned inbox navigation regression suites passed. The tests exercised authorized read paths, unavailable data, invalid references, invalid CSRF and selected out-of-scope records under fixtures.

## Cross-role dependencies

- Doctor workflow contracts exist in source for published profiles and schedules, appointment transitions, proposed rescheduling and consultation/prescription publication. Actual cross-role verification requires the confirmed project and an authorized Patient account with relevant existing records. Test transitions on the hosted backend require separate authorization.
- Administrator services, clinics and account status have application contracts. The support inbox calls `admin_support_*` over `support_submissions`, `support_messages` and `support_status_events`. Patient support uses `patient_support_requests`. The team must confirm whether these are distinct workflows or name the authorized Patient submission, history, detail and staff response/status projection that joins them. No dual-write or staff-side adapter was added.
- The Receptionist entry point in this checkout delegates to the generic role destination. No verified Receptionist producer is available for appointment confirmation, updates or support. Confirm deployed capabilities with the role owner.
- Consultation and support notification deep links require agreed event type, recipient, reference and destination ownership. The existing owned appointment navigation is preserved. Confirm deployed RPC signatures, grants, RLS and migration ledger before cutover.

## Deployment contents

Include the selected release’s required `public/` entry points and production assets, `app/` source, runtime PHP extensions/dependencies and applicable web-server rules. Set `public/` as the document root. Provide runtime secrets and writable session and application state directories through deployment configuration. Preserve the configuration template, migrations and technical guidance in the release sources. Run any approved database deployment through the team's migration workflow.

Exclude `.git/`, test harnesses and fixtures, ephemeral browser profiles, exported verification screenshots, logs, temporary runners, local environment files, local session and limiter state, and development tools from the served application package. The shared layout and UI showcases remain in the repository and need deployment-owner review before packaging. There is no final submission ZIP or production readiness claim at this checkpoint.

## M08 canonical Patient Support and Administrator integration

The Patient portal now uses the existing hosted `support_submissions` and `support_messages` architecture. The hosted Patient session returned an owned empty request list and an owned empty message list. Direct status-event access returned HTTP 403. The Submit Support Request and My Support Requests pages rendered through the hosted Patient session before it expired. No support request has been submitted to hosted development during this verification.

| Patient field or action | Canonical contract |
| --- | --- |
| Request ID, ownership and reference | `support_submissions.id`, `patient_id` linked to the signed-in account's profile, and generated `reference` |
| General Inquiry, Complaint and Feedback | `inquiry`, `complaint`, and `feedback`. With no clinic these use `type=system` and appear in the System Administrator inbox. Selecting a clinic uses `type=clinic`. |
| Appointment-related Request | `type=clinic`, `category=appointment_request`, an owned appointment and its matching active clinic. The Patient service and the deployed validation trigger enforce the association. |
| Subject and description | `subject` and `message`, 150 and 4,000 characters respectively |
| Submission, update and status | `created_at`, `updated_at` and `status`, with Open, In Progress, Resolved and Closed |
| Staff responses | Ordered `support_messages.body` and `created_at` for the owned submission. Staff identity fields are excluded from the Patient page. |
| Status history | Proposed `list_patient_support_status_history(uuid)` returns only previous status, next status and date for an owned request. The portal shows an unavailable state until the RPC is deployed. |

The submission RPC is `submit_support_request(text,text,text,text,uuid,uuid,uuid)`. It accepts authenticated callers subject to its Patient role guard. The generated request key is unique per Patient. The form reuses the key on retry and distinguishes a duplicate response from a new submission. A successful response redirects to the confirmed request details. List and detail requests use the signed-in Patient's existing grants and RLS. Pagination uses a stable order, and search combines subject, message and reference. The active clinic directory returned the three current eligible clinics. The approved directory exposes clinics with eligible offerings, so a future active clinic outside that catalog needs an additional authorized lookup. An appointment dropdown uses the owned appointment projection.

The existing Administrator service reads and writes through `admin_support_overview`, `admin_support_detail`, `admin_support_reply`, and `admin_support_set_status`. Its scope is system inquiries, complaints and feedback. The trigger notifies eligible System Administrators for system requests. Replies and status changes generate Patient notifications. The status graph allows Open to In Progress or Resolved, In Progress to Resolved or Closed, Resolved to In Progress or Closed, and Closed to In Progress. A clinic-scoped request is stored, but the System Administrator inbox does not expose it. Clinic reply routing requires the team's decision and designated owner. Administrator source was preserved.

The small history migration candidate is `20261215000000_patient_support_status_history.sql`. It depends on canonical support tables, existing Patient profiles, Auth identity, application-access and Doctor-schema role helpers. It adds one security-definer read function with an empty search path, explicit Patient role, ownership and active application-access checks, restricted EXECUTE grants and no actor identifiers. It leaves existing tables and Administrator RPCs intact. Validate and deploy separately. Roll back by revoking execution and dropping only the new function in one transaction after separate approval. The previous local Patient support migrations are not a deployment path for the hosted system.

Isolated tests used an empty local mirror of the canonical support schema, constraints, role checks, submission RPC and triggers. They verified a persisted request and redirect, duplicate replay returning the same request, CSRF and length validation, escaped stored HTML, combined filters, page clamping, foreign-request denial and signed-out denial. Chrome verified all 21 FAQs, search, category filtering, empty search, keyboard expansion and navigation. All four support pages, including populated isolated details, rendered without horizontal overflow at 1440, 768 and 390 CSS pixels. PHP lint, 19 read-bundle checks, 35 focused Patient checks and whitespace checks passed.

The authorized live handoff is pending a fresh private Patient sign-in and approval for one non-sensitive system inquiry. Once it persists, the authorized System Administrator should open that exact reference in Support Inbox, send an accurate verification reply, and resolve it through the existing interface. The Patient must then revisit the request and verify the stored reply, timestamp, status and history. No Administrator sign-in or live reply has been performed. Migration approval and manual browser acceptance remain pending. No M08 code commit or push has been made. GitHub still reports `1fd10d5b7a5fb15d403f8ee2926edc5e7f660a3e` on `feature/patient`.

The isolated appointment-related flow also passed. It accepted an owned appointment with the matching clinic, displayed the saved clinic and owned appointment link, and rejected a different clinic and a foreign appointment. The hosted sign-in page was reopened in the existing Chrome profile after the session expired.
The hosted CLI dry run succeeded and listed only 20261215000000_patient_support_status_history.sql. The migration has not been applied.

## M08 hosted finalisation checkpoint

The existing Chrome session authenticated to `healthcare-development` as an active Patient with a matching profile. The authorized support projection initially returned zero rows. PHP lint, the 35 focused Patient checks, the 19 read-bundle checks and Git whitespace verification passed again.

The user separately approved the history migration and the exact system inquiry. The CLI applied only `20261215000000_patient_support_status_history.sql`, SHA-256 `6192265c4d15ba091ed107ba6c58d525b54a8e5ec3d821ca19cc0a456d266a1c`. The hosted ledger contains that version. EXECUTE is granted to authenticated, and the function checks Patient access and ownership. Catalog checks confirmed anon and service_role lack execution and authenticated has no direct SELECT on the event table. The function exposes only from-status, to-status and event time.

The approved Patient form was submitted once. The saved request key reconciled to `SUP001`, an Open system General Inquiry submitted on 7 December 2026 at 06:14:22 Asia/Colombo, without clinic or appointment links. One System Administrator notification was recorded. The application session expired before authenticated post-submit navigation and owned list/detail rendering could be confirmed. The Patient login was reopened in the existing Chrome profile. The handoff request asks an authorized System Administrator to reply to and resolve SUP001 using the existing Support Inbox. Patient-side verification of the actual reply, status, timestamp and status history is pending the team action and private sign-in.

The hosted function inventory and repository source review found the system Administrator consumers and the Patient submission/history contracts. No Clinic, Doctor or Receptionist consumer for clinic-scoped support was found. The team needs to assign an authorized recipient and supply a clinic-scoped inbox, reply and status workflow. Existing routing remains in use.

The user confirmed M08 manual browser acceptance and authorised Git closure on 7 December 2026. The last authenticated Patient check showed SUP001 Open with status history available and zero visible staff replies. Administrator handoff and clinic-level routing remain pending.

## M09 — Patient notifications and appointment reminders

### Hosted verification

The read-only Supabase CLI inspection targeted `healthcare-development` (`xkpikqcytpfjezzgaxgf`). The ledger contains `20261130000000` for bulk notification reads, `20261215000000` for Patient support history and `20261216000000` for existing Patient preferences. The support-history RPC is present and the authenticated Patient opened SUP001, which remains Open. The Administrator reply and resolution and separate manual acceptance of the M08 changes remain pending. The canonical support tables are `support_submissions`, `support_messages` and `support_status_events`.

| Contract | Hosted verification |
|---|---|
| Inbox | `public.notifications` has a UUID PK, recipient UUID, event key, type, title, message, created and read timestamps, read flag and optional typed UUID reference. The recipient/date index supports inbox ordering. RLS restricts reads to the current recipient with application access. Anonymous SELECT and authenticated direct UPDATE are denied. |
| List and badge | The hosted catalog lacks the optional `get_patient_notifications_bundle(integer)` and `get_patient_dashboard_bundle(integer)` RPCs. The application uses its existing recipient-filtered REST list and exact unread count. The Inbox, Dashboard and topbar showed two unread on the authenticated hosted session. A count failure reports unavailable and the inbox can still display an available list. |
| Individual read | `mark_doctor_module_notification_read(uuid)` checks application access and updates only an unread row with the selected ID and current recipient. The Patient handler uses CSRF, verifies recipient-scoped state before and after the void RPC, and distinguishes repeated or unconfirmed actions. |
| Bulk read | `mark_patient_notifications_read()` is deployed with authenticated-only application execution. It checks the active Patient through `doctor_internal.role()`, restricts updates to the current recipient and returns the affected count. The tracked migration is already recorded and requires no replay. The authenticated hosted inbox displayed the bulk action. The existing explicit environment override can turn it off. |
| Appointment producers | Observed hosted notification types include booking, confirmation, rescheduling and cancellation. Hosted appointment producers and event handling are present. The signed-in inbox showed one confirmation and one cancellation, and both opened their owned Appointment Details pages. Missing appointment references can fall back to My Appointments. |
| Consultation producer | Initial consultation publication completes the appointment. The amendment path emits `consultation_amended` with a consultation reference. The inbox resolves the reference through the published Patient consultation history contract before offering a details link. Populated hosted navigation requires a genuine Doctor publication or amendment. |
| Support producers | `admin_support_reply` and `admin_support_set_status` contain Patient notification producers for eligible replies and status changes, including resolution. The inbox resolves a support reference against the signed-in Patient's owned submissions. No matching support notification was present in the signed-in inbox. |

The inbox displays escaped notification text, categories, timestamps in Asia/Colombo, read state and authorised record references. Category and All/Unread/Read filters combine over the latest 50 records. Hosted category filtering reduced the two unread entries to the one matching category. Search and pagination were outside the existing approved inbox contract. The authenticated inbox had no horizontal overflow at 1440, 768 and 390 CSS pixels.

### Preference and reminder review

Existing Patient preferences default to reminders enabled at 24 hours and support 1, 2, 6, 12, 24, 48 and 72 hours. Disabled preferences require a null lead time. The RPC requires an active Patient session, checks expected values and accepts only preference fields. Disposable SQL verified a saved interval, disabled state, invalid interval and protected-field rejection, and exact restoration, with the test transaction rolled back. Hosted preferences were read only during M09.

`supabase/migrations/20261207000000_patient_appointment_reminders.sql` was introduced in commit `0d53ba7` and its SHA-256 matches `B224A6C9AA93BE8CDE936643437D4D691C806A27A73B18055AA3E58EEC524DA5`. No reminder SQL changed. The migration requires the existing account, profile, appointment and notification contracts, the unique `(recipient_id,event_key)` index and pg_cron. It ensures the private `patient_internal` schema exists, revokes application role access and installs the `postgres`-owned, SECURITY INVOKER function `patient_internal.generate_appointment_reminders()`. The five-minute `patient-appointment-reminders` job runs as `postgres`. Active Patients receive reminders for upcoming pending or confirmed appointments within their configured lead time. The generator derives the recipient from the appointment's profile, uses epoch seconds from the current appointment start for the deduplication key and uses row locks and conflict handling for concurrency.

The hosted catalog showed pg_cron, two existing Doctor jobs, no Patient reminder job or generator, and no reminder migration ledger entry. A read-only aggregate returned three eligible appointments at inspection time. Activation could create real in-app reminder records for existing eligible Patients. The user chose to keep the hosted scheduler off and keep both hosted notifications unread. There was no hosted database deployment or notification write. If approval is granted later, use a CLI dry run for the exact migration alone and verify the ledger, grants, job and next scheduled execution. A separately authorised rollback would unschedule `patient-appointment-reminders` and drop only the generator in one transaction, keeping the shared private schema and historical notifications.

### Isolated verification

| Test | Result |
|---|---|
| REM-TC01–06 | Passed in disposable SQL. Due pending and confirmed appointments generated reminders. Opted-out, outside-window, cancelled, completed and past appointments were excluded. Unsupported statuses and restricted accounts were also excluded. |
| REM-TC07–09 | Passed in disposable SQL. Repeat runs, timezone and ordinary version changes did not duplicate reminders. Rescheduling evaluated the new start, and recipient and appointment reference matched. |
| REM-TC10 | Passed through real isolated HTTP. A signed-in synthetic Patient opened the matching Appointment Details page from a genuine reminder in the isolated Supabase inbox. The same appointment reference path also passed for two genuine hosted appointment notifications. |
| REM-TC11 | Passed in disposable SQL. Two generator sessions overlapped while the first held its transaction open. First session inserted one row and the overlapping session inserted zero. |
| REM-TC12 | Passed with real disposable pg_cron. A new synthetic appointment had zero reminders at 06:59:37 Asia/Colombo. Disposable job 5, run 1056 succeeded at 07:00:00 on 7 December 2026. At 07:00:20 the appointment had exactly one reminder owned by the expected Patient. No manual generator invocation was used for this appointment. |

Rollback-only RLS tests used two synthetic Patient identities. Recipient-visible rows, individual read persistence, stable repeat timestamp, absent and foreign IDs, bulk read and repeat, foreign read-state preservation and anonymous denial passed. The disposable bulk function has a stricter auth-session check than the hosted function, so the isolated test used an existing synthetic session. PHP suites and the browser-oriented regression cover CSRF handling, failed mutation responses, signed-out denial and wrong-role denial. The 35 focused checks, 19 read-bundle checks, 52 preference checks, 7 inbox navigation checks, 32 reschedule/filter checks, bulk response checks and dirty-form checks passed. The read-bundle mock server logs now go to a file so unread pipes cannot stall its server on Windows.

### Acceptance and Git

M09 source and verification changes are in `app/services/patient-service.php`, `public/patient/notifications.php`, `tests/fixtures/patient-profile-regression.cjs`, `tests/pat-req-14-inbox-navigation.php`, `tests/patient-read-bundles-mocked.php` and this report. The checkout also contains earlier M08 edits, including shared-file hunks and local configuration. The user chose to leave M09 unstaged for review, and separate M08 acceptance is also pending. The live remote branch was verified at `76732a1bbe4027c4f6c65363c0e2f165fa2443f1`. The authenticated Notifications page was left open in Chrome. Hosted automatic delivery and populated consultation and support notifications remain open. M10 has not started.

### Finalisation recheck — 7 December 2026

The user explicitly chose to keep M09 unstaged for review. Manual acceptance remains pending. The notification changes in `patient-service.php` and the M09 sections of this report can be staged separately from the existing M08 support hunks after acceptance. M08 remains under separate acceptance, including the clinic-level routing dependency. No M08 or M09 files were staged, committed or pushed. A fresh live remote read confirmed `feature/patient` at `76732a1bbe4027c4f6c65363c0e2f165fa2443f1`.

The hosted Patient inbox and Dashboard still showed two unread notifications. The read RPCs and deployed support-history ledger entry were reconfirmed. The reminder migration checksum matched again, and Git identifies its provenance as `0d53ba79edfadbbf74b8cbaf39106d264a8a7800`. The current read-only estimate was three eligible appointments. The hosted scheduler contains the two existing Doctor jobs. The Patient reminder ledger entry, private generator and scheduled job remain absent, consistent with the user's prior decision to keep the scheduler off. No hosted records were changed and hosted automatic execution and delivery remain unverified. The isolated REM-TC01–REM-TC12 evidence and successful pg_cron run 1056 recorded above remain applicable.

The authorised Patient view showed SUP001 as Open with status history available and zero visible staff replies. The Administrator handoff remains pending. The authenticated Notifications page was returned to the foreground in Chrome after verification.

Final checks passed for PHP lint, JavaScript syntax, 35 focused regressions, 19 read-bundle checks, 52 preference checks, 7 inbox navigation checks, 32 reschedule and filter checks, bulk response checks, dirty forms and Git whitespace. The checkout retains all 16 Patient pages and all 21 FAQs.

The user subsequently confirmed M09 manual browser acceptance on 7 December 2026 and authorised separate milestone commits and a normal push to `feature/patient`. Hosted reminder activation and notification read-state mutations remain excluded from that approval.
