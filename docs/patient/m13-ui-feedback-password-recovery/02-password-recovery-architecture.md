# M13.2 — Password Recovery Architecture

- **Routes:**
  - `public/auth/forgot-password.php` + `app/views/auth/forgot-password.php`
  - `public/auth/reset-password.php` + `app/views/auth/reset-password.php`
  - `public/auth/callback.php` (shared — pending Shared Auth Owner approval to accept `type=recovery`)
- **Service:** `app/services/password-recovery-service.php` (`PasswordRecoveryService`)
- **Security Controls:**
  - Uses Supabase Auth `/auth/v1/recover`, `/auth/v1/verify` (`type: 'recovery'`), `/auth/v1/user` (`PUT`), and `/auth/v1/logout?scope=global`.
  - Neutral responses on unknown emails (400/404/422 treated identically to success).
  - CSRF token verification on all POST forms; 60s resend cooldown via `RegistrationLimiter`.
  - Trusted callback origin allowlist via `RegistrationService::validateTrustedCallbackUrl()`.
  - Recovery session stored in `$_SESSION['password_recovery']` with 900s TTL; never populates `$_SESSION['auth']`.
  - Passwords must be 12+ characters and <= 72 UTF-8 bytes; never stored or logged.
