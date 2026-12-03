# 14 — `ERR-01` .. `ERR-20` Resolution Matrix

| ID | Finding | Status | Evidence / Resolution |
| --- | --- | --- | --- |
| `ERR-01` | Sensitive `.env` included in submission ZIP | Pending Final Git/ZIP Gate | Excluded `.env` and all credential/runtime files in final submission ZIP build; closes upon final archive verification |
| `ERR-02` | Registration configuration incomplete | Resolved (Local/Staging) / Pending Team Production Env | `CLINIC_PATIENT_PROVISIONING_SECRET` & callback allowlist documented and verified (`patient-registration-mocked.php` `29/29`, hosted `<protected-patient-2@example.com>`); production env/templates remain team-owned |
| `ERR-03` | Login limiter clear result ignored | Resolved | `LoginLimiter::clear()` boolean return checked with safe `error_log` diagnostics without falsely failing confirmed password updates (`login-limiter.php`, `password-recovery-service.php`) |
| `ERR-04` | Missing explicit Patient scope for recovery limiter clearing | Resolved | Restricted strictly to verified Patient recovery email + UID binding (`auth-login-limiter-recovery.php` `12/12`, `AUTH-LIMITER-02`, `06`, `07`) |
| `ERR-05` | Session revocation failure handling | Resolved | Best-effort global session revocation verified independently of password update (`M13-REC-11`) |
| `ERR-06` | Incorrect feature flag values | Resolved | Committed defaults keep `CLINIC_PATIENT_BULK_NOTIFICATION_READ_ENABLED` and `CLINIC_PATIENT_PROFILE_EDIT_ENABLED` disabled until explicitly enabled in environment |
| `ERR-07` | Environment feature flags not loaded correctly | Resolved | Process-env loading verified in `patient-bulk-notifications.php` (`16/16`) and `patient-profile-edit.php` (`12/12`) |
| `ERR-08` | PHP extension deployment requirements | Resolved (Documented) | Required PHP extensions (`curl`, `openssl`, `mbstring`, `json`) documented in `10-deployment-and-runtime-guide.md` and verified in local PHP runtime |
| `ERR-09` | Canonical Doctor migration compatibility | Unresolved (Team-Owned) | Team-owned Doctor migration `20261127000000_prepare_doctor_media_worker.sql` managed-Storage compatibility remains outside Patient scope |
| `ERR-10` | Disposable account cleanup | Resolved | V4 cleanup committed on `npraiavmlofapoxbvzof` (fixing `doctor_profiles.reviewed_by` `SQLSTATE 42703`); SQL CSV (`7/7` counts passed) and Auth Admin API (`TOTAL_AUTH_USERS=9`, `<disposable-recovery-uid>` `404`, both protected accounts intact) verified |
| `ERR-11` | Actual performance verification | Mitigated / Accepted | Measured hosted performance (`Dashboard` `1876 ms` cold / `1485 ms` warm, `My Appointments` `1651 ms` / `1604 ms`, `My Profile` `1472 ms` / `1442 ms`, `Appointment Details` `2432 ms` / `2229 ms`, `PJAX` `1.3 ms` feedback / `1913 ms` interactive, `Complete Sign In` `5058 ms`); unmet strict `< 1500 ms` / `< 500 ms` targets accepted for coursework submission |
| `ERR-12` | Ten-page responsive visual acceptance | Resolved | `70/70` checks passed across 10 Patient pages x 7 viewports (`0` overflow, `0` broken images, `0` console/HTTP errors); `.dashboard-brand` contrast fixed |
| `ERR-13` | Regression test coverage gaps | Resolved | `177/177` assertions passed across all 10 regression suites (`auth-shared-optimization-mocked.php` `17/17`, `auth-login-limiter-recovery.php` `12/12`, `m14-m15-ui-and-perf.php` `18/18`, etc.) |
| `ERR-14` | Documentation inconsistencies | Resolved | Reconciled M13, M14, M16-M17 completion docs, `PAT-REQ-01..24`, and `ERR-01..20` against final verified evidence |
| `ERR-15` | Uncommitted changes | Pending Final Git/ZIP Gate | Staging and pushing 5 approved commits on `feature/patient`; closes upon verified `LOCAL_HEAD == REMOTE_HEAD` |
| `ERR-16` | Runtime and temporary artifacts | Pending Final Git/ZIP Gate | Excluded runtime limiter files, `.env`, `.git`, caches, and logs from Git commits and submission ZIP; closes upon archive verification |
| `ERR-17` | Receptionist placeholder | Unresolved (Team-Owned) | `public/receptionist/` placeholder remains team-owned outside Patient scope |
| `ERR-18` | Doctor settings placeholder | Unresolved (Team-Owned) | `public/doctor/` settings placeholder remains team-owned outside Patient scope |
| `ERR-19` | Missing root `public/index.php` entrypoint | Unresolved (Team-Owned) | Root `public/index.php` entrypoint remains team-owned outside Patient scope |
| `ERR-20` | Showcase and non-production helper scripts | Unresolved (Team-Owned) | `public/layout-showcase.php`, `public/ui-showcase.php`, and `public/doctor/debug-upload.php` remain team-owned outside Patient scope |
