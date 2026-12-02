# M13.1 — Browser Acceptance Results

- **Runtime:** `task-479` (`php -S localhost:8000`) pointed in-memory to `npraiavmlofapoxbvzof` with `CLINIC_PATIENT_PROFILE_EDIT_ENABLED=1` and `CLINIC_PATIENT_BULK_NOTIFICATION_READ_ENABLED=1`.
- **Automated Headless Chrome CDP (`verify-m13-ui-cdp.mjs`):** `21/21` passed:
  - `/auth/login.php`, `/auth/forgot-password.php`, `/auth/register.php` at `1440px`, `1024px`, `768px`, `390px`, `320px`: zero horizontal overflow, zero JS runtime exceptions, zero HTTP >= 400 errors.
  - Live HTTP checks: `/auth/login.php` (`200`, `129 ms`), `/auth/forgot-password.php` (`200`, `16 ms`), `/auth/register.php` (`200`, `19 ms`), `/assets/css/patient-feedback.css` (`200`, `10 ms`), `/assets/js/patient-feedback.js` (`200`, `14 ms`), `/auth/callback.php?type=recovery&token_hash=short` (`400`).
- **Interactive `PAT006` Browser Acceptance (10 Portal Pages):** **Blocked / Unexecuted** in automated headless Chrome because `PAT006`'s password was not reset, captured, or stored, and the user's running Chrome did not have remote debugging enabled (`chrome://inspect/#remote-debugging`). Backend RPC/RLS acceptance for all 10 pages on `npraiavmlofapoxbvzof` was previously verified via rollback-safe `PAT006` SQL/RPC execution.
