# I02.2 Scope and Diff Verification

- **Active `feature/patient` Worktree:** Clean (`cadfc36`, zero changes).
- **Isolated `review/i02-2-database-reconciliation` Worktree:**
  - Modified: `supabase/config.jsonc` (disposable ports `56321`–`56329`, `project_id: i02-2-db-iso`, `migrations.enabled: false`).
  - Untracked: `supabase/bootstrap/grant_doctor_media_worker_params.sql`, `supabase/reconciliation/migrations/` (staged chain + `20261214000002_canonical_support_foundation.sql`), `tests/i02-2-disposable-db-verification.php`, `docs/patient/database-reconciliation/*.md`.
- **Preserved Untouched:** All 44 files in `supabase/migrations/`, all Patient/Doctor/Admin/Receptionist application source, shared UI, and shared auth.
- **`git diff --check`:** Passed with zero whitespace errors.
