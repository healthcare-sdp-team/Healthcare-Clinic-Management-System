# M20 Patient Checkpoint Report

## Final corrective acceptance

The original M20 application checkpoint was published at `123e221`. Subsequent manual review reopened acceptance for the corrections below. On 2026-12-04, the user confirmed corrected browser acceptance and explicitly approved staging, committing and pushing the Patient corrections. Manual verification covered consistent counts, APT015 rescheduling, success feedback, the updated date and time after refresh and across pages, and responsive form usability.

**M20 application development and manual acceptance are complete.** The user confirmed that all 10 manual checks passed. In the synthetic environment, appointment `APT015` moved from 7 December 2026, 10:33–11:03 AM, to 9 December 2026, 9:30–10:00 AM (Asia/Colombo). The appointment remained Confirmed, and the success notification displayed.

The topbar correction (`48c33d5`) and consistency and persistence corrections (`b4272a5`) were published to `origin/feature/patient` and verified before this documentation update.

- The old loopback mock authenticated correctly. Its request log recorded a Dashboard bundle request followed by the fallback profile, notifications, services and appointment requests. Direct mock probes returned HTTP 404 and `PGRST202` for both the Dashboard bundle and the eligible-services fallback. The fallback loads services as part of assembling the bundle, so its exception occurred before the controller received the profile. This explains the profile notice, both unavailable counts, the unavailable upcoming and recent lists, and the independent healthcare services error. The previous Chromium run checked that the Dashboard route opened and could navigate to appointments. It did not assert the Dashboard's data or topbar after client-side navigation.
- The old mock explicitly returned an empty notifications array and `Content-Range: */0`. Zero reflected those fixture inputs. The corrected fixture supplies one unread notification, one upcoming appointment (`APT015`), one completed appointment (`APT014`), a synthetic profile, and a healthcare service.
- The Patient shell lived across client-side navigation and tried to update `.dashboard-topbar-title`, which the rendered topbar does not contain. It now updates the actual heading container, including breadcrumbs and title, using the destination markup. The browser regression traverses Find Doctors and back to the Dashboard in the same document and asserts both titles.
- The M20 harness now serves both the automated review and manual fixture, using loopback mock authentication, the normal Patient login form, and a per-run writable PHP session directory. The repeatable Chromium runner validates Dashboard data and the prior appointment and rescheduling scenarios, and restores the synthetic state after testing.

The nine PHP suites passed **184/184** after adding one Dashboard assertion. Chromium passed **27/27**, retaining the original 22 scenarios and adding Dashboard content, client-side header navigation, and three Dashboard viewport checks. [Recheck results and nine screenshots](m20-browser-recheck/). PHP and JavaScript syntax and Git whitespace checks passed. The pending migration checksum is unchanged. The hosted database and ledger were not accessed for this corrective work.

### Appointment consistency and rescheduling persistence recheck

Chromium reproduced the reported counts on the running manual fixture. Dashboard returned one upcoming appointment, one completed appointment and one unread notification. My Appointments returned 105 total and upcoming appointments and zero completed and cancelled because its RPC was fed the pagination stress dataset. Both application pages use the same upcoming status and future-time rules. The acceptance fixture now uses one appointment collection across Dashboard, My Appointments and Details. The synthetic 105-row fixture is enabled only during pagination and filter checks.

A fresh browser submission selected the 9 December 2026, 9:30–10:00 AM slot. The form passed CSRF and single-use token validation, invoked the mock RPC with a slot and expected version 1, and received a 303 redirect to Details with the success message. The old mock returned version 2 without writing the fixture, leaving the original 7 December appointment start on disk. This reproduces the unchanged time with a confirmed submission. The original manual screenshots cannot independently establish the outcome of that earlier submission. The reproduced success message was a one-time session flash. Details fetched the appointment again after the redirect.

The fixture RPC now validates the appointment, selected slot and expected version, updates the stored slot and start/end, increments the version, and makes the former slot available before returning success. The acceptance bundle and detail reads use this stored collection. The Patient topbar correction was published separately.

- The nine PHP suites passed **186/186**, with two new consistency and persistence assertions. Existing CSRF, expiry, replay and pagination cases still pass.
- Chromium passed **29/29**. It verified the two-row acceptance list, isolated 105-row pagination, 303 and confirmation, the selected date and both times on all three pages, persistence after refresh, one-time flash consumption, and desktop, tablet and mobile layouts. [Before-and-after screenshots and browser results](m20-persistence-evidence/).
- Final validation reproduced **215/215 automated checks** across the PHP and Chromium runs. PHP and JavaScript syntax and Git whitespace checks passed. The corrective commits build on `123e221e4c6d09ffa98c546dca7fa6927a8dfff4` and preserve the original M20 commits. The pending migration checksum is unchanged.

M20 application closure covers the Patient topbar correction, the shared synthetic fixture state across Patient pages, and the regression runner and evidence. The pending migration remains separate and untracked. M18–M20 ledger reconciliation remains a team-level task, and the verified matching hosted RPC does not require redeployment. The next planned milestone is **M21, Automatic Appointment Reminders**. It awaits user approval before implementation.

- Date: 2026-12-04
- Branch: `feature/patient`
- Repository: Healthcare-Clinic-Management-System

## Scope

This checkpoint covers Patient-role appointment rescheduling, appointment filters and pagination, related local regression validation, and read-only migration evidence review. No Doctor, Admin or Receptionist implementation was changed. The hosted RPC matches the pending local migration file, which remains untracked.

## Validation results

| Area | Result |
| --- | --- |
| PHP runtime | PHP 8.2.12 at `C:\xampp\php\php.exe` |
| M20 mocked regression | 28/28 passed |
| Inbox navigation regression | 7/7 passed after test-server session-path isolation |
| Profile-cache security regression | 6/6 passed after per-run port isolation; prior hang not reproduced |
| Patient preferences | 52/52 passed |
| Patient read bundles | 13/13 passed |
| Patient services directory | 20/20 passed |
| Patient registration | 29/29 passed with the documented callback-origin test configuration |
| Patient bulk notifications | 16/16 passed |
| Patient profile edit | 12/12 named cases passed |
| Total reproduced | 183/183 named checks across nine suites, all exit code 0 |
| PHP syntax checks | Passed for reviewed and adjusted PHP test/application files |
| `git diff --check` | Passed |

The callback-origin configuration used for registration tests is local test configuration only: `CLINIC_PATIENT_AUTH_CALLBACK_ALLOWED_ORIGINS=http://127.0.0.1:8004`.

The earlier 197/197 total included a reported 26 profile-edit checks. The current profile-edit script emits 12 named passes. No separate evidence for the additional 14 checks was reproduced in this run.

## Test-harness corrections

Only Patient-owned test harnesses were adjusted:

- `tests/pat-req-14-inbox-navigation.php` now gives its child application server a per-run writable session directory. This removed the reproducible HTTP 503 caused by the inherited non-writable `C:\xampp\tmp` session path.
- `tests/pat-profile-cache-security.php` uses a per-run high port. The exit hang reproduced after all six assertions passed. The harness now starts PHP directly, redirects unused child output, and exits after the `finally` block terminates and closes the child. The rerun completed with exit code 0.
- `tests/patient-registration-mocked.php` now uses a writable temporary session path in the parent and CSRF subprocess, removing session warnings.

## SQL evidence review

The pending migration checksum is:

`505E6A4C1C0F7EAFC4865C9DC4E445AA05D069B6968DA16651A45119CDFC65CF`

The migration file and the downloaded migration artifact are byte-identical. The rollback script runs inside `BEGIN`/`ROLLBACK`, uses the existing RPC, and does not create or replace the RPC from the pending migration. Therefore its successful rollback execution does not prove permanent migration deployment.

Available external evidence reported matching pre/post baselines, including zero disposable rows and the supplied PAT006 fingerprints. The standalone post-execution SQL/report was not independently located; the 19/19 post result remains user-reported evidence, not independently reproduced evidence.

The scoped `supabase_patient_testing` MCP authenticated against the endpoint pinned to `healthcare-patient-testing` (`npraiavmlofapoxbvzof`). Its URL specifies `read_only=true`. The server reported `supabase_read_only_user` with both transaction and default transaction read-only settings on.

| Milestone | Hosted catalog evidence | Migration ledger |
| --- | --- | --- |
| M18 / `20261204000000` | Four preference columns and the preference catalog, update and provisioning RPCs are present. | No entry |
| M19 / `20261205000000` | `public.list_patient_services_and_availability()` is present. | No entry |
| M20 / `20261206000000` | `public.reschedule_patient_appointment(uuid, uuid, integer, text)` is deployed and matches the pending migration. | No entry |

MCP `list_migrations` returned an empty list. PostgreSQL also reports that `supabase_migrations.schema_migrations` is absent. The catalog establishes which features are present. It does not establish how they were installed.

The hosted RPC returns `integer`, defaults `reason` to NULL, and is owned by `postgres`. It is `VOLATILE`, `SECURITY DEFINER`, and has an empty `search_path`. Effective execute privilege is present for `authenticated` and absent for `anon`, `service_role`, and `PUBLIC`. Comparing the catalog function body with the pending SQL after normalizing line endings and trimming outer whitespace produced an exact match. PostgreSQL's rendered definition uses a typed NULL default.

The catalog includes the referenced authorization, ownership, locking, slot eligibility, expiry, release and event helpers, along with pending-request uniqueness, active appointment exclusion constraints, and non-cancelled slot uniqueness. The hosted appointment-event helper records the reschedule in history and audit and sends Doctor notifications for creation and cancellation. The direct M20 notification supplies the reschedule notice. The hosted recipient/event unique constraint and the notification helper's conflict handling prevent duplicate notifications for the same key.

**Migration decision:** M20 is deployed and unrecorded in the Supabase CLI ledger. Preserve the matching migration separately. Review the absent ledger and the unrecorded M18 and M19 objects with the team before any explicitly approved ledger action. No hosted writes or RPC invocations were performed.

Application-only Git closure can proceed after manual browser verification and explicit staging approval. `AGENTS.md` requires approval before staging and separate approval for migration or ledger writes. The hosted catalog evidence verifies the application's M20 RPC dependency. Ledger reconciliation remains a team-level database governance task. Preserve the hosted function, ledger state, and separate migration file.

## Browser validation

The controlled `cli-server` probe reproduced `session_start(): open(C:\xampp\tmp\sess_[redacted], O_RDWR) failed: Permission denied (13)` followed by failure to read session data. The PHP server ran from the repository root under the managed Windows account. It loaded `C:\xampp\php\php.ini` without supplemental INI files. A per-process `-d session.save_path=<writable temporary directory>` override allowed session creation and persistence with no warnings. XAMPP Apache was running, its configuration passed `httpd.exe -t`, and its PHP module points to the same INI directory. Its configured document root is `C:\xampp\htdocs`. The isolated PHP server provided the Patient runtime without changing Apache, system permissions, or shared authentication.

Chromium DevTools automation passed **22/22** interactive checks with a loopback mock backend and synthetic login. It submitted the login form and reached the Patient dashboard, navigated to the 105-row appointment list, and exercised search, status and date ranges, Doctor/clinic/service filters, sorting, pagination, details, eligibility, date and slot selection, reason length, success, overlap, stale conflict, and unavailable RPC feedback. Appointment and rescheduling pages passed document-width and control-presence checks at 1440×900, 768×1024, and 375×812. The run saved six screenshots and `results.json` as local acceptance evidence.

The [browser evidence](m20-browser-evidence/) contains six original screenshots and the [22-check results](m20-browser-evidence/results.json), reviewed for credentials and sensitive data. The four original tablet and mobile captures show the sidebar partway through its transition. A follow-up Chromium run waited 750 ms after each viewport change and measured the sidebar's right edge at 0 CSS pixels on both pages at 768 and 375 CSS pixels. The overlap cleared after the viewport settled.

**Manual acceptance passed on 2026-12-04.** After an initial sign-in failure was reported, a clean Chromium session successfully signed in with the synthetic fixture and opened the Patient Dashboard with HTTP 200. The user then confirmed successful manual acceptance in the synthetic Patient environment and explicitly approved staging, committing, and pushing the two Patient application commits under `AGENTS.md`.

## Git status

Before closure, local `HEAD`, the cached tracking ref, and the live GitHub branch tip matched at `11292e96f1f4f5b6e85b265995aaf991b162f2da`. The manual gate is satisfied. Application closure is recorded by publishing the two approved commits to `origin/feature/patient` and verifying the remote tip.

The final local regression rerun confirmed all nine exits succeeded. Review of the three modified existing harnesses found no removed or weakened assertions. PHP syntax and whitespace validation passed. `CODEX.local.md` is ignored and the tracked `AGENTS.md` is unchanged. The migration checksum was reverified without editing the migration.

Approved closure commits:

1. `test(patient): isolate PHP sessions and mock server teardown`
   - `tests/pat-profile-cache-security.php`
   - `tests/pat-req-14-inbox-navigation.php`
   - `tests/patient-registration-mocked.php`
2. `feat(patient): add appointment rescheduling and filters`
   - `app/services/patient-service.php`
   - `public/assets/css/patient.css`
   - `public/patient/appointment-details.php`
   - `public/patient/appointments.php`
   - `public/patient/reschedule-appointment.php`
   - `tests/patient-reschedule-and-filters-mocked.php`
   - `docs/patient/M20_CHECKPOINT_REPORT.md`
   - `docs/patient/m20-browser-evidence/appointments-1440.png`
   - `docs/patient/m20-browser-evidence/appointments-768.png`
   - `docs/patient/m20-browser-evidence/appointments-375.png`
   - `docs/patient/m20-browser-evidence/reschedule-1440.png`
   - `docs/patient/m20-browser-evidence/reschedule-768.png`
   - `docs/patient/m20-browser-evidence/reschedule-375.png`
   - `docs/patient/m20-browser-evidence/results.json`

The commit lists exclude the pending migration, ignored local instructions, credentials, and the temporary synthetic server files.

## Outstanding database governance

The M18–M20 migration ledger reconciliation remains pending at team level. Keep the matching M20 migration separate. Any ledger change requires separate explicit approval after team review.
