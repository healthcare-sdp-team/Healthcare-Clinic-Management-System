# I02.3 Migration Execution Log

Uninterrupted execution against `supabase_db_i02-3-db-clean` (`127.0.0.1:57322`, pre-install `public` tables: `0`):

- Bootstrap: `CREATE EXTENSION IF NOT EXISTS pg_cron;` (`PASS`), `grant_doctor_media_worker_params.sql` (`PASS`).
- `20261124000000`–`20261127000006` (16 files): all `PASS` (`134ms`–`324ms` each).
- `20261128000000`–`20261204000000` (8 files): all `PASS` (`122ms`–`178ms` each).
- `20261205000000`–`20261214000001` (13 files): all `PASS` (`125ms`–`195ms` each).
- `20261214000002_canonical_support_foundation.sql`: `PASS` (`185ms`).
- `20261215000000`–`20261217000003` (5 files): all `PASS` (`125ms`–`141ms` each).
- `20261217000005`–`20261217000007` (3 files): all `PASS` (`125ms`, `145ms`, `219ms`).
- **Total:** `46 passed, 0 failed, 0 manual repairs`.
