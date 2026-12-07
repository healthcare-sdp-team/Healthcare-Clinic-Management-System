# M10 Patient functionality and security verification

Verification target is `healthcare-development` (`xkpikqcytpfjezzgaxgf`), through the signed-in Patient portal on port 19093. Disposable Supabase and mock-backed application results are identified separately. The approved simplified workflow supersedes the mailbox callback and public Patient recovery behavior described in the older reports. The coursework and SRS source documents were unavailable in this checkout. Requirement identifiers are taken from the tracked Patient completion report and reconciled with the later approved scope and common-project integration evidence.

## M08 and M09 closure

The user confirmed both manual browser acceptances on 7 December 2026. M08 was committed as `c0c3364e7ed6575e0186cd43e8341f78f9e18811` and includes the canonical support implementation and the already-deployed Patient status history migration. M09 was committed as `b17b857354a70801bd27911fc75dcd56682e723f`. Both were pushed to `feature/patient` and a fresh GitHub read confirmed the latter head. Earlier mixed report additions and local Supabase configuration and templates were excluded from those commits.

SUP001 was Open with status history available and zero visible staff replies. The Administrator must reply and resolve it through the authorised System Support Inbox. Clinic requests still need a designated owner and an authorised clinic-scoped inbox, reply and status workflow. The two hosted notifications stayed unread and the hosted reminder scheduler stayed off. Disposable REM-TC01–REM-TC12 and pg_cron run 1056 remain the automatic reminder evidence.

## Requirements traceability

| Requirement | Implementation and contract | Evidence and status | Dependency |
|---|---|---|---|
| PAT-REQ-01 · Patient registration and validation | Register, `RegistrationService::registerDirect()`, intent table and provisioning RPCs | BLOCKED — missing backend or team dependency. Disposable signup and 30 registration assertions passed. | Registration migration and separately authorised hosted signup. |
| PAT-REQ-02 · Registration and authentication CSRF | Register and login, `AuthService::verifyCsrf()` | PASS — isolated verification. Invalid registration CSRF returned 403. | None. |
| PAT-REQ-03 · Rate limiting | Registration and login limiters | PASS — isolated verification. Registration and limiter suites. | Legacy resend is outside current Patient scope. |
| PAT-REQ-04 · Intent binding and role assignment | Server credential, Auth app metadata, provisioning RPC | PASS — isolated verification. Mismatched preferences rejected and an active Patient profile created once. | Deployment and hosted signup. |
| PAT-REQ-05 · Duplicate registration | Register, intent uniqueness and Auth duplicate checks | PASS — isolated verification. Duplicate submission rejected. | Hosted signup approval. |
| PAT-REQ-06 · Registration completion policy | Direct server-side Auth creation and immediate email/password login | PASS — isolated verification. Immediate login passed. Mailbox ownership verification and public Patient recovery are outside the superseding approved scope. | Hosted signup approval. |
| PAT-REQ-07 · Dashboard | Dashboard, owned profile and appointments, REST unread count | PASS — actual hosted verification. Signed-in Dashboard showed two unread. | None. |
| PAT-REQ-08 · Find Doctors and filters | Find Doctors, `list_public_doctors`, Patient services directory | PASS — actual hosted verification. Published doctor links rendered and opened. | No distinct consultation type source. |
| PAT-REQ-09 · Doctor Profile | Doctor Profile, published doctor projection | PASS — actual hosted verification. Existing directory profile opened. | No distinct consultation type assignments. |
| PAT-REQ-10 · Eligible clinic services | Healthcare Services and booking, eligible clinic/service directory RPCs | PASS — actual hosted verification. Services rendered. Isolated directory suite passed 20 checks. | Clinic street addresses need a Patient read contract. |
| PAT-REQ-11 · Booking slots | Booking, `list_doctor_booking_slots` | PASS — actual hosted verification. M05/M06 slot evidence and M10 booking route. | Slot availability changes with time. |
| PAT-REQ-12 · Book appointment | Booking, `book_doctor_appointment` | PASS — actual hosted verification. M06 booking evidence reused. | No fresh hosted write. |
| PAT-REQ-13 · Owned appointment history and doctor references | My Appointments, scheduling projection and doctor-code resolver | PASS — actual hosted verification. Owned history and details links opened. | None. |
| PAT-REQ-14 · Notification inbox and appointment navigation | Notifications, recipient REST projection and owned reference resolution | PASS — actual hosted verification. Both genuine appointment notifications opened details. | Populated consultation and support notifications await handoffs. |
| PAT-REQ-15 · Individual notification read | Notifications, `mark_doctor_module_notification_read` | PASS — isolated verification. Recipient mutation, replay and foreign denial verified. | Hosted read-state modification excluded. |
| PAT-REQ-16 · Bulk notification read | Notifications, `mark_patient_notifications_read` | PASS — isolated verification. Owned read count and foreign preservation verified. | Hosted read-state modification excluded. |
| PAT-REQ-17 · Appointment Details | Appointment Details, owned scheduling projection | PASS — actual hosted verification. Owned detail opened, including the earlier cancelled record. | None. |
| PAT-REQ-18 · Cancellation and released slot | Appointment Details, `cancel_patient_appointment` | PASS — actual hosted verification. M06 evidence reused. | No fresh hosted write. |
| PAT-REQ-19 · Rescheduling | Reschedule Appointment, Patient reschedule and proposal responses | PASS — actual hosted verification. M06 mutation evidence and M10 owned reschedule form. | Receptionist status producer handoff pending. |
| PAT-REQ-20 · Published consultation history | Consultation History, `list_patient_consultations` | IMPLEMENTED — hosted handoff pending. Authorised empty history loaded. | Doctor publication for the signed-in Patient. |
| PAT-REQ-21 · Consultation details and prescription | Consultation Details, `get_patient_consultation_summary` | IMPLEMENTED — hosted handoff pending. Populated synthetic and foreign/unpublished checks passed in the focused suite. | Doctor publication with prescription items and medication instructions. |
| PAT-REQ-22 · Profile view and account-scoped cache | My Profile, Patient projection and request cache | PASS — actual hosted verification. Profile opened. Six isolated cache tests passed. | None. |
| PAT-REQ-23 · Edit profile and preferences | My Profile, `update_patient_profile`, `update_patient_preferences` | PASS — actual hosted verification for address persistence and restoration in M08.1. Disposable SQL verified save and exact restoration of phone, address, date of birth and gender, and blocked a full-name change. Isolated preferences and dirty forms passed. | Additional hosted field mutation needs approval. |
| PAT-REQ-24 · Auth, session and cross-Patient isolation | Shared authentication guard, Supabase policies and Patient RPCs | FAIL — confirmed defect in disposable session revocation. Separate ownership and anonymous checks passed where asserted. | Shared access-contract approval and isolated verification of correction. |
| M08 · Support submission, categories, list and history | Support Centre, Submit Support Request, My Support Requests and Support Request Details, canonical support records and Patient RPCs | PASS — actual hosted verification for owned system request SUP001 and status history. All 21 FAQs present. | Administrator reply and clinic routing remain pending. |
| M09 · Automatic appointment reminders | Patient preferences, private generator and pg_cron | PASS — isolated verification. REM-TC01–REM-TC12 passed. | Hosted scheduler remains off by instruction. |
| M10.4 · Clinic locations and consultation types | Clinic address exists in common database. Directory contains published service assignments. | BLOCKED — missing backend or team dependency. Existing Patient RLS excludes direct clinic locations. No distinct type or modality source exists in the inspected schema. | Clinic location projection approval and team agreement on consultation type data model. |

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
