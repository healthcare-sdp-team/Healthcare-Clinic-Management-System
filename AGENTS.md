# Patient Module

These instructions apply to Patient Module work on `feature/patient`, including `public/patient/**`, `app/services/patient-service.php`, `public/assets/css/patient.css`, and approved Patient SQL migrations under `supabase/migrations/`. Preserve existing team instructions and working changes. Changes to shared components, shared authentication, or other roles require explicit approval.

## Development workflow

1. Complete the approved Patient UI pages first. Test navigation and desktop, tablet, and mobile layouts.
2. Validate and commit each approved UI milestone before moving on. Compare UI requirements with the deployed database, then integrate the backend page by page.
3. Finish with functional, database, security, and regression testing. Use isolated test data for writes and distinguish mocked checks from live results.

Development previews must be off by default, isolated from live records, and clearly labelled. Require an authenticated patient, an explicit development flag, and a local loopback GET to the PHP development server. Preview actions must never write to Supabase.

## Database and security

- The approved inspection target is `healthcare-development` (`xkpikqcytpfjezzgaxgf`). Use the authenticated `npx.cmd supabase@3.4.0` CLI with `db query --read-only --remote=xkpikqcytpfjezzgaxgf` for catalog and ledger queries. Verify the target before querying. Inspect deployed tables, columns, keys, constraints, indexes, triggers, RPCs, grants, RLS policies, and migration history relevant to the task.
- Preserve server-side patient identity and appointment ownership, public doctor eligibility, RLS, and least-privilege grants. Reuse approved functions and validation, including booking conflict and reschedule expiry checks. Keep credentials and patient data out of source, command output, and reports. Never use elevated database credentials in application code.
- Prepare and validate version-controlled migrations through the CLI. Review deployed definitions, migration versions, shared dependencies, impact, and recovery before requesting explicit approval for each remote write, migration application, or ledger repair. Execute approved changes through the CLI. Obtain separate approval for destructive operations. Never disable RLS or reset a shared database.
- Preserve the untracked `20261128000000_resolve_patient_appointment_doctor_codes.sql` until its deployed definition and ledger are reconciled with team approval. Do not replay it based on local file presence alone.

## Git and validation

- Verify branch, status, and synchronization at the start. After each milestone, run PHP syntax validation on changed PHP files and `git diff --check`. Review the complete diff and report changed files, test results, and browser verification steps.
- Wait for manual browser verification and approval before staging. Stage only named, authorized files, review the staged diff, commit with a meaningful message, and push to `origin/feature/patient`. Verify synchronization afterward. Never use `git add .` or `git add -A`, force-push, merge into main, or alter other branches without authorization.
