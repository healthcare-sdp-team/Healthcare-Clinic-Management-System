# I02.5 Fresh Install Execution Log

Uninterrupted execution on `supabase_db_i02-5-db-final` (`127.0.0.1:58322`, pre-install `public` tables: `0`):

- Bootstrap (`supabase_admin`): `CREATE EXTENSION IF NOT EXISTS pg_cron;` + `grant_doctor_media_worker_params.sql` → **PASS**.
- `20261124000000`–`20261214000001` (37 files): **37/37 PASS** (`164ms`–`337ms`).
- `20261214000002_canonical_support_foundation.sql`: **PASS** (`269ms`).
- `20261214000003_admin_portal_foundation.sql`: **PASS** (`255ms`).
- `20261215000000`–`20261217000007` (8 files): **8/8 PASS** (`180ms`–`337ms`).
- **Total:** **47 passed, 0 failed, 0 manual repairs**.
