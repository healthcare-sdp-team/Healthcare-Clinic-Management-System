# I02.5 DB08 Admin Portal Foundation

- **Candidate File:** `supabase/reconciliation/migrations/20261214000003_admin_portal_foundation.sql`
- **SHA-256:** `5AE08EAC64157189C78C6DE1C1B00FE43CF51045426FF52BC2A569D2AC96F259` (`57,598` bytes)
- **Provenance:** Schema-only read-only export from `healthcare-development` (`xkpikqcytpfjezzgaxgf`), with approved Admin/Database owner fix replacing `v_fields || '...'` with `pg_catalog.array_append(v_fields, '...')` in `admin_update_profile` and `admin_profile_record_credential_change`.
- **Recovered Objects:**
  - `public.admin_clinic_assignments` (4 columns, PK/FKs, 2 indexes, RLS enabled, grants revoked)
  - `public.account_management_events` (7 columns, PK/FKs, CHECK constraints, 1 index, RLS enabled, append-only trigger `account_events_no_change`)
  - `doctor_internal.{account_events_immutable, role_label, report_validate}`
  - All `18` `public.admin_*` / `mark_admin_notifications_read` RPCs (`postgres` owner, `SECURITY DEFINER`, `SET search_path TO ''`, `authenticated`-only EXECUTE).
