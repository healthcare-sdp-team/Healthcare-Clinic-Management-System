# Package D — Patient appointment reminder activation

**PREPARED FOR REVIEW — HOSTED ACTIVATION NOT AUTHORIZED**

The exact candidate is [20261217000004_m10_patient_reminder_activation.sql](20261217000004_m10_patient_reminder_activation.sql), SHA-256 **B224A6C9AA93BE8CDE936643437D4D691C806A27A73B18055AA3E58EEC524DA5**. It is a byte-identical forward-only copy of supabase/migrations/20261207000000_patient_appointment_reminders.sql. There are no SQL differences. Both definitions and activation remain in one transaction so scheduling failure rolls back the generator and no intermediate hosted schema state is needed. The tradeoff is immediate eligibility on the first scheduled run. Keep the candidate in docs until approval. The historical migration is earlier than the hosted tip and must not be replayed on that target.

## Hosted preflight and eligibility

Read-only target healthcare-development (xkpikqcytpfjezzgaxgf) has applied versions through 20261217000001, pg_cron 1.6.4, Asia/Colombo database time, and the two existing active Doctor jobs. The Patient job, patient_internal schema and generator are absent. The appointment status constraint, Patient preference columns, notification payload columns and recipient/event-key uniqueness support the generator. Notification reads remain subject to authenticated recipient RLS and the shared access helper. The Patient inbox recognizes appointment_reminder and routes it to owned Appointment Details.

The read-only eligibility estimate was **zero due at inspection**. Repeat before activation because existing appointments entering their notification windows may generate reminders on the first or later runs. Each five-minute run is capped at 500 ordered appointments. A backlog drains in batches while records remain eligible. The job runs as postgres in the configured cron database. Eligibility compares timestamps and intervals, and the key uses the appointment start epoch, so display timezone does not change deduplication.

Only future pending or confirmed appointments qualify for active unrestricted Patients with reminders enabled and a valid lead of 1, 2, 6, 12, 24, 48 or 72 hours. Missing or disabled preferences, past visits, cancelled, completed, in-progress and no-show visits are excluded. A changed start can legitimately create a new key on reschedule. Older legitimate notifications retain their link to the current appointment details. Appointment row locks and shared preference/account locks skip contention, and ON CONFLICT against recipient/event key prevents repeat inserts. Notification ownership is the Patient account, derived from the linked profile.

The candidate creates the postgres-owned private schema and an owner-only VOLATILE SECURITY INVOKER generator with an empty search path. Schema usage and function execution are revoked from PUBLIC, anon, authenticated and service_role. It adds no public RPC or notification grants.

## Disposable evidence

Reuse REM-TC01–REM-TC12. The actual automatic pg_cron run 1056 on 7 December 2026 created exactly one owned reminder without manual generator invocation. M10.6 only confirmed the existing disposable job remained active at */5 * * * * as postgres. No candidate behavior changed, so the scheduler and data scenarios were not repeated. Hosted automatic execution and delivery are unverified.

## Deployment and operations

1. Obtain database owner and Patient notification owner approval of exact bytes and separate explicit authorization for hosted activation of this one migration. Confirm the target reference and latest ledger. If another team migration has advanced the ledger past this filename, package a new forward-only filename and reverify the bytes. Neither A nor B is a SQL prerequisite. A closes a separate hosted session-security gap in existing notification reads.
2. Use the approved CLI read-only target to inspect supabase_migrations.schema_migrations, pg_extension, cron.job, pg_proc and the notification uniqueness and preference constraints. Confirm no Patient job or generator and compare the due aggregate before approving operational impact.
3. Prepare a deployment workdir with matching applied ledger markers and only this pending candidate. Verify Get-FileHash -Algorithm SHA256. Run npx.cmd supabase@3.4.0 db push --workdir <scope> --remote=xkpikqcytpfjezzgaxgf --skip-vault --dry-run. Require exactly 20261217000004_m10_patient_reminder_activation.sql. After approval, rerun with --yes instead of --dry-run. Expect only ledger version 20261217000004, the private schema and generator, and one active named Patient job.
4. Read cron.job for jobname, active, schedule, database, username and command. Inspect cron.job_run_details joined by jobid for start_time, end_time, status and return_message. Redact error details as needed. Compare aggregate reminder counts and detect duplicate recipient/event-key groups using count only. An empty due set can produce a successful zero-insert run. Verify a genuine eligible appointment when available through a read-only authorized inbox, without creating a hosted fixture or manually invoking the generator.
5. If rollback is separately authorized, unschedule only patient-appointment-reminders by its exact name and verify absence from cron.job and no new executions. An in-flight run may finish. Withdraw the private function only in a separately reviewed forward migration after dependent jobs are stopped. Preserve all existing notifications and unrelated cron jobs. Verify with scheduler metadata and aggregates.

## M10.7 hosted activation

The approved 20261217000004 migration applied alone and is the final hosted ledger entry. The fresh due estimate was zero. Hosted job 4 is active on */5 * * * * as postgres. The owner-only private generator has its empty search path. Doctor jobs 1 and 2 retained their names, schedules and roles. Actual automatic run 15990 succeeded at 22:00:00 Asia/Colombo on 7 December 2026 and took 0.021194 seconds. The cron return message was 1 row, which describes the function result row. The independent notification aggregate found zero reminder notifications and zero duplicates. Hosted notification delivery remains pending a genuine eligible appointment. The generator was not invoked manually.

## M10.8 operational verification

Hosted job 4 is the only Patient reminder job and remains active every five minutes as postgres. The generator ACL remains owner-only and Doctor jobs are unchanged. The latest observed run was 15996 at 22:05 on 7 December 2026 Asia/Colombo, succeeded in 21.996 ms. The hosted estimate was zero due, with zero reminder notifications and zero duplicate groups. HOSTED SCHEDULER VERIFIED — DELIVERY AWAITING GENUINE ELIGIBLE APPOINTMENT. Disposable run 1056 and REM-TC01–12 remain the delivery and eligibility evidence.
