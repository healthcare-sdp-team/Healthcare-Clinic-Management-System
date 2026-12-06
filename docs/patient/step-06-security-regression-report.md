# Step 06 Patient security and regression verification

**Status: PARTIALLY COMPLETE.** The approved UI checkpoint is published. Fresh isolated workflow, registration, recovery, catalog and mocked tests ran. Full endpoint-context coverage, simultaneous booking, and automatic reminder row attribution remain open.

## Environment and Step 05 release

- Branch `feature/patient` started at `d2712097c9d1b71c56ebe2f78bc729ead48d1c27`. Explicit manual approval from the Step 06 brief is recorded in the Step 05 report.
- `5886e37f58f1fd31c9eb9d797ac2fa48a6a2a95b` contains the 14 reviewed Patient UI and documentation files. It was pushed normally and verified with `git ls-remote`.
- PHP 8.2.12 with cURL, JSON, mbstring, OpenSSL and sessions. Docker 29.9.3, Supabase CLI 3.4.0, PostgreSQL 17.12. PHP login, Auth health, REST endpoint and Mailpit returned HTTP 200. The runtime and fixtures were confined to `clinic-patient-012-iso`.
- The ledger started and ended at 37, spanning versions 20261124000000 through 20261214000001. No migration was created or applied. M20 SHA-256 matched `505E6A4C1C0F7EAFC4865C9DC4E445AA05D069B6968DA16651A45119CDFC65CF`. M21 matched `B224A6C9AA93BE8CDE936643437D4D691C806A27A73B18055AA3E58EEC524DA5`.

## Module results

Counts listed in the evidence are per assertion or per suite. Categories overlap and should not be added into a unique total.

| Module | Executed and observed | Remaining coverage |
| --- | --- | --- |
| M06.01 Git | PASS. Approved UI commit pushed and remote hash confirmed. | None for the UI checkpoint. |
| M06.02 Baseline | PASS. Isolated endpoint, versions, ledger and two hashes verified. | Full source-to-ledger parity beyond the recorded range and named hashes was not attested. |
| M06.03 Auth | PASS. Blank registration returned 422. New synthetic registration, actual Mailpit confirmation, profile completion and Dashboard passed. SQL found one verified profile with expected preferences and one audit row attributed to the account. Valid and invalid password, logout and fresh login passed. Actual Mailpit password reset and new-password login passed. | Unverified and inactive login variants, old password rejection, expired recovery, repeated provisioning, mismatched registration identity and full audit atomicity matrix not run live. |
| M06.04 JWT and sessions | PASS for valid Patient JWT in actual RPC requests, PHP session isolation between two independent cookie jars, and protected access after logout. Shared source shows session rotation, HttpOnly, SameSite=Lax, and conditional Secure for HTTPS. | Missing/malformed/signature/audience/issuer, genuinely expired, revoked-but-unexpired and password-change session-floor behavior not independently tested live. PHP logout is not evidence of JWT revocation. |
| M06.05 RLS and ownership | PASS for catalog observations and targeted live application/RPC checks. All 12 inspected tables had RLS enabled and no anonymous SELECT grant. All 16 Patient routes returned 303 without a PHP session. Cross-Patient appointment and consultation details returned 404 and cancellation RPC returned 403. | Full direct PostgREST identity matrix for profiles, preferences, notices, prescriptions and support, and non-Patient accounts not run. |
| M06.06 RPC and API | PASS for inspected signatures and grants. Retired `invalidate_patient_sessions_on_password_change(uuid)` absent. The first-login completion routine had no anonymous or authenticated execution grant. One support creation signature was present. | Full endpoint permission matrix and source review of every routine not completed. |
| M06.07 Booking | PASS for real preview, required slot validation, pending persistence, one row after replay, and sequential competition. Competing RPC was rejected with serialization conflict, surfaced as HTTP 500 by PostgREST. | Simultaneous requests and full invalid input matrix not run. |
| M06.08 Reschedule and cancel | PASS. Same-slot selection rejected, valid change increased the version, old slot became available and new slot booked. Owner cancellation persisted, released the slot and produced one notification. Foreign cancellation was denied and replay created no duplicate. | Simultaneous cancellation/reschedule and all stale/ineligible states not repeated live. |
| M06.09 Notifications and reminders | PASS for individual and bulk read persistence, one reminder from a direct generator call, and successful automatic pg_cron executions. A read-only timestamp comparison found one successful run with a reminder row created within its recorded start and end times. | The timestamp match is historical correlation. A controlled eligible fixture was not tracked from before to after an automatic run. Exclusion and duplicate scheduler cases were not independently verified. |
| M06.10 Consultations and prescriptions | PASS. Owned published details and prescription displayed, missing-prescription view loaded, second Patient history was empty, foreign ID returned 404 and malformed ID returned 400. Controlled literal markup was rendered as text. | Direct REST ownership checks across all clinical objects not run. |
| M06.11 Profile and preferences | PASS. Contact, preferred service and reminder settings persisted. Fresh login displayed the stored contact. | Full live invalid-profile and preference matrix not run. |
| M06.12 Support | PASS. A real appointment-linked request persisted with success feedback and was found using search and status/type filtering; details retained its appointment. | Live support idempotency replay, paging beyond the first result page, other request types, and the full cross-Patient REST matrix not rerun. Staff response submission is a team dependency. |
| M06.13 Web security | Targeted PASS for invalid appointment/consultation references and literal output in the workflow suite. The mocked registration, date, reschedule CSRF and token assertions passed. | Full fresh live CSRF, output escaping, redirect, security header and mass-assignment matrix not run. |
| M06.14 Errors | Mocked PASS for 503, permission and conflict paths exercised in the directory, bundle, preference and reschedule suites. Live booking conflict rejected. | Fresh timeout, malformed upstream response and live fault injection not run. |
| M06.15 Regression | Directory 20, reschedule/filter 32, registration 29, bundle 19, preferences 52, profile cache 6, inbox navigation 7 assertions passed. Profile edit and bulk notifications also returned successful suite exits. | M21 standalone SQL fixture requires a separate empty instance and creates roles. M23 SQL fixture uses simulated JWT claims. Neither suite ran against the existing stack. |
| M06.16 Browser | PASS. Chrome 158.0.8127.107 passed all 96 layouts at 1920, 1366, 1024, 768, 390 and 360 px, with no console errors, failed requests or document overflow. All 29 interaction assertions passed, including keyboard focus, Escape dismissal, search and mocked toast placement. | Edge 158.0.4370.61 installed but not run. Firefox executable not found at the standard installation path. New live success screenshots and a full assistive technology audit were not run. |
| M06.17 Evidence | Report and sanitized local artifacts recorded. | Remaining coverage keeps this checkpoint partial. |

## Findings and corrections

| ID | Classification | Evidence and disposition |
| --- | --- | --- |
| REG-FIX-01 | Informational, corrected | Registration mock REG-13 and REG-23 initially failed because its loopback callback was configured without the matching test allowlist. Injected the exact same callback origin into the Patient test fixture. All 29 assertions passed on rerun. Production configuration and assertions were preserved. |
| FIXTURE-01 | Informational, recovered | The existing live harness initially failed before workflow submissions because it looked for a schedule on the following calendar day. Reused the existing future synthetic schedule and selected slots whose start was after the current time. The rerun passed all 32 assertions. |
| RPC-REVIEW-01 | Informational, open | The anonymous role can execute the existing `generate_support_request_reference` helper. The reviewed SQL generates a date and random reference and does not read Patient data. This is a least-privilege review item, with no observed disclosure or unauthorized mutation. |
| SCOPE-01 | Team dependency | Shared password-session behavior remains a review dependency until real expired, revoked and post-password-change token contexts can be tested. No shared fix was applied. |

## Evidence register

- `%TEMP%/clinic-patient-012-iso/step06-evidence/live/functional-results.json` contains the 32 passing fresh assertions. Original labels P01–P16 map to the corresponding portal pages. BOOK-OPTIONS, BOOK-VALIDATE, BOOK-PREVIEW, BOOK-REPLAY, RESCHEDULE-OPTIONS, RESCHEDULE-INVALID, CANCEL, N-REMINDER, N-INDIVIDUAL, N-BULK and AUTH-01 through AUTH-04 record the respective workflow and expected-denial results.
- `registration.txt` and `recovery.txt` contain sanitized live registration and recovery status. `anonymous-pages.json` contains 16 anonymous PHP guard outcomes. `catalog.txt` contains read-only catalog metadata and scheduler execution history.
- `browser/layout-results.json` maps page and viewport to full-page screenshots. The sweep uses previously recorded owned synthetic identifiers and genuine local authentication. The initial browser attempt encountered an expired session and was stopped. The authenticated rerun is the final evidence.
- `state-recheck.json` and the accompanying screenshots record the 29 interaction assertions. The authenticated Dashboard was restored. Toast samples are mocked presentation evidence. Live workflow responses verified feedback content separately.
- Step 06 changes are the Patient registration test fixture and this report, in addition to the separately approved Step 05 checkpoint. Temporary evidence remains outside source control.

Other roles, shared source, shared Auth infrastructure, original local and hosted databases, schema and migrations were unchanged. The executed coverage does not establish that all high-severity risks have been ruled out. Step 07 should wait for the remaining Step 06 coverage and was not started.
