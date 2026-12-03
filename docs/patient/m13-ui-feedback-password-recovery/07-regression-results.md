# M13.8 — Regression Results

Executed on 2026-12-02 (`task-452`):

- **PHP Syntax Lint (`php -l`):** `105/105` files passed (`0` errors).
- **`tests/m13-feedback-and-recovery.php`:** `16/16` passed (XSS escaping, account isolation, deduplication, single-consume PRG flash, email validation, neutral unknown-email handling, 503 handling, untrusted origin rejection, recovery-session isolation, expired token rejection, password policy, global session revocation, rate limiting).
- **`tests/patient-bulk-notifications.php`:** `16/16` passed.
- **`tests/patient-profile-edit.php`:** `12/12` passed.
- **`tests/pat-req-14-inbox-navigation.php`:** `7/7` passed.
- **`tests/pat-profile-cache-security.php`:** `6/6` passed.
- **`tests/patient-registration-mocked.php`:** `28/28` passed (with `CLINIC_PATIENT_AUTH_CALLBACK_ALLOWED_ORIGINS=http://127.0.0.1:8004`).

## Honest Scope Limitations
- Live hosted email delivery, recovery-link click-through via `public/auth/callback.php`, and live browser `PUT /auth/v1/user` reset remain **untested** until Shared Auth Owner approves the 2 shared Auth file changes (`app/services/supabase-client.php` and `public/auth/callback.php`) and a synthetic recovery account is authorized.
- Responsive Playwright widths (`1440px`, `1024px`, `768px`, `390px`, `320px`) for the new `patient-feedback.js` modals/toasts and `forgot-password.php`/`reset-password.php` views were not run in a headless browser in this pass.
