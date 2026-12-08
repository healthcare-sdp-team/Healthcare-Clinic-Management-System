# I02.3 Final Clean-Install Report

- **Worktree:** `c:\Desktop\SDP\Healthcare-Clinic-Management-System-Full-2026-12-02\i02-2-database-reconciliation` (`review/i02-2-database-reconciliation`, base `cadfc36806a2338d8b23a2bade76fead2bbe9c4f`)
- **Fresh Disposable Stack:** `i02-3-db-clean` (PostgreSQL `17.12`, API `127.0.0.1:57321`, DB `127.0.0.1:57322`, Studio `127.0.0.1:57323`, Mailpit `127.0.0.1:57324`, Analytics `127.0.0.1:57327`, not linked to `xkpikqcytpfjezzgaxgf`)
- **Pre-Install State:** `0` `public` tables.
- **Bootstrap (`supabase_admin`):** `CREATE EXTENSION IF NOT EXISTS pg_cron;` + `supabase/bootstrap/grant_doctor_media_worker_params.sql` (`A2259F67191B09CD5F1BB5AB958DB19ACF2592AE6E45C7482EC7E174F3EFA980`) → **PASS**.
- **Clean-Install Result:** **46/46 candidate migrations PASSED, 0 FAILED, 0 manual repairs** via deterministic `psql -v ON_ERROR_STOP=1` runner.
- **Post-Install Pristine State:** `consultation_types = 0`, `user_accounts = 0`, `patient_profiles = 0`, `secdef_without_search_path = 0`, `29` `public` tables (all `rowsecurity = t`), `4` internal schemas, `3` active `cron.job` rows.
- **Verification:** `33/33` PASS (`tests/i02-2-disposable-db-verification.php`) + `21/21` PASS (`tests/i02-3-clean-install-verification.php`) = **54/54 fresh PASS**.
