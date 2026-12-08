# M11.2 live cross-role verification

## Evidence and baseline

GitHub and local source agreed at `0ff93268f7eb55dff4127cba80d37ab8354b5d78` before the seven-report M11.1 commit. GitHub now reports `bf7efb0d840c519be76b91466ec07bd75e9831e8` on feature/patient. Hosted read-only SQL confirmed healthcare-development (`xkpikqcytpfjezzgaxgf`), 24 ledger entries and latest version `20261217000004`. The existing local Supabase config edit and untracked templates were preserved. See [M11.1 route inventory](COMPLETE_ROLE_PAGE_INVENTORY.md) for entry points and earlier Patient evidence.

## Actual HTTP observations

Shared login at `http://localhost:19094/auth/login.php` returned HTTP 200. Both Doctor and Admin dashboards redirected there. These probes used fresh cookie-free requests. No authorized staff browser context was accessible, and the existing Patient profile was left alone. PHP/JS and network checks under authenticated staff accounts remain unexecuted. Source still contains all 16 Patient entry points and 21 FAQ items. The reminder FAQ's activation statement is stale, as recorded in the [ownership matrix](INTEGRATION_CORRECTION_OWNERSHIP_MATRIX.md).

| Role | Actual local routes probed | Signed-out HTTP | Authenticated outcome |
|---|---|---|---|
| Doctor | index.php, profile.php, availability.php, appointments.php, consultations.php, settings.php, profile-public-preview.php under /doctor/ | 303 each | Pending dashboard, profile, specialisation, clinic/service assignments, availability, appointment list/detail, consultation/prescription management, dashboard notifications and settings |
| Administrator | index.php, users.php, support.php, reports.php, notifications.php, profile.php under /admin/ | 303 each | Pending dashboard, users and role-filtered Patient/Doctor views, appointment monitoring, System Support, reporting and inbox |
| Patient | /patient/index.php | 303 | M11.1 authorized GETs reused; no M11.2 authenticated browser test |
| Staff auxiliary endpoints | Doctor profile-media.php, profile-picture.php, debug-upload.php, retired profile-notifications.php; Admin report-export.php | Unexecuted | Inspect media via its parent, the read-only export if needed, and documented 404/410 behavior. Preserve application data and read state. |

Source has no standalone System Admin clinic/service management page. Review service visibility in dashboard/reporting and confirm the intended management owner with the team.

## Same appointment and later hosted checks

Hosted aggregate has four pending, one confirmed and one cancelled appointment. Patient list/detail, Doctor schedule/detail and Admin monitoring consume the canonical appointments contract. M11.1 observed Patient data, while same-UUID staff comparison remains unexecuted. Staff account identity and overlap are unknown. Establish an existing Patient-owned appointment also assigned to the signed-in Doctor. On that exact row compare UUID, Patient/Doctor links, clinic, service, displayed date/time and time zone, current status and the history available in each view. Use Admin dashboard/report approval scope; record presentation gaps separately from data mismatches. If authorized accounts have no overlap, record that limitation and keep test pending.

Hosted published versions and prescription items both count zero. No reminder notification type exists in the current hosted aggregate. Cron job 4 is active every five minutes; last observed run 16032 succeeded at 22:35 Asia/Colombo on 7 December 2026. Delivery still awaits naturally eligible data. SUP001 owner has two unread notices. No notification controls were used. Permanent trusted registration remains blocked on infrastructure-owned runtime and persistent private provisioning configuration with controlled restart verification. See [submission readiness](../M11_SUBMISSION_READINESS_CHECKLIST.md).

## Private session handoff

The Doctor and System Administrator account holders should each open `http://localhost:19094/auth/login.php` privately in separate profiles and complete any required authorized first-login process themselves. Keep Doctor dashboard, appointments and consultations and System Admin dashboard, users, reports and Support Inbox open in their respective profiles. In System Support, search SUP001 with filters cleared and leave the detail open. Keep the existing Patient profile untouched and retain its My Appointments, matching Appointment Details and SUP001 detail for comparison. Make the authorized contexts accessible to the verification operator or have the holders perform the checks together. Record response codes, render state, console errors, PHP errors and permitted scope with private values redacted.
