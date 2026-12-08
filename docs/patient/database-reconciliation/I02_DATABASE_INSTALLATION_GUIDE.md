# I02 Database Installation Guide

- **Software Versions:** PostgreSQL `17.12`, Supabase CLI `3.4.0`, PHP `8.x` (for verification scripts), Docker.
- **Disposable Configuration:** `project_id: i02-5-db-final`, ports `58321`–`58329` (`migrations.enabled: false`, `seed.enabled: false` in `config.jsonc` so Auth/Storage initialize before bootstrap).
- **Bootstrap (`supabase_admin`):**
  1. `CREATE EXTENSION IF NOT EXISTS pg_cron;`
  2. `supabase/bootstrap/grant_doctor_media_worker_params.sql` (`A2259F67191B09CD5F1BB5AB958DB19ACF2592AE6E45C7482EC7E174F3EFA980`)
- **Ordered Migration Chain (`supabase/reconciliation/migrations/` — 47 files):**
  - Execute in filename order as `postgres` with `-v ON_ERROR_STOP=1` (`20261124000000` through `20261217000007`, including `20261214000002_canonical_support_foundation.sql` and `20261214000003_admin_portal_foundation.sql`, excluding superseded `20261205000000_receptionist_foundation.sql` and duplicate `20261217000004_m10_patient_reminder_activation.sql`).
- **Expected Result:** `47/47 PASS`, `31` `public` tables (all `rowsecurity = true`), `25` `admin_*` RPCs, `3` `cron.job` rows, `consultation_types = 0`, `user_accounts = 0`. (Legitimate difference vs hosted `30` tables: `+1` historical `patient_support_requests`.)
- **Verification Commands:** Run `tests/i02-2-disposable-db-verification.php`, `tests/i02-3-clean-install-verification.php`, and `tests/i02-5-admin-and-gap-closure.php` with `ISO_API_PORT=58321`, `ISO_DB_CONTAINER=supabase_db_i02-5-db-final`, `ISO_AUTH_CONTAINER=supabase_auth_i02-5-db-final`.
