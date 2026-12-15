# M11.4F F-01 Clean-Install Remediation

## Implemented Remediation (Preserving Historical Migration Checksum)

- **File:** `supabase/bootstrap/grant_doctor_media_worker_params.sql`
- **Action:** Executes four least-privilege `GRANT SET ON PARAMETER` statements as `supabase_admin` prior to `20261127000000_prepare_doctor_media_worker.sql`:
  - `GRANT SET ON PARAMETER "request.jwt.claim" TO postgres;`
  - `GRANT SET ON PARAMETER "request.jwt.claims" TO postgres;`
  - `GRANT SET ON PARAMETER "request.jwt.claim.sub" TO postgres;`
  - `GRANT SET ON PARAMETER "clinic.media_operation" TO postgres;`
- **Historical Migration Preserved:** `supabase/migrations/20261127000000_prepare_doctor_media_worker.sql` remains unmodified (SHA-256 `AAFA43F32CEBE5C1C86FE9A739DF86572DF48C081C41BC5D9903157A1A762CB4`).
- **Security Impact:** Grants zero superuser privileges, zero `authenticated` GUC privileges, and preserves function-level claim reset/restoration and `search_path = ''`.

## Alternative Historical Rewrite Option (Requires Separate Explicit DB + Doctor Owner Approval)

If the Database and Doctor owners later prefer a self-contained clean install without a `supabase_admin` bootstrap step, replace the function-level `SET "request.jwt.claim*"` / `SET "clinic.media_operation"` clauses on lines 93, 163, 183, 197, and 261 of `20261127000000_prepare_doctor_media_worker.sql` with in-body `perform set_config(..., '', true)` (saving/restoring prior values). That rewrite is **not** applied here because modifying a deployed historical migration requires separate explicit checksum/ledger approval.
