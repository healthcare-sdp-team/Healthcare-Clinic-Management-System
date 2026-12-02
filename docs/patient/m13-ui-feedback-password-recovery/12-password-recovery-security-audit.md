# M13.1 — Password Recovery Security Audit

Audited `app/services/password-recovery-service.php`, `public/auth/forgot-password.php`, `public/auth/reset-password.php`, `public/auth/callback.php`, and `app/services/supabase-client.php`:

1. **Neutral Responses:** `requestPasswordReset()` suppresses 400/404/422 responses and always flashes the identical neutral message.
2. **Server-Side Rate Limiting:** `forgot-password.php` enforces a 60s file-backed cooldown via `RegistrationLimiter::checkAndRecordResend($clientIp, 'reset:' . $normalizedEmail, 60)` (not cookie-dependent).
3. **CSRF & Origin Validation:** All POST handlers call `AuthService::verifyCsrf()`; `getCallbackUrl()` validates against `CLINIC_PATIENT_AUTH_CALLBACK_ALLOWED_ORIGINS`.
4. **GET Non-Consumption & No Token Logging:** `callback.php` stores `token_hash` in `$_SESSION['pending_email_verification']` on GET and redirects to `?confirm=1`; verification occurs only on CSRF-protected POST.
5. **Recovery-Session Isolation & Fixation Protection:** `callback.php` calls `session_regenerate_id(true)` and stores only `$_SESSION['password_recovery']` (900s TTL); `$_SESSION['auth']` is never set, so `requireAccount()` rejects recovery sessions from all portal pages.
6. **Password Policy & Global Revocation:** `validateNewPassword()` enforces `>= 12` chars and `<= 72` UTF-8 bytes; `resetPassword()` calls `PUT /auth/v1/user` before `POST /auth/v1/logout?scope=global`, and `reset-password.php` clears `$_SESSION['password_recovery']` before redirecting to `/auth/login.php`.
7. **Other Roles Preserved:** Doctor, Admin, and Receptionist authentication paths and signup/recovery flows in `callback.php` are untouched.
