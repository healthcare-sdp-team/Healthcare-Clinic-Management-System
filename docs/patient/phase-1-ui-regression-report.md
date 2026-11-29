# Patient UI regression and Phase 2 readiness

Phase 1, Milestone 08. Baseline `feature/patient` at `96d0ffa59b0478253d7fc731fdbd094bbdd9f6f3` (Finalize patient dashboard and module navigation). The local branch and GitHub branch matched at inspection. The index was empty, and the resolver migration was the only pre-existing untracked file.

## Completion assessment

The user confirmed that all 12 final manual browser scenarios passed. Phase 1 UI verification is complete. No in-scope UI defect was confirmed by the executed checks, so no application code changed. Disabled actions, preview-only consultation views and the dashboard integration notice correspond to the current implementation. The cancellation RPC and doctor-code resolver already exist in the inspected database. Their availability does not authorize wiring or using them in this milestone.

| Evidence | Executed | Passed | Failed | Blocked | Pending |
| --- | ---: | ---: | ---: | ---: | ---: |
| PHP development server HTTP with mocked auth and PatientService | 109 | 109 | 0 | 0 | 0 |
| Headless Chrome with mocked data | 50 | 50 | 0 | 0 | 0 |
| Final manual browser scenarios, user-confirmed | 12 | 12 | 0 | 0 | 0 |
| Authorized live account and write-path scenarios | 0 | 0 | 0 | 4 | 0 |

Total recorded Milestone 08 regression cases **171**, all passed (159 automated and 12 user-confirmed manual). PHP lint, Git checks, and the live read-only catalog audit are separate validation. The user previously reported **15/15 manual passes for Milestone 07** and approved Milestones 01–07. Those passes are prior evidence.

## Automated HTTP cases

Preconditions for each case are local XAMPP PHP development server, repository templates and components, fixture patient session and fixture service data. The test router replaces auth and Supabase boundaries. The remaining test preconditions and steps are in the table. Each assertion group is one case, except ranges which enumerate one case per route, state or gate. All rows passed. Booking POSTs use test data and a stubbed booking result.

| Case ID | Module and objective | Scenario and steps | Expected | Actual |
| --- | --- | --- | --- | --- |
| NAV-01–10 | All ten pages, sidebar and parent navigation | Open dashboard, directory, doctor profile, booking, history, appointment details, notifications, consultations, consultation details and profile in that order | Six expected destinations, correct active parent, no preview banner | All ten matched |
| DASH-01 | Dashboard populated state and time conversion | Load fixture history, unread notice and HTML-bearing patient name | Personalized escaped greeting, summary cards, recent rows, status badge, unread CTA and consultation notice. UTC instant rolls to the next Colombo date | Expected markers, 12:30 AM and Colombo date present |
| DASH-02 | Dashboard empty state | Return empty appointments and notices | Upcoming, previous and notifications each explain emptiness | Three empty messages present |
| DASH-03 | Dashboard errors | Inject appointment and notification failures | Explicit unavailable counts and safe error messages | Both unavailable states appeared without stale references or diagnostic text |
| DOC-01 | Directory and profile navigation | Search fixture doctor and open profile | Matching listing with profile/booking URLs using doctor code | Correct code in both templates |
| DOC-02 | Directory filters | Search for unknown name, then choose a matching specialisation and clinic | Empty search and matching filter | Both correct |
| DOC-03 | Invalid doctor | Open profile and booking using an unresolved code | Safe 404s | Both returned 404 |
| BOOK-01 | Service and date transitions | Post fixture clinic service, then date | Available dates then slots and reason field | Expected controls and Colombo slot time rendered |
| BOOK-02 | Escaped review | Submit preview with HTML-like reason | Escaped review and edit/confirm actions | Review and escaping verified |
| BOOK-03 | Edit and replay protection | Edit the preview then replay old confirmation | Date, slot and reason retained. Old preview has to be regenerated | Retention and stale-confirmation message verified |
| BOOK-04 | Slot and CSRF validation | Remove selected slot in fixture and send invalid token separately | Unavailable slot message and HTTP 403 | Both verified |
| BOOK-05 | Booking conflict | Preview then inject fixture conflict on confirmation | Slot unavailable message | Message rendered |
| BOOK-06 | Confirmation and replay | Simulate successful confirmation, follow redirect, replay same request | 303, DB-style reference and details link, old request rejected | All observed. Stubbed booking only |
| APT-01 | History statuses and proposal label | Open history preview | Six supported statuses, totals and reschedule label | All six badges and correct fixture total present |
| APT-02 | History filtering and navigation | Search by code and filter confirmed | Matching single row, correct details URL, unavailable doctor fallback | Match, link and fallback confirmed |
| APT-03 | History feedback | Load empty, unmatched and error scenarios | Three distinct states | All three rendered |
| APT-04 | Normal appointment details | Open valid fixture reference with HTML-like reason | Doctor and appointment sections, escaped reason, disabled fallback and cancellation | Expected output without preview banner |
| SEC-01 | Reference and ownership responses | Open missing, malformed, unknown and fixture foreign references | 400 for first two, indistinguishable 404 for last two | Verified response statuses and no disclosed foreign details. Service boundary mocked |
| SEC-02 | Route access | Request all ten routes as anonymous and wrong role | Login redirect and 403 | All fixture gate outcomes matched |
| NOT-01 | Inbox content and action states | Load notices with HTML-bearing text | Scoped counters, icons, timestamp, navigation, escaped text, disabled writes | All markers present, including Colombo rollover |
| NOT-02 | Inbox filters and errors | Load unread, read with no matches, and injected failure | Matching unread, empty read, safe 503 | All verified |
| CON-01 | Consultation search and history-to-details | Filter mixed preview to a published reference, open prescription preview | Matching sample reference, published fields, back link, no private notes | Expected content and exclusions verified |
| CON-02 | Consultation argument and content states | Request invalid, unknown, error, no prescriptions, optional fields and unavailable summary | Appropriate 400/404/503 or safe state | All six matched |
| PRO-01 | Read-only profile and safe identity | Load normal profile with HTML-like name and optional blanks | Escaped identity, patient reference, sections, disabled save, no internal IDs | All asserted |
| PRO-02 | Profile unlinked and failure | Remove profile then inject failure | Safe unlinked notice and 503, no diagnostic | Both verified |

The six appointment statuses are pending, confirmed, in progress, completed, cancelled and no show. Source review also covered breadcrumbs and back links, doctor availability handoff, booking session and request IDs, display fallbacks, notification states and status semantics. Public doctor eligibility was verified against the deployed directory definitions and the service call chain. Live eligibility transitions remain outside the mock results.

### Isolated preview cases

Precondition is an authorized fixture patient, loopback GET, PHP development SAPI and `CLINIC_PATIENT_UI_PREVIEW=1`. Request each listed state in order. Expected and actual are the corresponding state-specific marker with a labelled banner and no fixture service access in eligible preview mode. The pending appointment case also asserts both dialog controls and `method="dialog"`.

| Case IDs | Page | States in test order |
| --- | --- | --- |
| PRE-01–07 | appointment-details.php | none, pending, expired, unavailable, accepted, declined, error |
| PRE-08–10 | appointments.php | history, empty, error |
| PRE-11–18 | notifications.php | mixed, unread, read, appointment, reschedule, empty, no-match, error |
| PRE-19–25 | consultations.php | history, published, unavailable, mixed, empty, no-match, error |
| PRE-26–32 | consultation-details.php | prescriptions, no-prescriptions, optional, unavailable, invalid, not-found, error |
| PRE-33–39 | profile.php | complete, incomplete, edit, validation, success, unlinked, error |

**GATE-01–36** cover six gates on each preview page above in that order. Turn off the environment flag on a separate local server, send a non-GET request, override the request to simulate a non-loopback peer, simulate a different SAPI, request as anonymous, then request as a doctor. Expected and actual were normal or denied responses without preview content. Remote address, SAPI and identities were fixture inputs. Source review confirmed local allowlisting and checked that preview confirmation controls cannot write. The approved booking confirmation remains a separate CSRF-protected flow.

### Headless browser cases

**VIEW-01–50** load the ten NAV routes in the same order at 1440, 1024, 768, 390 and 320 px, ten per width. Consultation routes use mixed/prescription previews and appointment details uses the pending preview. Use a local mocked PHP server, real Chrome and repository CSS and JavaScript. Expected and actual were a page heading, correct viewport width, no page-level horizontal overflow, checked main controls staying within the viewport or a scroll wrapper, and labels on rendered form controls. At 390/320 the mobile drawer opened and returned focus when closed. Both native reschedule dialogs opened, focused their contents and restored focus when closed. The dashboard table uses a contained overflow wrapper. History uses cards. Full visual clipping, overlap, card wrapping, visible focus across all controls, keyboard order, real data extremes and screen readers remain part of manual review.

A first expanded browser harness made an incorrect assertion that appointment history was rendered as a table. The assertion was corrected for the card layout and the final 50-case run passed. No application fix was required.

## Manual browser verification

Start PowerShell in the repository. Use an authorized patient account in the local browser. Start with the flag off, then restart with the flag on for preview cases. Avoid submitting a live booking or any live update. Real detail references and doctor codes must come from your own account/directory.

```powershell
Remove-Item Env:CLINIC_PATIENT_UI_PREVIEW -ErrorAction SilentlyContinue
& 'C:\xampp\php\php.exe' -S 127.0.0.1:8001 -t public
# Stop with Ctrl+C before starting the preview-enabled server.
$env:CLINIC_PATIENT_UI_PREVIEW = '1'
& 'C:\xampp\php\php.exe' -S 127.0.0.1:8001 -t public
```

The user confirmed that **MAN-01–12** passed. Preconditions are the server and signed-in Patient session unless noted. Expected results are included in each step. The four separate live security and write-path scenarios remain blocked.

1. **MAN-01** Open [Dashboard](http://127.0.0.1:8001/patient/index.php). Verify the real name, counts, nearest future appointment, recent history, unread CTA, quick links and correct active navigation.
2. **MAN-02** Open [Find Doctors](http://127.0.0.1:8001/patient/doctors.php), search, filter and select View Profile. Target `http://127.0.0.1:8001/patient/doctor-profile.php?code=<directory-code>`. Verify the doctor matches and breadcrumbs return to the directory. [Invalid code](http://127.0.0.1:8001/patient/doctor-profile.php?code=INVALID) should show the safe fallback.
3. **MAN-03** Use Book Appointment from list and profile. Target `http://127.0.0.1:8001/patient/book-appointment.php?code=<directory-code>`. Verify doctor, service, date, time, reason, review and Edit retention. Stop on the review screen before confirming.
4. **MAN-04** Open [My Appointments](http://127.0.0.1:8001/patient/appointments.php). Compare real summary counts and search or filter by a known appointment. Use View Details and verify the same reference and doctor fallback.
5. **MAN-05** Open your details at `http://127.0.0.1:8001/patient/appointment-details.php?reference=<own-reference>`. Compare fields and timezone. [Missing reference](http://127.0.0.1:8001/patient/appointment-details.php) and [malformed reference](http://127.0.0.1:8001/patient/appointment-details.php?reference=%3Cscript%3E) should display safe errors.
6. **MAN-06** Open [Notifications](http://127.0.0.1:8001/patient/notifications.php), [Unread](http://127.0.0.1:8001/patient/notifications.php?filter=unread) and [Read](http://127.0.0.1:8001/patient/notifications.php?filter=read). Verify counts, markers, fallback links and disabled write actions.
7. **MAN-07** Open [Consultations](http://127.0.0.1:8001/patient/consultations.php) and [Consultation Details](http://127.0.0.1:8001/patient/consultation-details.php). Verify the live unavailable/guidance states and navigation, with no fictional records.
8. **MAN-08** Open [Profile](http://127.0.0.1:8001/patient/profile.php). Verify the linked identity, optional fields and disabled Save Changes.
9. **MAN-09** With flag on, open [Pending reschedule](http://127.0.0.1:8001/patient/appointment-details.php?ui_preview=pending) and [History](http://127.0.0.1:8001/patient/appointments.php?ui_preview=history). Test both dialogs, Back and Escape. Substitute every PRE state for the corresponding page and check banner, copy and safe action states.
10. **MAN-10** Open [Notification reschedule](http://127.0.0.1:8001/patient/notifications.php?ui_preview=reschedule), [Consultation history](http://127.0.0.1:8001/patient/consultations.php?ui_preview=mixed), [Published summary](http://127.0.0.1:8001/patient/consultation-details.php?ui_preview=prescriptions&reference=SAMPLE-CON-003) and [Profile edit](http://127.0.0.1:8001/patient/profile.php?ui_preview=edit). Exercise filters, preview links, optional data and disabled actions. Substitute the other PRE states for each page.
11. **MAN-11** Repeat with flag off, then open the preview URLs signed out in a private window. Expect normal or denied responses, no development banners or fictional data.
12. **MAN-12** Repeat the ten routes at 1440, 1024, 768, 390 and 320 px. Inspect text clipping, overlap, card wrapping, labels, keyboard tab order, visible focus, dialog focus, drawer, links and dashboard table scrolling.

**LIVE-01–04** were blocked for this run by the absence of authorized fixture identities or write approval. LIVE-01 requires two linked test patients and checks a foreign appointment reference against an unknown reference. LIVE-02 requires a linked patient with no history and an existing inbox with suitable read/unread records. LIVE-03 requires authorized patient and non-patient identities for direct RLS/RPC comparisons, including unpublished consultations and non-public doctors. LIVE-04 requires approved seeded mutations and replay/concurrency tests in an approved environment. No authenticated patient record reads or live writes were performed by the audit.

## Source review and deployed catalog findings

Reviewed the ten routes above, `app/config/patient-navigation.php`, `app/services/patient-service.php`, `public/assets/css/patient.css`, and relevant local scheduling, doctor directory and clinical contract migrations. The routes use the patient guard. Appointment detail reads use a session-derived profile and an owned appointment query. The doctor directory and booking use existing eligible-doctor and service sources. The preview catalogue is local and default-off; normal consultation pages do not load private clinical content. Raw API errors and internal identifiers were not shown in the exercised fixtures. This was source and mock verification of UI controls, not independent proof of deployed RLS behavior under every user role.

Read-only Supabase CLI 3.4.0 inspected project `healthcare-development`, ref `xkpikqcytpfjezzgaxgf`, marked production by the CLI. Catalog-only queries checked columns, FK relationships, constraints, indexes, triggers, routine bodies and owners, security settings, grants, RLS and migration history. RLS is enabled on the ten relevant tables and no table-level authenticated UPDATE grant was found on them. Relevant relationships are appointment-to-patient, appointment-to-doctor and slot, proposal-to-appointment, consultation-to-appointment, version-to-consultation and prescription-to-version. The code below references verified, existing access surfaces. No data mutations or clinical record queries ran.

The doctor-code resolver is deployed with a batch limit of 100, ownership joins, public-directory eligibility, stable security-definer execution, a fixed empty search path and authenticated execution. The corresponding version `20261128000000` is absent from the migration ledger. The inspected ledger had 14 entries. Ten migration names matched local files under other timestamps and two matched by version. The deployed doctor appointment management and patient consultation migration entries (`20261127000004` and `20261127000005`) had no matching local files. The local doctor media-worker migration had no same-name remote entry. Coordinate canonical history with the team before any migration apply or ledger change.

## Phase 2 compatibility and recommended order

These are proposed integration steps. Database support and grants below were verified in the inspected environment. Migration recommendations assume the canonical migration chain is first reconciled through a separately approved workflow.

| Order and feature | Existing UI | Verified database contract, data and restrictions | PHP change, gaps and migration decision | Risks and required tests |
| --- | --- | --- | --- | --- |
| 1. Appointment doctor-code resolution | Disabled fallback in list and detail | `resolve_patient_appointment_doctor_codes(uuid[])` returns appointment ID and eligible doctor code. `appointments.patient_id/doctor_id` joins `doctor_profiles.id/doctor_code`. Authenticated only, internal role/ownership/public checks, batches capped at 100 | Call in chunks for verified appointment IDs, map by UUID, use verified `code` links and retain fallback. No new functional migration on this target. Ledger reconciliation pending | Foreign UUID, mixed owners/doctors, retired doctor, malformed/empty/oversize batches, links and escaping |
| 2. Live proposal display | Preview cards, history label, current/proposed time and expiry | `list_scheduling_patient_appointments()` filters ownership and exposes `reschedule_id`, `proposed_start`, `expires_at`, `reschedule_reason` for active pending proposals. `appointment_reschedule_requests` and proposed slot are restricted. List has no proposed end time | Project only returned fields onto the owned list and detail; omit proposed end if absent. No migration for returned fields. Revisit contract only if a verified requirement needs the end time | Ownership, no proposal, expired/missing schedules, UI remains truthful during races, Colombo conversion |
| 3. Accept/decline | Preview dialogs and outcomes | `respond_to_doctor_appointment_reschedule(uuid, boolean)` locks and checks patient ownership, pending request, expiry/version and slot conditions. Updates appointment/request/slot under guarded authenticated RPC | Add authenticated CSRF POST, stable outcome handling and redirect/reload; use real proposal ID from owned lookup. No new functional migration in inspected environment | Expiry races, accepted/declined paths, stale version, slot conflict, duplicate request, anonymity and cross-account |
| 4. Cancellation | Unavailable UI and cancellation layout | `cancel_patient_appointment(uuid, integer, text)` validates owner, expected version, future pending/confirmed appointment, booked slot and trimmed 1–500 reason. Closes proposals, updates appointment/slot and creates event. Authenticated execution, anonymous denied | Map version and eligible state from owned detail, CSRF POST and refresh. Obtain canonical doctor scheduling migration source first. No additional functional migration if exact contract is available | Status/date boundaries, races, retries, release and proposal handling, reason validation, no cross-account mutations |
| 5. Notification mark as read | Per-item action disabled | `mark_doctor_module_notification_read(uuid)` checks application access and `notifications.recipient_id = auth.uid()`. Owned SELECT RLS and no authenticated direct UPDATE | Include row ID in owned query, CSRF POST and refresh. No migration needed on inspected target | Own/unowned IDs, repeat marks, navigation refresh and count consistency |
| 6. Notification-to-appointment link | Generic history link, reschedule preview link | Notifications own-read RLS covers `reference_type/reference_id`. Appointment publishers use type `appointment` and UUID. Existing service can map UUID to appointment code through an owned query | Select reference fields, resolve via owned appointment lookups (batch for inbox if practical), use disabled/fallback path when unresolved. No migration if projection and owned lookup suffice | Non-appointment, deleted and foreign references, no ownership disclosure, limit query fan-out |
| 7. Notification mark all | Bulk action disabled | Owned inbox, read flag and timestamp. No bulk RPC found. Authenticated direct UPDATE unavailable | Decide whether “all” is entire inbox or current scope. If full and atomic, prepare a scoped RPC migration for approval and a CSRF POST. Avoid silently acting on only the first page | Empty, multi-page, already read, concurrent arrivals, partial failure and cross-account |
| 8. Consultation history | Preview list, search, published filter | `list_patient_consultations()` exposes patient-owned completed consultations with latest published summary, by `consultation_id/consultation_code/appointment_id/completed_at/published_at`. Raw clinician data remains restricted | Call existing RPC, map verified fields. Adapt availability filter to actual contract, which omits unpublished records. No new migration for published-only history | Empty history, publication changes, no draft/private data, cross-account and filtering |
| 9. Published summary | Preview details, advice, follow-up and prescription states | `get_patient_consultation_summary(uuid)` returns owned completed/latest published projection including patient summary, advice, follow-up and prescriptions. Consultations, versions and prescription items use restricted access | Resolve displayed code to UUID using owned list, render published fields only, consistent unavailable response. No migration for current contract | Wrong code and other owner, multiple versions, optional fields, empty prescriptions, unsafe content |
| 10. Profile updates | Read-only live and disabled edit preview | `patient_profiles` and `user_accounts` supply own profile/account data. No patient update RPC found and no authenticated UPDATE grant on profile | Confirm editable field allowlist. Prepare ownership-checked validation/update RPC migration for approval. Keep account identity/email change separate. Use CSRF and validate inputs | Unlinked and disabled account, allowlist enforcement, normalization, concurrency, cross-account, protected fields |
| 11. Dashboard completion | Live summary and notifications, consultation notice | Existing owned appointment and recipient-filtered notification reads. Reuse published consultation and proposal surfaces after joining earlier features | Reuse service projections, update notice and links only where data is available, keep failure distinct from zero. No separate migration anticipated | Consistency with lists, chronology, unread counts, partial service failures and pagination |

The canonical history and permissions review precedes all write milestones. Prefer doctor links and proposal display first, then proposal responses and cancellation, notifications, published consultations, profile updates and dashboard integration. No repair, replay, deployment or backend integration is part of Phase 1.

## Final repository validation

The only new file is this report. No UI issue warranted a PHP or CSS change. The resolver remains untracked with SHA-256 `DC4393CF05AC2689A32BFCF48561B81B7CC709FDEBCE3F633ED736FEAC807107`. No files were staged. No database writes occurred. Proposed commit message after manual verification and approval is **Complete patient UI regression testing and backend readiness audit**.
