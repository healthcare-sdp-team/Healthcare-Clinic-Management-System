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
