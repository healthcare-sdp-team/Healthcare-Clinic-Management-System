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
