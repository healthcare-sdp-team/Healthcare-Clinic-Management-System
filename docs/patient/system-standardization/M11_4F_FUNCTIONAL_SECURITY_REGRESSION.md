# M11.4F Functional and Security Regression

## Evidence Classification

1. **Disposable PostgreSQL 17.12 Database + RLS:**
   - 37/44 migrations applied cleanly with `supabase_admin` `GRANT SET ON PARAMETER` bootstrap; `doctor_media_private` worker security regression passed (RLS enabled, `authenticated`/`anon` denied `EXECUTE`, `42501` on invalid actor/session and foreign doctor, zero JWT claim leakage, rollback clean).
2. **PHP Auth & Guard Tests (Loopback Mock):**
   - `tests/m11-4f-auth-clear-regression.php`: 29/29 passed (no-session clear, active clear, repeated clear, 4-role login/logout, CSRF, wrong-role 403, inactive/revoked/expired 401, first-login redirect, zero `session_destroy()` warnings).
   - `tests/auth-login-limiter-recovery.php`: 16/16 passed.
3. **Shared Foundation & Patient Suites (Loopback Mock):**
   - `tests/m11-shared-foundation.php`: 31/31 passed.
   - `tests/doctor-media-validation.php`: passed.
   - `tests/patient-services-directory-mocked.php`: 22/22 passed.
   - `tests/patient-reschedule-and-filters-mocked.php`: 32/32 passed.
   - `tests/patient-preferences-mocked.php`: 52/52 passed.
   - `tests/patient-read-bundles-mocked.php`: 19/19 passed.
   - `tests/patient-dirty-forms.cjs`: passed.
4. **Headless Chromium Suites (Loopback Mock):**
   - `patient-profile-regression.cjs --browser`: 26/26 mock HTTP + 16/16 Patient HTTP smoke + 8 Chromium checks passed.
   - `patient-profile-regression.cjs --navy-review --browser`: 7 route guards, 9 PDF assertions, 12 Receptionist routes, 24 responsive checks, 4 sidebar accessibility checks, 12 token propagation runs, 2 Doctor profile script checks, 2 logout open/cancel checks, Patient computed-style parity passed.
5. **Hosted Read-Only (`xkpikqcytpfjezzgaxgf`):**
   - Confirmed 27 migrations through `20261217000007` (no hosted writes performed).
