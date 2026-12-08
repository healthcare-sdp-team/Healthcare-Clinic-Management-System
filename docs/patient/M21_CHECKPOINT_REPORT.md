# M21 Patient Appointment Reminders

**Status** — Patient application implementation and manual acceptance are complete. Hosted scheduler deployment and timed execution verification remain pending.

## Requirements and implementation

The [M18 checkpoint](m18-appointment-preferences-checkpoint-report.md) and [project roadmap](M20_CHECKPOINT_REPORT.md) assign automatic reminder generation to M21. M18 already provides the opt-in and lead time. No further M21 acceptance specification was located in the repository. The implementation uses the existing Patient inbox and settings, with delivery limited to in-app notifications.

1. Reuse the Patient preference, appointment and inbox contracts. Classify appointment reminders in Notifications and reuse the owned appointment link.
2. Add a private generator and a dedicated five-minute pg_cron job in a separate migration. Each run considers up to 500 due future pending or confirmed appointments for active, eligible Patient accounts with reminders enabled. Due times use elapsed hours and timestamps with time zones.
3. Verify scheduling and eligibility in isolated PostgreSQL, then exercise the synthetic inbox on desktop, tablet and mobile. Obtain manual approval before staging the Patient application and test checkpoint. Keep the M21 migration separate for deployment review.

The generator derives the recipient from the appointment's Patient profile. It locks appointment and preference/account rows while generating reminders and skips rows locked by concurrent updates. The existing recipient/event uniqueness constraint prevents duplicate inserts. The event key uses the appointment ID and scheduled instant, so a routine status or version change won't repeat a reminder. A changed scheduled instant becomes eligible under the current lead time. Historical reminders remain in the inbox and link to the current appointment details. The scheduler returns an insertion count and uses PostgreSQL's transactional insert for retry safety.

The inbox already emitted `ref` links, while Appointment Details expected `reference`. The Patient page now accepts the legacy parameter on GET. Existing write-action validation and ownership checks still apply.

## Verification

| Check | Result |
| --- | --- |
| Existing Patient PHP regressions | 186/186 passed across nine suites |
| Chromium | 34/34 passed, including the prior 29 scenarios, an unread reminder with its owned appointment link, three inbox viewport checks and navigation to current details after rescheduling |
| Local PostgreSQL 17.12 | Six SQL scenarios passed, including real pg_cron job registration on the cached Supabase image, application-role privilege checks, eligibility/recipient checks, timezone and duplicate protection, rescheduling, and rollback-safe retries |
| Syntax and whitespace | Changed PHP and JavaScript passed syntax checks. Git whitespace checks passed. |

The final closure rerun repeated all nine PHP suites, all 34 Chromium checks and all six isolated PostgreSQL scenarios. The SQL suite invoked the generator directly and verified actual pg_cron registration. The browser suite displayed synthetic reminder rows and did not run the scheduler. Timed background execution remains unverified. [Chromium results and screenshots](m21-browser-evidence/).

## Hosted review and Git

The project-scoped MCP reported `supabase_read_only_user` with read-only transactions enabled on `healthcare-patient-testing` (`npraiavmlofapoxbvzof`). Catalog checks confirmed pg_cron 1.6.4, scheduler access for `postgres`, the M18 reminder columns, the inbox recipient/event unique constraint, and recipient-only reads enforced by RLS. There was no existing M21 schema, generator or matching job. Hosted activation and a scheduled-run smoke test remain pending.

The M20 migration remains separate with SHA-256 `505E6A4C1C0F7EAFC4865C9DC4E445AA05D069B6968DA16651A45119CDFC65CF`. The separate M21 candidate migration has SHA-256 `B224A6C9AA93BE8CDE936643437D4D691C806A27A73B18055AA3E58EEC524DA5`. M18–M20 ledger reconciliation remains a team-level task.

The application checkpoint builds on `34c466f` on `feature/patient`. The approved commits cover the Patient inbox navigation fix and reminder presentation, tests, and documentation. Both migration files remain untracked. Hosted activation and a timed-run smoke test require separate approval.

## Manual browser acceptance

The user confirmed desktop and iPhone 12 Pro (390 × 844) acceptance and explicitly approved staging, committing and pushing the Patient application checkpoint. One unread **Appointment reminder** appeared with the correct summary counts and topbar badge. The card, message and actions remained usable, and **View Appointment Details** opened the owned synthetic appointment `APT015` on both viewports. The appointment was Confirmed for 7 December 2026, 11:02–11:32 AM in Asia/Colombo, matching My Appointments. The mobile topbar truncated the title while the full main heading stayed visible. The user accepted this observation as non-blocking.

The next planned milestone is **M22, Support Centre**. Implementation awaits user approval.
