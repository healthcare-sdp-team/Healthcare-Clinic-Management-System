# I02.3 Clean-Install Test Plan

1. **Fresh Disposable Stack:** Tear down and recreate `i02-2-db-iso` (zero prior state).
2. **Bootstrap (`supabase_admin`):** Execute `CREATE EXTENSION IF NOT EXISTS pg_cron;` and `supabase/bootstrap/grant_doctor_media_worker_params.sql`.
3. **Full Clean-Install Chain (`postgres`):** Execute all `46` reconciled migrations from `supabase/reconciliation/migrations/` **excluding** superseded `20261205000000_receptionist_foundation.sql` and duplicate `20261217000004_m10_patient_reminder_activation.sql` (target: `46/46 PASS, 0 FAIL` in one uninterrupted run).
4. **Parity & Security Re-Verification:** Re-run `tests/i02-2-disposable-db-verification.php` (`33/33 PASS`), verify all `30` `public` tables have `rowsecurity = true`, and verify `cron.job` contains exactly 1 Patient reminder job + 2 Doctor jobs.
