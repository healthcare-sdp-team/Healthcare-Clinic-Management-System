# I02.2 Migration Execution Results

- **Target:** Disposable stack `i02-2-db-iso` (`127.0.0.1:56322`, PostgreSQL 17.12).
- **Bootstrap:** `CREATE EXTENSION IF NOT EXISTS pg_cron;` + `grant_doctor_media_worker_params.sql` executed as `supabase_admin` (`PASS`).
- **Initial Staging Run (with `20261205000001_receptionist_foundation.sql`):**
  - `46/47` passed (`20261124000000` through `20261217000006`, including `20261127000000`, `20261214000002`, and `20261215000000`).
  - `1/47` failed: `20261217000007_receptionist_canonical_integration.sql`, Statement 2 (`create schema reception_internal;`), `SQLSTATE 42P06: schema "reception_internal" already exists`.
  - **Root Cause:** `20261205000000_receptionist_foundation.sql` was superseded by `20261217000007_receptionist_canonical_integration.sql` (and was never applied to hosted).
- **Post-Reconciliation Verification:**
  - Dropped superseded `20261205000001` objects (`reception_internal`, `clinic_receptionists`, `support_requests`, `support_replies`, legacy `reception_*` RPCs) and executed `20261217000007_receptionist_canonical_integration.sql` → `PASS`.
  - Added `notifications.sender_id` to `20261214000002_canonical_support_foundation.sql` and applied to `i02-2-db-iso` → `PASS`.
