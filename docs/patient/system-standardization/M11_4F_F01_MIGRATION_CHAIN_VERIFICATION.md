# M11.4F F-01 Migration Chain Verification

- **Disposable Stack:** `m11f-clean-install` (PostgreSQL `17.12.0.002`, Supabase CLI `3.4.0`, ports `56321`–`56329`).
- **Total Migration Files in Repo:** 44 `.sql` migrations (`20261124000000` through `20261217000004`).
- **Clean-Install Result with `supabase_admin` Bootstrap:**
  - **37 migrations** (`20261124000000_create_authentication_foundation.sql` through `20261214000001_pass_appointment_row_to_patient_cancellation_event.sql`, including `20261127000000_prepare_doctor_media_worker.sql`) applied cleanly.
  - **Unrelated Historical Blocker Isolated:** Migration #38 (`20261215000000_patient_support_status_history.sql`) failed at statement 1 with `ERROR: relation "public.support_status_events" does not exist (SQLSTATE 42P01)` because `public.support_status_events` originates outside `feature/patient`'s migration chain.
- **Upgrade Rehearsal:** Re-running the four `GRANT SET ON PARAMETER` statements as `supabase_admin` on the populated `m11f-clean-install` database succeeded idempotently (`GRANT` × 4) without altering existing functions, grants, or RLS policies.
