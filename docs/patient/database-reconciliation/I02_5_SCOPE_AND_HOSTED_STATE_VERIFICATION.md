# I02.5 Scope and Hosted State Verification

- **Active `feature/patient` Worktree:** Clean (`cadfc36`, zero changes).
- **Isolated `review/i02-2-database-reconciliation` Worktree:**
  - `git diff --name-only -- supabase/migrations/` is empty (`44/44` historical migrations unchanged).
  - Zero modifications to Patient, Doctor, Admin, Receptionist, Shared UI, or Auth application source.
  - `git diff --check`: passed with zero errors.
- **Hosted State (`xkpikqcytpfjezzgaxgf`, read-only):**
  - `ledger_count = 27`, `active_cron_jobs = 3`, `user_accounts = 9`, `consultation_types = 0` (zero schema/ledger/permission/account changes by this work; `appointments = 16`, `support_submissions = 4`, `support_messages = 2` reflect separate team/user activity).
