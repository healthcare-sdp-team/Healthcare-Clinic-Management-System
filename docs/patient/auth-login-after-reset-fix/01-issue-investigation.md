# 01 — Issue Investigation (`patient01@example.com`)

## Reported Symptom
On `http://localhost:8000/auth/login.php`, signing in with `patient01@example.com` after completing Forgot Password / Reset Password displayed:
> `"Unable to sign in. Check your details or try again later."`

## Evidence Collected (Read-Only)
1. **Supabase Auth (`npraiavmlofapoxbvzof`):** Queried all `10` users in `auth.users`. **`patient01@example.com` does not exist** in `auth.users` or `public.user_accounts`.
2. **Server Log (`task-959.log`):**
   - `23:27:08`: `POST /auth/forgot-password.php` -> `303`
   - `23:27:35`: `POST /auth/callback.php` -> `303`
   - `23:28:05`: `POST /auth/reset-password.php` -> `303`
   - `23:28:17`: `POST /auth/login.php` -> `200` (failed login)
3. **Auth User `updated_at` Correlation:** `<protected-patient-1@example.com>` (`PAT006`, UID `<protected-patient-1-uid>`) has `updated_at = 2026-12-02T17:58:05.115051Z` (`23:28:05` IST), proving the `23:28:05` password reset genuinely updated `<protected-patient-1@example.com>` in Supabase Auth.
4. **`var/login-limit/` Forensic Check:** `sha256("patient01@example.com")` (`2b047dbc5d...`) has `{"until": 1796235197}` (`23:43:17` IST), confirming 5 failed login attempts triggered `LoginLimiter`'s 15-minute lockout at `23:28:17`.
