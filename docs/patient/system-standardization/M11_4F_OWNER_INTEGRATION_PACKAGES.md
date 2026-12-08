# M11.4F Owner Integration Packages

All M11.4F changes remain unstaged in `review/m11-4f-system-defect-corrections` awaiting manual acceptance before staging. Temporary runtime helpers (`__navy-review.php`, `mock-supabase-router.php`) and mock credentials are excluded from production packages.

## 1. Database & Doctor Owners (F-01)
- **Files:** `supabase/bootstrap/grant_doctor_media_worker_params.sql` (new least-privilege `supabase_admin` pre-migration grant); `supabase/migrations/20261127000000_prepare_doctor_media_worker.sql` preserved byte-for-byte (SHA-256 `AAFA43F32CEBE5C1C86FE9A739DF86572DF48C081C41BC5D9903157A1A762CB4`).
- **Required Action:** Decide whether to adopt the `supabase_admin` bootstrap grant for clean installs or separately authorize a historical rewrite of `20261127000000_prepare_doctor_media_worker.sql`. Also reconcile `public.support_status_events` ordering before `20261215000000_patient_support_status_history.sql` on clean installs.
- **Rollback:** `REVOKE SET ON PARAMETER "request.jwt.claim", "request.jwt.claims", "request.jwt.claim.sub", "clinic.media_operation" FROM postgres;` and remove the bootstrap file.

## 2. Shared Auth Owner (F-02)
- **Files:** `app/services/auth-service.php` (`AuthService::clear()`).
- **Review-Only Test:** `tests/m11-4f-auth-clear-regression.php`.
- **Dependencies:** Independent of UI/DB changes; safe to integrate before or alongside Shared UI.
- **Required Tests:** `php tests/m11-4f-auth-clear-regression.php`, `php tests/auth-login-limiter-recovery.php`.
- **Rollback:** Revert `AuthService::clear()` in `app/services/auth-service.php`.

## 3. Administrator & Shared UI Owners (F-03)
- **Files:** No new F-03 CSS delta beyond M11.4D (`2cc7a4f`) + M11.4E (`b6d5efb`, `1b46356`), because populated 6-width Chromium tests measured `0` overflow (`firstOverflow: null`).
- **Required Action:** Confirm against live hosted populated Administrator data after Shared UI + Package A integration.

## 4. Shared UI, Patient, Doctor, Administrator & Receptionist Owners (F-04)
- **Application Order:** Shared UI (`4e5267d` + `b6d5efb`) -> Shared Auth (`F-02`) -> Doctor (`b6a3b05`), Administrator (`2cc7a4f` + `1b46356`), Patient (`9fd3574` + `1b46356`), Receptionist (`d06df9d` 9-file presentation boundary vs `149e5770`).
- **Note:** Patient source remains gated on Shared UI prerequisite integration into `feature/patient`.
