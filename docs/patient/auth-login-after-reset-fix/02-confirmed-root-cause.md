# 02 — Confirmed Root Cause

## Primary Root Cause
1. **`patient01@example.com` does not exist** in `npraiavmlofapoxbvzof` (`auth.users` or `public.user_accounts`).
2. Because Forgot Password is enumeration-safe, submitting an unknown email shows the same neutral confirmation message. Meanwhile, the password reset completed at `23:28:05` IST updated `<protected-patient-1@example.com>` (`PAT006`), **not** `patient01@example.com`.
3. Signing in with `patient01@example.com` failed `POST /auth/v1/token?grant_type=password` and after 5 attempts hit `LoginLimiter` (`var/login-limit/2b047dbc5d...`, locked for 900s until `23:43:17` IST).

## Secondary Code Gap Identified (Shared Auth Scope)
`PasswordRecoveryService` + `public/auth/reset-password.php` do not clear `LoginLimiter` after a confirmed password reset. If an existing user hits 5 failed logins before resetting their password, `LoginLimiter::attempt()` continues throwing `AuthDenied()` for 15 minutes even after a successful reset. Because `app/services/login-limiter.php` is shared Auth code (`1693319`), the proposed diff is presented for approval before editing.
