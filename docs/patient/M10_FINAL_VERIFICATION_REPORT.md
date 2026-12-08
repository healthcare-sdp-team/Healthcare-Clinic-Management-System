# M10 Patient functionality and security verification

Verification target is `healthcare-development` (`xkpikqcytpfjezzgaxgf`), through the signed-in Patient portal on port 19093. Disposable Supabase and mock-backed application results are identified separately. The approved simplified workflow supersedes the mailbox callback and public Patient recovery behavior described in the older reports. The coursework and SRS source documents were unavailable in this checkout. Requirement identifiers are taken from the tracked Patient completion report and reconciled with the later approved scope and common-project integration evidence.

## M08 and M09 closure

The user confirmed both manual browser acceptances on 7 December 2026. M08 was committed as `c0c3364e7ed6575e0186cd43e8341f78f9e18811` and includes the canonical support implementation and the already-deployed Patient status history migration. M09 was committed as `b17b857354a70801bd27911fc75dcd56682e723f`. Both were pushed to `feature/patient` and a fresh GitHub read confirmed the latter head. Earlier mixed report additions and local Supabase configuration and templates were excluded from those commits.

SUP001 was Open with status history available and zero visible staff replies. The Administrator must reply and resolve it through the authorised System Support Inbox. Clinic requests still need a designated owner and an authorised clinic-scoped inbox, reply and status workflow. The two hosted notifications stayed unread and the hosted reminder scheduler stayed off. Disposable REM-TC01–REM-TC12 and pg_cron run 1056 remain the automatic reminder evidence.

## Requirements traceability

| Requirement | Implementation and contract | Evidence and status | Dependency |
|---|---|---|---|
| PAT-REQ-01 · Patient registration and validation | Register, `RegistrationService::registerDirect()`, intent table and provisioning RPCs | COMPLETE — HOSTED VERIFIED (one synthetic signup through the application). | Permanent runtime release checkpoint. Mailbox ownership unverified. |
| PAT-REQ-02 · Registration and authentication CSRF | Register and login, `AuthService::verifyCsrf()` | COMPLETE — DISPOSABLE VERIFIED (invalid registration CSRF returned 403). | None. |
| PAT-REQ-03 · Rate limiting | Registration and login limiters | COMPLETE — DISPOSABLE VERIFIED (registration and limiter suites). | Legacy resend is outside current Patient scope. |
| PAT-REQ-04 · Intent binding and role assignment | Server credential, Auth app metadata, provisioning RPC | COMPLETE — HOSTED VERIFIED (one consumed intent, active Patient, profile and attributed audit). | Keep provisioning trusted and server-only. |
| PAT-REQ-05 · Duplicate registration | Register, intent uniqueness and Auth duplicate checks | COMPLETE — HOSTED VERIFIED (duplicate HTTP 422 with one resulting Auth identity). | Disposable concurrency evidence retained. |
| PAT-REQ-06 · Registration completion policy | Direct server-side Auth creation and immediate email/password login | COMPLETE — HOSTED VERIFIED (immediate login, Dashboard and own profile). | Mailbox ownership unverified. No public Patient recovery. |
| PAT-REQ-07 · Dashboard | Dashboard, owned profile and appointments, REST unread count | COMPLETE — HOSTED VERIFIED (signed-in Dashboard showed two unread). | None. |
| PAT-REQ-08 · Find Doctors and filters | Find Doctors, `list_public_doctors`, Patient services directory | COMPLETE — HOSTED VERIFIED (published doctor links & 3 clinic addresses). | No distinct consultation type source (`BLOCKED — TEAM DEPENDENCY`). |
| PAT-REQ-09 · Doctor Profile | Doctor Profile, published doctor projection | COMPLETE — HOSTED VERIFIED (published profile & clinic addresses). | No distinct consultation type assignments (`BLOCKED — TEAM DEPENDENCY`). |
| PAT-REQ-10 · Eligible clinic services | Healthcare Services and booking, eligible clinic/service directory RPCs | COMPLETE — HOSTED VERIFIED (services, 3 clinic addresses, 22/22 directory checks). | None. |
| PAT-REQ-11 · Booking slots | Booking, `list_doctor_booking_slots` | COMPLETE — HOSTED VERIFIED (M05/M06 slot evidence & M10 booking route). | Slot availability changes with time. |
| PAT-REQ-12 · Book appointment | Booking, `book_doctor_appointment` | COMPLETE — HOSTED VERIFIED (M06 booking evidence reused). | No fresh hosted write. |
| PAT-REQ-13 · Owned appointment history and doctor references | My Appointments, scheduling projection and doctor-code resolver | COMPLETE — HOSTED VERIFIED (owned history and details links opened). | None. |
| PAT-REQ-14 · Notification inbox and appointment navigation | Notifications, recipient REST projection and owned reference resolution | COMPLETE — HOSTED VERIFIED (two genuine appointment notifications opened details). | Populated consultation and support notifications await handoffs. |
| PAT-REQ-15 · Individual notification read | Notifications, `mark_doctor_module_notification_read` | COMPLETE — DISPOSABLE VERIFIED (recipient mutation, replay, foreign denial). | Hosted read-state modification excluded. |
| PAT-REQ-16 · Bulk notification read | Notifications, `mark_patient_notifications_read` | COMPLETE — DISPOSABLE VERIFIED (owned read count, foreign preservation). | Hosted read-state modification excluded. |
| PAT-REQ-17 · Appointment Details | Appointment Details, owned scheduling projection | COMPLETE — HOSTED VERIFIED (owned detail & clinic address opened). | None. |
| PAT-REQ-18 · Cancellation and released slot | Appointment Details, `cancel_patient_appointment` | COMPLETE — HOSTED VERIFIED (M06 evidence reused). | No fresh hosted write. |
| PAT-REQ-19 · Rescheduling | Reschedule Appointment, Patient reschedule and proposal responses | COMPLETE — HOSTED VERIFIED (M06 mutation evidence and M10 owned reschedule form). | Receptionist status producer handoff (`BLOCKED — TEAM DEPENDENCY`). |
| PAT-REQ-20 · Published consultation history | Consultation History, `list_patient_consultations` | BLOCKED — TEAM DEPENDENCY (authorized empty history loaded; 0 published consultations on hosted). | Doctor publication for the signed-in Patient. |
| PAT-REQ-21 · Consultation details and prescription | Consultation Details, `get_patient_consultation_summary` | BLOCKED — TEAM DEPENDENCY (synthetic/foreign checks pass; 0 hosted prescription items). | Doctor publication with prescription items and medication instructions. |
| PAT-REQ-22 · Profile view and account-scoped cache | My Profile, Patient projection and request cache | COMPLETE — HOSTED VERIFIED (profile opened; 6 isolated cache tests passed). | None. |
| PAT-REQ-23 · Edit profile and preferences | My Profile, `update_patient_profile`, `update_patient_preferences` | COMPLETE — HOSTED VERIFIED (M08.1 address persistence; disposable SQL save/restore). | Additional hosted field mutation needs approval. |
| PAT-REQ-24 · Auth, session and cross-Patient isolation | Shared authentication guard, Supabase policies and Patient RPCs | COMPLETE — HOSTED VERIFIED (exact corrected definition and legitimate synthetic Patient access). | Negative cases and cross-Patient isolation verified in disposable. Existing hosted team-data and staff workflow checks are separate. |
| M08 · Support submission, categories, list and history | Support Centre, Submit Support Request, My Support Requests and Support Request Details | COMPLETE — HOSTED VERIFIED (SUP001 open, 0 staff replies, 21 FAQs). | Administrator reply (`admin_support_*` RPCs exist, 0 `support_messages`) and clinic routing (`BLOCKED — TEAM DEPENDENCY`). |
| M09 · Automatic appointment reminders | Patient preferences, private generator and pg_cron | DEPLOYED — HOSTED ACCEPTANCE PENDING (hosted job 4 run 15990 succeeded). | Genuine reminder delivery awaits an eligible appointment. |
| M10.4 · Clinic locations | `list_patient_clinic_locations()`, 5 Patient pages | COMPLETE — HOSTED VERIFIED (3 addresses, 15/15 browser, 5/5 manual acceptance, Package C pushed at `cc21437`). | None. |
| M10.4 · Consultation types | Canonical consultation-type catalog and Doctor eligibility | BLOCKED — TEAM DEPENDENCY (0 consultation-type RPCs/tables in hosted schema). | Team agreement on canonical consultation type data model. |

## All 16 Patient pages

The hosted browser sampled 1920, 1440, 1024, 768, 390 and 360 CSS pixels on each of the 15 pages available with the signed-in account. Each sample had the intended viewport, a heading, no document-width overflow and no visible unlabelled native controls in the inspected main content. Isolated Chrome passed the accessible discard modal, keyboard and unload protection, support submission, and actual form sign-in, edit and save against fixtures. The checkout had 16 routes and 21 FAQs. Full assistive technology review was outside the verification performed here.

| Page | Actual or isolated verification |
|---|---|
| Dashboard | Hosted dashboard and unread badge loaded. |
| Healthcare Services | Hosted directory loaded. Isolated tests cover availability, search, filters and empty list. |
| Find Doctors | Hosted directory and Doctor Profile navigation. Isolated filter and booking-link contract checks. |
| Doctor Profile | Hosted published profile opened from the directory. Booking link opened. |
| Book Appointment | Hosted eligible profile booking page opened. M06 actual booking and duplicate protection, plus isolated validation, reused. |
| My Appointments | Hosted owned list opened. Isolated filtering and page clamping and M06 history evidence. |
| Appointment Details | Hosted owned detail opened. M06 cancellation and slot-release evidence reused. |
| Reschedule Appointment | Hosted form opened through an owned eligible appointment. Isolated reschedule and slot conflict checks. |
| Notifications | Hosted owned two-entry inbox opened. M09 category, appointment route and count evidence retained. |
| Consultation History | Hosted empty-history path opened. |
| Consultation Details | No owned published record in the hosted session. Focused synthetic tests cover published details, prescriptions, unpublished rejection and foreign rejection. Populated isolated Chrome verified all six widths without overflow. |
| My Profile | Hosted profile loaded. Prior hosted address restoration and isolated validation, preferences and dirty forms. |
| Support Centre | Hosted 21 FAQs confirmed. M08 search, category and keyboard evidence retained. |
| Submit Support Request | Hosted form loaded. M08 actual single submission and isolated form validation and duplicate protection. |
| My Support Requests | Hosted owned list exposed SUP001. M08 search and pagination checks retained. |
| Support Request Details | SUP001 Open with status history available and zero staff replies. |

## Hosted registration and directory proposals

The hosted ledger lacks `20261203000002`, `20261204000000` and `20261212000000`. The actual hosted catalog lacks `patient_registration_intents` and both provisioning RPCs. `20261216000000` already supplies the four profile preferences and their update contract. Its catalog has a service-role branch in its body, but its current EXECUTE grant excludes that role. The app's registration server transport calls the catalog using its provisioning credential. The current hosted setup therefore cannot complete a fresh Patient signup. Existing Patient sign-in continues to work.

The registration draft creates the intent table, indexes and pending preference field, enables RLS, installs both audit-corrected provisioning RPCs with empty search paths, sets server-only privileges, and adds EXECUTE for the server role to the existing preference catalog. It leaves existing preference/profile definitions and Auth settings intact. The draft SHA-256 is `ADB741A07D468492B55370A6A7110D7751475E0296D5E657B430C345805CD92C`. A disposable rollback test passed service catalog access, exact intent-bound preferences, replay with one profile, active Patient role and one correctly attributed profile audit. The user elected to keep deployment pending. Before eventual activation, verify the single migration dry run and the server-side credential without printing its value. If needed, withdraw server execution and intent-table access transactionally, retaining account, profile, audit and intent history. A hosted synthetic account and any cleanup require separate approval.

Three active hosted clinics have populated `clinics.address`. The deployed `can_read_clinic` policy permits Administrators or Doctors assigned at that clinic and does not give Patient traffic a direct address read. The directory already exposes eligible clinic IDs and names. The clinic draft returns only ID and address for active clinics returned by the existing Patient services directory, inheriting its active Patient, session and published offering restrictions. Disposable rollback verification recovered an allowed synthetic address with no extra clinic IDs and checked anonymous and service-role EXECUTE denials. Draft SHA-256 is `A46952F0EA110C9250C3751F2A9AAECA9242C84E3E10C91FBB4120DB14731826`. The user deferred deployment. Authenticated UI integration is pending. Rollback revokes execution and drops only the new RPC in a transaction. Existing healthcare service names and `doctor_clinic_assignments.clinic_service_id` describe service assignments. They cannot establish a separate consultation type or modality.

Neither review draft is under the automatic migration directory.

## Security verification and blockers

Hosted catalog inspection confirmed RLS on profiles, appointments, consultations, notifications and the three canonical support tables. Patient account ownership gates profile, appointment, inbox and support reads. Direct clinical table reads are Doctor-scoped; the Patient receives only the published list and summary RPC projections. The audited Patient functions used empty search paths and authenticated-only application execution. Profile and preference writes verify a live matching session and scope changes to the current Patient and approved fields. Patient status history excludes staff identifiers and direct access to the event table remains unavailable to the Patient.

Disposable HTTP verified registration validation and CSRF, immediate sign-in, duplicate rejection, stored preferences, invalid JWT denial, logout cookie handling and signed-out protection before the revoked-token check failed. After global logout, an unexpired token still obtained application access from the shared helper in the disposable stack. A rollback-only test under the authenticated role confirmed access before and after expiring and then deleting the same synthetic session. The deployed hosted helper also has a branch that does not require a live session for active accounts with a null password-session floor. This is distinct from browser logout clearing the application session. The user referred the shared contract correction to the team. Hosted sessions and staff contracts were left intact.

The legacy `authentication-rls.sql` run stopped at its expectation that a database administrator cannot set a Patient password-change flag. The legacy M23 suite initially stopped when service-role execution of the private reminder generator was denied. That denial matches the accepted reminder design. An in-memory update of that one assertion allowed the rollback-only replay to reach the later groups and verify anonymous reschedule denial, ownership on cancellation, invalid session rejection through a guarded RPC, and staff function preservation. Informational notices in the legacy suite are not test passes. Existing isolated read-state tests verify actual current caller role, recipient enforcement and foreign update denial. Existing publication fixture tests verify unpublished and foreign consultation denial. No real foreign Patient records were accessed.

## Regression, runtime review and outstanding approvals

Current targeted checks passed PHP lint on 16 Patient routes, JavaScript syntax, 35 focused checks, 30 registration checks, 52 preference checks, 19 read-bundle checks, 20 directory checks, 7 inbox navigation checks, 32 reschedule/filter checks, 6 cache checks, bulk response checks, profile validation and dirty-form tests. The broader legacy performance suite reported 13 pass and seven failures in text/token assumptions and the older inferred unread count. The current unread implementation uses an exact count. The shared-auth mock passed 18 checks on retry with a free port, with CLI fixture session cleanup warnings. Its mock rejection of a revoked session does not resolve the real disposable JWT finding.

Patient runtime code was inspected for hardcoded records, simulated success, debug output and fixtures. Existing loopback-only development previews and synthetic test fixtures were excluded from hosted verification. Draft credential handling stays server-side. No role implementation outside Patient was edited and no hosted write, migration, reminder activation or new business record was performed.

M10 remains open for the registration and clinic address approvals, the corrective shared session-security review, and the actual Doctor and Administrator handoffs. Receptionist ownership must confirm and supply an approved Patient-facing appointment status producer contract. M10 documents and review drafts await acceptance before committing. M11 and M12 have not started.

## M10.1 · Session revocation and regression resolution

### Shared access defect and correction for team review

The deployed `public.has_application_access()` matches `20261124000001_enable_staff_first_login_password_change.sql` (introduced by `169331988b5bd58ec54d5c1894b6892da9c101c7`, after the authentication foundation). The active, unrestricted account check admits accounts through `account.password_session_floor IS NULL OR EXISTS (...)`. The null branch does not inspect the session ID or session row. The non-null branch compares the JWT session ID as text and checks the session creation floor, but never checks `auth.sessions.not_after`. Later Patient session-invalidation migration `20261209000000` leaves this helper unchanged and was absent from the inspected hosted ledger.

The authenticated gateway validates JWT signature and expiry. An expired JWT is different from a signed unexpired JWT whose Auth session has expired or been deleted. The rollback-only reproduction used the same claims and synthetic account, and the live helper returned true before expiry, after `not_after` passed, and after deleting the session. No real foreign Patient record was inspected. With a non-null floor an absent or mismatched session fails the existing lookup, but an expired session may still satisfy the floor comparison.

The proposed shared helper body is below. It keeps the role-neutral active-account check and requires a valid, owned, current session for every application role. Patient-only entry points and ownership helpers must continue rejecting incorrect roles. The existing SQL function should remain `STABLE SECURITY DEFINER` with empty search path and authenticated-only execution. The following was exercised as a temporary comparison function, without replacing the real helper.

```sql
SELECT EXISTS (
    SELECT 1
    FROM public.user_accounts AS account
    JOIN auth.sessions AS session ON session.user_id = account.id
    WHERE account.id = (SELECT auth.uid())
      AND account.status = 'active'
      AND NOT account.must_change_password
      AND session.id = CASE
          WHEN pg_catalog.pg_input_is_valid((SELECT auth.jwt() ->> 'session_id'), 'uuid')
          THEN (SELECT auth.jwt() ->> 'session_id')::uuid
      END
      AND (session.not_after IS NULL OR session.not_after > pg_catalog.statement_timestamp())
      AND (account.password_session_floor IS NULL OR session.created_at >= account.password_session_floor)
);
```

The comparison returned true for a live synthetic Patient session and false for expired and deleted sessions, a malformed session ID, an inactive account and a session older than the password floor. An otherwise valid session at the floor was accepted. Gateway expiry/signature rejection and wrong-role access remain separate checks. Before deployment, the Auth and database owners must explicitly approve changing this shared contract for Patient, Doctor, Administrator and Receptionist, and approve the exact versioned migration and deployment separately. Run a signed fixture with an expired JWT through Auth and REST, exercise real logout and session expiry with an otherwise valid JWT, confirm Patient-only RPC role rejection, and confirm valid and restricted staff sessions and service provisioning. Verify that service-role signup and staff first-login completion continue to use their server-only paths. Restricted staff still need minimal account visibility for password change, and the replacement session must satisfy the floor at equality. Restore the exact deployed `20261124000001` helper definition and grants in a separately approved rollback if needed. The shared helper remains unchanged.

Patients affected include profile and appointment policies reached through `doctor_internal.role()` and `owns_patient()`, the notification policy and read RPCs, booking and cancellation/rescheduling, owned published consultation projections, and support list, detail, submission and history. The deployed directory, reschedule, profile and preference RPCs have additional session checks in their own definitions where documented. A Patient page-level check would not address callers reaching the same data through REST or database policies.

### Performance assertions and corrections

| Assertion | Prior expectation and observed cause | M10.1 result |
|---|---|---|
| M14-CSS-01 | Literal `--pat-navy: #0F172A` absent. `patient.css` uses approved `--pat-sidebar: #102a43` in the sidebar selector. Obsolete token name and value. | PASS, verifies the real scoped sidebar binding. |
| M14-CSS-02 | Literal `--pat-primary: #2563EB` absent from `patient.css`. The Patient alias resolves through `theme.css`. Obsolete location assumption. | PASS, checks both the alias and source value. |
| M14-CSS-03 | Unused historical medical teal token absent. Current Patient status styling uses `--pat-success` in `patient.css`. Obsolete visual contract. | PASS, verifies the active status token and use. |
| M15-CSS-05 | Shell markup and JS existed, but neither Patient stylesheet styled the progress states. Confirmed feedback defect. | PASS, restored styles in `patient-feedback.css`. Chrome measured a visible 3 px bar in the active state. |
| M14-CSS-06 | Test expected the reduced motion media rule in `patient.css`. Feedback motion rules live in `patient-feedback.css`. Obsolete file assumption, with missing progress coverage linked to M15-CSS-05. | PASS, the progress transitions are disabled in reduced motion. Chrome measured 0 s instead of 0.7 s. |
| M16-PERF-06 | Expected a short list to stand in for the inbox-wide unread total. M09 deliberately switched to the exact count, independent of the display window. A separate page fallback retried that count after an explicit unavailable bundle result. | PASS, one list request and one exact count on success, with cached repeats. A failing-count fixture verifies the inbox stays usable and the page avoids an extra count request after the bundle's two attempts. |
| M16-UI-04 | Expected removed `hasUnsavedFormChanges` symbol. `shell.php` calls `dirtyForms.isDirty()` via the confirmation guard. Obsolete implementation marker. | PASS, keeps checks for URL coalescing, latest-navigation-wins, skeleton, dirty guard and restoration. |

The loopback request counters confirmed one unread count per successful cached path, invalidation after bulk read, one Doctor directory fetch for list plus detail lookup, one eligible service fetch for repeated reads, and zero extra reads after the four-resource prefetch. The booking and appointment pages still release their session lock on eligible GETs. The updated performance suite passed 20/20. The 35 focused, 30 registration, 52 preference, 19 read-bundle, 20 directory, 7 inbox navigation and 32 reschedule/filter checks passed. PHP lint, JavaScript syntax and Git whitespace passed. The application retains 16 Patient routes and 21 FAQs.

### Hosted deployment approvals and handoffs

The registration and clinic-location SQL drafts were reviewed without editing either. The hosted catalogue still lacks the registration intent table and both provisioning RPCs, does not grant the provisioning role access to the existing Patient preference option RPC, and contains three active clinics with addresses. Both deployment approvals were explicitly deferred. No hosted migration, account creation, notification action or other write ran.

- **Registration** · SHA-256 `ADB741A07D468492B55370A6A7110D7751475E0296D5E657B430C345805CD92C`. Approve exactly the draft that creates `public.patient_registration_intents`, its one-active-email and lookup indexes, RLS and pending preference constraints, both service-only `provision_patient_account*` signatures, and grants catalog EXECUTE to service_role. It uses `20261203000002`, the intent preference portion of `20261204000000` and both audit-corrected bodies of `20261212000000`, depending on deployed `20261216000000`, Auth users, account and profile tables, directory eligibility and audit tables. Trusted Auth app metadata, normalized email, exact intent and preference binding, row locks, fixed Patient role and unique keys guard retry. Application account, profile, intent and audit commit together with the verified new account as actor. Auth creation happens separately and can resume via the original password-bound identity. Existing accounts and staff paths are preserved. Mailbox ownership is not verified. Use a single-migration CLI dry run against the stated hosted reference before apply, verify ledger and grants after commit, and keep server credentials private. Rollback withdraws provisioning and intent privileges and the new catalog grant transactionally while retaining signup history. A hosted test account is a separate approval.
- **Clinic locations** · SHA-256 `A46952F0EA110C9250C3751F2A9AAECA9242C84E3E10C91FBB4120DB14731826`. Approve exactly one `public.list_patient_clinic_locations()` RPC and its authenticated-only grant. It depends on the deployed `list_patient_services_and_availability()` from `20261205000000` and `public.clinics`. It projects only clinic ID and address for eligible active clinics. Existing Patient session and published Doctor offering checks remain the scope boundary. Direct table grants and staff functions are untouched. Apply only after a single-migration CLI dry run, verify expected Patient rows and anonymous/staff denial, and wire the approved Patient display after availability. Rollback revokes and drops the new RPC in a transaction without CASCADE.

The authenticated Patient browser showed no published consultation link or clinical notification. SUP001 is Open with status history and zero staff replies. The Doctor publication and prescription handoff, Administrator reply and resolution, clinic-level support routing and Receptionist status producer remain pending. A distinct consultation type needs team-owned canonical type identifiers and labels, an approved Doctor-to-type eligibility assignment, and a Patient-safe published projection. Service names cannot supply that contract. Both notifications remained unread and the hosted Patient reminder job remained absent.

The user chose to leave M10.1 unstaged for browser review. No M10.1 commit or push was made. Fresh remote verification returned `b17b857354a70801bd27911fc75dcd56682e723f` for `feature/patient`.

### M10.1 manual acceptance and Git closure

The user subsequently approved M10.1 manual acceptance. The accepted navigation-feedback and exact unread-count corrections and their two test files were pushed as `c415d66d181861b4873c4e6156ae1507b80fc161`. A live remote read confirmed this hash on `feature/patient`. PHP lint and Git whitespace checks passed. The affected performance and inbox suites reran with 20 and 7 passing checks respectively. The existing 215-check evidence is preserved across the eight numbered suites (35 focused, 30 registration, 52 preferences, 19 read-bundle, 20 directory, 7 inbox, 32 reschedule/filter and 20 performance). The other six suites were not rerun for closure.

Independent packages are ready for review. Both hosted SQL drafts retain their verified checksums.

- [A · Shared session revocation](M10_APPROVAL_A_SESSION_REVOCATION.md)
- [B · Hosted Patient registration](M10_APPROVAL_B_PATIENT_REGISTRATION.md)
- [C · Hosted Patient clinic locations](M10_APPROVAL_C_CLINIC_LOCATIONS.md)

No shared authentication contract, hosted SQL, scheduler, notification or support record was changed during closure. The verification reports and review packages are versioned separately from the accepted Patient code. All four manual browser acceptance checks passed as reported by the user. The broader M10 security and hosted readiness items await separate approvals.

## M10.2 independent SQL review

The 215 numbered M10 results remain historical evidence. M10.2 added six rollback-only registration scenarios and a rollback-only clinic role/ACL check. See the three approval packages for scope, exact SQL, gateway readiness and unresolved deployment checks. Registration remains blocked on direct expired-intent recovery and concurrency verification. Clinic UI integration awaits the hosted RPC contract. The shared session replacement remains a review-only draft.

The approved hosted target was queried read-only for definitions, privileges and constraints. The hosted directory and preference catalog bodies matched their repository migrations. Registration and clinic proposal objects remain absent. PHP and JavaScript lint were inapplicable because neither language changed.

## M10.3 clinic preflight and signup recovery

M10.2 review closure was pushed and independently verified at 3439bce8c0e3293ad4aee78179810b4a69ece195. Review completion does not authorize deployment. The disposable CLI dry-run listed one clinic migration. Rollback-only projection checks and the focused mocked registration and directory suites ran in M10.3. The suites passed 31 and 20 checks respectively. Eight affected PHP files passed lint. The 215 historical results remain intact. Real browser viewport and concurrent registration verification remain pending. See Packages B and C for the expiry-recovery limits and approval gates.

## M10.4 approved clinic deployment

Hosted CLI deployment applied only the checksum-verified clinic migration. The read-only postcheck verified ledger and function metadata. Existing hosted Patient session expiry gates actual projection, UI activation and browser acceptance. Shared session security remains disposable-only. Registration now provides actionable retry instructions while preserving original intent preferences. Ten affected PHP files passed lint. The focused registration and directory suites passed 31 and 20 checks respectively. The 215 numbered results remain historical evidence. Disposable verification passed 12 signed security cases, and the 20 registration cases passed at their documented HTTP, PHP validation or PostgreSQL test boundaries.

### Hosted clinic verification completion

The local verification runtime's Auth 401 was traced to fallback to the repository's local publishable key. The dedicated runtime was corrected and its Auth settings call returned 200. The reported Patient sign-in was confirmed by the authenticated projection, which returned three eligible addresses. The Patient clinic address integration was activated and all 15 desktop, tablet and mobile page checks passed. The focused suites passed 31 registration and 22 directory checks, including the new cache and fallback assertions. Eleven affected PHP files passed lint. Package C awaits manual acceptance and Git closure.

## M10.5 closure and completion readiness

- **Package C (COMPLETE)**: Committed in two incremental commits (`2e9d81e`, `cc21437`) and pushed to `origin/feature/patient` (remote HEAD `cc21437e978ece3964184592fa7588ed5f929eb5`). `supabase/migrations/20261217000001_m10_patient_clinic_locations.sql` retains SHA-256 `A46952F0EA110C9250C3751F2A9AAECA9242C84E3E10C91FBB4120DB14731826` and matches the hosted ledger.
- **Package A (DISPOSABLE COMPLETE; HOSTED APPROVAL PENDING)**: `SEC-TC05`, `SEC-TC08`, `SEC-TC09` and `SEC-TC10` passed against the disposable gateway (`16/16` total). Four-role disposable compatibility passed for implemented workflows; original helper restored (`00905c9d2608f7664707e15a39d847bf`). Hosted `has_application_access()` remains unchanged (`5f1fd74b3df15328690a6cb13b12afb7`) pending approval.
- **Package B (READINESS COMPLETE; HOSTED APPROVAL PENDING)**: Hosted preflight confirmed registration objects absent and `list_eligible_preference_options()` missing `service_role` EXECUTE. Unstaged `supabase-client.php` change affects only `RegistrationService::registerDirect()`. Runtime changes remain uncommitted until hosted deployment & acceptance.
- **Regression (newly executed vs. historical)**: Newly executed 22/22 directory checks, 31/31 registration mocked checks, PHP lint on all Package C and pending Package B PHP files, and `git diff --check`. Reused historical evidence: 215 numbered M10 checks, 20 disposable registration cases, 15 hosted clinic browser checks, 5 manual clinic acceptance checks, and 12 prior signed gateway cases.
- **M10 completion readiness**: NOT YET COMPLETE — Package A hosted deployment, Package B hosted deployment & runtime acceptance, Doctor consultation publication, Administrator SUP001 reply & clinic routing, Receptionist producer, consultation-type catalog, and hosted reminder scheduler activation remain open.

## M10.6 migration coordination and closure readiness

| Package | Original and candidate | SHA-256 | Hosted status and next gate |
|---|---|---|---|
| A Shared session security | 20261217000000_m10_shared_session_security_proposal.sql → 20261217000003_m10_shared_session_security.sql | 2FD3F8CB7F6C49846B2293053B7706E1FDFD23206A1E18B24875EF45D70C7500 | BLOCKED — APPROVAL REQUIRED. Current helper remains vulnerable to revocation bypass. Verify owners, ACL, hosted-only callers and signed behavior. Prior definition is the rollback candidate. |
| B Patient registration | m10-registration-proposal.sql → 20261217000002_m10_patient_registration.sql | B325784F8B915F62C3B0E56D1DEADBC31DECE3E665D8523930151A2555FB6409 | BLOCKED — APPROVAL REQUIRED. Intent and provisioning objects absent. Requires Patient preference and eligibility dependencies, server runtime acceptance, synthetic acceptance and separately authorized cleanup. Disable signup and withdraw provisioning privileges for rollback. |
| C Clinic locations | 20261217000001_m10_patient_clinic_locations.sql in supabase/migrations | A46952F0EA110C9250C3751F2A9AAECA9242C84E3E10C91FBB4120DB14731826 | COMPLETE — HOSTED VERIFIED. The ledger still contains the exact version. Both closure commits and 15 responsive plus five manual acceptance checks are preserved. |
| D Appointment reminders | 20261207000000_patient_appointment_reminders.sql → 20261217000004_m10_patient_reminder_activation.sql | B224A6C9AA93BE8CDE936643437D4D691C806A27A73B18055AA3E58EEC524DA5 | PREPARED FOR REVIEW — HOSTED ACTIVATION NOT AUTHORIZED. Requires cron, existing preferences and notifications. Verify execution history after approval. Unschedule only the Patient job for operational rollback. |

If all pending packages are approved in this order, apply B (02), A (03) and D (04) as independently scoped migrations. There are no SQL dependencies among them. If a later one is authorized first or a team migration advances the ledger, rebase the remaining candidate filenames forward and verify the exact bytes against the then-current ledger. No ledger repair, reset or include-all is needed.

Current read-only evidence shows zero published consultations for the authorized Patient associated with SUP001, SUP001 open with zero stored status-event rows and zero support messages, and no explicit check-in or consultation-type contract in the inspected catalog. The earlier browser status-history presentation is historical evidence. The dedicated runtime was reachable but the prior bearer had expired. Browser evidence for the 16 pages and 21 FAQs was reused. A browser recheck of publication and staff response can follow when genuine records exist. Hosted cron has two Doctor jobs and no Patient reminder job. The eligibility estimate was zero at inspection.

The 215 numbered checks, 16 signed gateway cases, 20 integrated registration cases, 31 registration regressions, 22 directory checks, 15 responsive checks, five manual clinic checks and 12 disposable reminder checks remain separate historical evidence. M10.6 added catalog checks, checksum comparisons and disposable baseline confirmation. No candidate SQL or PHP implementation changed. No repeated behavioral test run was required. M10 remains open for the exact hosted approvals and team dependencies in the handover.

## M10.7 hosted checkpoint

The initial hosted ledger had 21 entries ending at 20261217000001. Individual dry-runs and deployments applied only B 20261217000002, A 20261217000003 and D 20261217000004, leaving 24 entries. Canonical checksums match the M10.6 inventory. Package C remains complete.

PAT-REQ-01, 04, 05 and 06 have hosted synthetic acceptance evidence for signup, binding, duplicate denial and immediate login. The registration runtime release remains pending its release checkpoint. PAT-REQ-24 has hosted exact-definition and legitimate synthetic Patient checks with disposable negative evidence. Fresh existing-Patient compatibility is tracked separately. M09 is DEPLOYED — HOSTED ACCEPTANCE PENDING for actual notification delivery. The first hosted scheduler invocation succeeded with zero reminders and zero duplicates. All other traceability evidence is retained. Doctor, Administrator, Receptionist and consultation-type handoffs remain team dependencies.

New checks include 31 mocked registration assertions, PHP lint on four registration files, Chrome registration and Patient login layout checks at 1440 and 390 px, and Git whitespace validation. The prior 215 numbered regressions, 16 disposable signed security checks, 20 disposable registration integration cases, 22 directory checks, 15 responsive and five manual clinic checks, and 12 disposable reminder cases remain distinct evidence. M10 stays open pending final runtime and team integration verification.

## M10.8 Patient-owned verification

The hosted ledger remains at 24 entries through 20261217000004. All four canonical package checksums match. The privately signed-in existing Patient passed the deployed helper and fresh GET checks below. No PHP error diagnostic appeared. M10.8 used normal application HTTP requests. It reused earlier browser evidence for JavaScript and responsive layout.

| Patient page | M10.8 result |
|---|---|
| Dashboard | HTTP 200 |
| Healthcare Services | HTTP 200, actual clinic address visible |
| Find Doctors | HTTP 200 |
| Doctor Profile | HTTP 200 through existing directory link |
| Book Appointment | HTTP 200 through existing Doctor link |
| My Appointments | HTTP 200 |
| Appointment Details | HTTP 200 through owned list link |
| Reschedule Appointment | HTTP 200 through existing owned link, read only |
| Notifications | HTTP 200 and two unread preserved |
| Consultation History | HTTP 200, hosted published count zero |
| Consultation Details | BLOCKED — TEAM DEPENDENCY, genuine published record absent |
| My Profile | HTTP 200 and one own profile through API |
| Support Centre | HTTP 200, previous 21 FAQ evidence retained |
| Submit Support Request | HTTP 200, no submission |
| My Support Requests | HTTP 200 |
| Support Request Details | HTTP 200, SUP001 and empty stored history confirmed |

PAT-REQ-24 has fresh hosted legitimate-access and existing-to-synthetic profile isolation evidence. Reverse and foreign record checks were not run on hosted because no active synthetic session or retained credential was available. PAT-REQ-01, 04, 05 and 06 retain hosted signup evidence and the source release is complete. Permanent runtime is BLOCKED — RUNTIME CONFIGURATION with the infrastructure owner. M09 is DEPLOYED — DELIVERY VERIFICATION PENDING. Doctor publication, Administrator reply/routing, Receptionist producer and consultation-type contracts stay BLOCKED — TEAM DEPENDENCY. Prior evidence and owners otherwise remain as recorded in the matrix and handover.

New evidence is 31 mocked registration tests, four PHP lint checks, Git whitespace, ledger and catalog checks, 15 existing Patient route GETs and one-direction hosted profile isolation. The prior 215 numbered results, 16 signed security cases, 20 disposable registration cases, 22 directory results, 15 responsive and five manual clinic checks, and 12 reminder cases remain distinct. No new application feature or migration was introduced.
