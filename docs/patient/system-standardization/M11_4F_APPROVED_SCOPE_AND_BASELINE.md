# M11.4F Approved Scope and Baseline

- **Review Branch:** `review/m11-4f-system-defect-corrections`
- **Review Worktree:** `C:/Desktop/SDP/Healthcare-Clinic-Management-System-Full-2026-12-02/m11-4f-system-defect-corrections`
- **Baseline Commit:** `92a04562750176dbf06abf66b97ee850ecdbe980` (accepted M11.4E closure)
- **Canonical Theme (`public/assets/css/theme.css`):** Frozen, SHA-256 `FBBCA05C57EA606C837EEDCEAA36553F33CE2544E7498F26F073F024F797CE74` (`#2563EB` primary, `#0F172A` sidebar)

## Approved Packages

1. **F-01 (Doctor + Database Owners):** Clean-install migration remediation for `20261127000000_prepare_doctor_media_worker.sql`.
2. **F-02 (Shared Auth Owner):** Idempotent `AuthService::clear()` correction in `app/services/auth-service.php`.
3. **F-03 (Administrator + Shared UI Owners):** Responsive layout investigation and correction for historical 390px/768px overflow.
4. **F-04 (Applicable Role Owners):** Integrated runtime regression across Patient, Doctor, Administrator, and Receptionist.

## Rollback Strategy

Each package is isolated in `review/m11-4f-system-defect-corrections` and remains unstaged pending M11.4F manual acceptance. Reverting any package affects only its named files (`supabase/bootstrap/grant_doctor_media_worker_params.sql`, `app/services/auth-service.php`, `tests/m11-4f-auth-clear-regression.php`, and M11.4F docs).
