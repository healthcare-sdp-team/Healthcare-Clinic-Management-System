# M02 Patient runtime and integration readiness

**Verified 6 December 2026.** Real synthetic Patient authentication, logout, protected-page denial and re-login passed. All 16 approved Patient pages passed the authenticated Chrome smoke check at `http://127.0.0.1:19091`. The legacy IPv6 listener fault remains isolated from the canonical runtime. M03 execution awaits approval.

## Git baseline and scope

- Started clean on `feature/patient` at `54f3c8272cc060472383739a9c640f1d16bbd8f3`, tracking `origin/feature/patient`. The live GitHub Patient hash matched. Live `main` at `5740066a93709a04e7d3bbd342e4679c9ea08f49` was an ancestor, with 32 commits confined to the Patient branch relative to that reference. The local `main` was 95 commits behind cached `origin/main`.
- Existing Patient checkpoints include approved layouts `5886e37`, isolated workflow verification `26626d7` and reminder timing evidence `bd3a921`.
- The supplied ZIP’s equivalence to the starting checkout was accepted at the M01 checkpoint. Comparison with the independent newer team archive is pending. The supplied ZIP was not rechecked.
- This report is the sole tracked M02 change. The approved Patient templates, shell, Patient CSS, Patient service and historical migrations have no differences from the reviewed approved checkpoint on the checked paths. M02 left all Doctor, Administrator, Receptionist and shared application source intact.

## PHP diagnosis and runtime disposition

| Listener | Login GET | Live process findings |
| --- | --- | --- |
| `localhost:8000` and `[::1]:8000` | 503 | IPv6 process 10164 ran `C:\xampp\php\php.exe -S localhost:8000 -t public` from this checkout. A loopback diagnostic reproduced the session error in that live process. |
| `127.0.0.1:8000` | 200 | Separate PHP process 22088. The temporary probe URL returned 404, so its document root and effective settings could not be confirmed. |
| `127.0.0.1:19091` | 200 | Canonical PHP process 28228 served this checkout’s `public` root. Session initialization succeeded without warnings. |
| `127.0.0.1:19092` | Diagnostic 200 | Separate process 32376 served the same public root with the same tested session/backend/callback settings as 19091. The purpose of this listener as a security test runtime was unconfirmed. |

The IPv6 process loaded `C:\xampp\php\php.ini` with no additional INI files and used the `files` session handler. Its effective save directory, `C:\xampp\tmp`, existed and was unwritable to that process. The live diagnostic captured `session_start(): open(C:\xampp\tmp\sess_[redacted] O_RDWR) failed: Permission denied (13)` followed by failure to read session data. Shared Auth returned HTTP 503 when session startup failed. The configured PHP error-log file was absent, so the live diagnostic supplied the direct evidence. The temporary diagnostic was removed.

The existing canonical IPv4 process loaded the same INI, handler and save directory and reported write access. It was retained, with `SUPABASE_URL` effectively set to isolated port 55321, callback set to `http://127.0.0.1:19091/auth/callback.php` and allowed callback origin set to `http://127.0.0.1:19091`. Explicit process settings superseded the ignored repository environment fallback, which pointed at port 54321. A controlled PHP probe separately confirmed a writable, per-process `session.save_path` override fixes the failure for a managed runner. Use that override if relaunching PHP under that runner. The working canonical listener required no restart or configuration edit. The legacy listener, global INI, filesystem ACLs and shared Auth were left untouched.

## Isolated Supabase and browser authentication

- Docker contained the existing `clinic-patient-012-iso` database, Kong, Auth, PostgREST, storage, realtime, metadata and Mailpit services. Auth on `55321` and Mailpit on `55324` returned HTTP 200. PostgreSQL on `55322` accepted a TCP connection and read-only SQL succeeded inside the isolated container.
- The isolated Auth site URL and allowed callback matched the canonical PHP origin and callback. The real recovery emails in isolated Mailpit used that exact callback, and application confirmation succeeded.
- Two existing confirmed synthetic Patient accounts supplied the fixtures. Their passwords were recovered through the normal isolated application flow because prior test passwords were generated at runtime. The second recovery respected the application’s per-IP cooldown. Chrome submitted the real login form and reached the Patient Dashboard. Chrome also posted the real logout form with its CSRF field, was redirected to login on a protected Dashboard request, then signed in again. The final authenticated Dashboard was left open in the existing headed Chrome window.
- Gateway logs recorded HTTP 200 for authenticated account access, the Dashboard bundle, appointment and consultation bundles, eligible services and booking slots, notifications, Patient profile and support history/detail. These live requests verified the isolated PostgREST data path.
- The isolated ledger and tracked numbered SQL filenames contained exactly the same 37 versions. This is version parity. Migration body checksums were outside this check. RLS was enabled on the inspected appointments, consultations, notifications, prescription items and support requests tables.
- Aside from ordinary authentication state and password recovery for the two isolated fixtures, the smoke checks reused existing records. No business records were created or changed. No database reset, migration application, ledger edit or RLS change occurred. M02 did not operate on the hosted or original local database.

## Authenticated Chrome smoke results

Each route rendered HTTP 200 with the expected page content, Patient sidebar and topbar. The run recorded zero JavaScript errors, failed resource requests and broken images across these checks. Form controls were present where exercised for booking, filtering, rescheduling and support submission. The checks covered rendering and navigation with existing fixtures. They did not submit business forms or repeat the full responsive and cross-browser acceptance suite.

| Approved page | Route under `/patient/` | Observed result |
| --- | --- | --- |
| Dashboard | `index.php` | Pass. Dashboard grid and live bundle. |
| Healthcare Services | `services.php` | Pass. Service grid and filter controls. |
| Find Doctors | `doctors.php` | Pass. Directory grid and filters. |
| Doctor Profile | `doctor-profile.php` | Pass. Existing public Doctor profile header. |
| Book Appointment | `book-appointment.php` | Pass. Booking layout and controls for an eligible Doctor service. |
| My Appointments | `appointments.php` | Pass. Appointment cards and filters. |
| Appointment Details | `appointment-details.php` | Pass. Owned appointment details. |
| Reschedule Appointment | `reschedule-appointment.php` | Pass. Eligible future appointment and reschedule controls on the second synthetic account. |
| Notifications | `notifications.php` | Pass. Inbox and summary. |
| Consultations | `consultations.php` | Pass. Consultation cards and filters. |
| Consultation Details | `consultation-details.php` | Pass. Owned published consultation details. |
| My Profile | `profile.php` | Pass. Profile summary. Profile mutation was outside the smoke check. |
| Support Centre | `support.php` | Pass. Support heading and controls. |
| Submit Support Request | `submit-support-request.php` | Pass. Existing support form and controls. |
| My Support Requests | `my-support-requests.php` | Pass. History toolbar and live owned list. |
| Support Request Details | `support-request-details.php` | Pass. Existing owned request and details section. |

## Doctor integration readiness

The isolated catalog showed two confirmed active synthetic Doctor accounts, two public profiles, two active Doctor-to-clinic-service assignments, two active clinic-service links, three active working schedule rows and 49 future available slots at query time. There were two published consultation versions and one prescription item linked to a published version. Doctor credentials and interactive access were outside M02. Counts refer to isolated records at the time of inspection.

| M03 scenario | Verified contract and prerequisite |
| --- | --- |
| Directory and booking | `list_public_doctors`, `list_doctor_booking_slots` and `book_doctor_appointment` exist. Select a public Doctor with an active clinic-service assignment and eligible future slots. Reserve distinct test slots for booking and proposal tests. |
| Confirmation and cancellation | `change_doctor_appointment_status(appointment, expected_version, next_status, reason)` exists. Use an independently authenticated Doctor who owns the appointment and verify Patient status and the recipient event after each transition. |
| Doctor-proposed reschedule | `request_doctor_appointment_reschedule(appointment, proposed_slot, expected_version, reason)` and `respond_to_doctor_appointment_reschedule(request, accept)` exist. Capture the current version and use an eligible alternate slot. Verify ownership, expiry, and resulting slot and appointment states. |
| Consultation and prescription | `complete_doctor_consultation`, `amend_doctor_consultation`, `publish_doctor_consultation_version` and Patient consultation detail reads exist. Use a Doctor-owned appointment eligible for completion, keep the version timestamp for the publication check, and compare the owned Patient view and prescription items after publication. |
| Notifications | Source defines appointment confirmation/cancellation and the Patient inbox labels `reschedule_requested` as a proposal. Isolated rows showed appointment created, cancelled, rescheduled and reminder events. Verify Doctor-to-Patient recipient, reference and link behavior with actual transitions in M03. Consultation and support notification routing still require agreed producer contracts. |

The inspected Doctor transition and publication RPCs had authenticated-role execute grants. Role ownership and state transitions still need end-to-end confirmation. Before M03, confirm access to one authorized synthetic Doctor fixture with the Doctor owner, associate it with the selected clinic/service and recheck slot eligibility. Use distinct Patient and Doctor sessions when M03 is approved.

## Open team dependencies

- Independent newer team archive or verified Git ref.
- Administrator support scope and category/status mapping, plus versioned RPC definitions. No `admin_support%` functions appeared in the isolated catalog. M01 documented the different source contracts.
- Receptionist implementation and team ownership of confirmation and check-in.
- Consultation and support notification event names, recipient rules and owned deep links.
- Remaining Step 06 checks, including simultaneous scheduling operations, JWT lifecycle, full ownership and CSRF matrices, controlled cron attribution, live support idempotency, registration replay/atomicity and other browsers.

## Evidence and Git validation

The sanitized Chrome run record and Dashboard screenshot are in `%TEMP%\clinic-patient-012-iso\m02-evidence\results.json` and `%TEMP%\clinic-patient-012-iso\m02-evidence\authenticated-dashboard.png`. They remain outside the Git working tree. The controlled PHP session probe passed syntax validation. There are no tracked PHP changes to lint. The report was checked for whitespace and reviewed as the explicit documentation-only Git change. The final commit and live remote verification are recorded in the milestone handoff.
