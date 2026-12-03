# M13.2 — Recovery Redirect Root Cause Analysis

## Defect Observed
Clicking the Reset Password link in the received recovery email redirected to:
`http://localhost:3000/#error=access_denied&error_code=otp_expired&error_description=Email+link+is+invalid+or+has+expired`
resulting in `ERR_CONNECTION_REFUSED` in Chrome.

## Verified Root Causes
1. **Incorrect `redirect_to` Parameter Placement in `SupabaseClient::sendPasswordRecoveryEmail()`:**
   - Supabase GoTrue's `POST /auth/v1/recover` reads `redirect_to` from the **URL query string** (`/auth/v1/recover?redirect_to=...`), not the JSON request body. Sending `redirect_to` in the JSON body caused GoTrue to ignore it and fall back to the project's default `SITE_URL` (`http://localhost:3000`).
2. **Hosted Supabase `SITE_URL`, Redirect Allowlist, and Default Email Template:**
   - The testing project (`npraiavmlofapoxbvzof`) defaults to `SITE_URL = http://localhost:3000` and does not automatically allowlist `http://localhost:8000/auth/callback.php`.
   - Supabase's default **Reset Password** email template uses `{{ .ConfirmationURL }}` (calling `/auth/v1/verify?token=...&type=recovery&redirect_to=...`), which consumes the OTP on GET (vulnerable to email security scanners) and redirects errors (`otp_expired`) in the URL fragment to `redirect_to`.
3. **Callback & Error UI Gaps:**
   - `public/auth/callback.php` and `app/views/auth/callback.php` displayed Registration copy during recovery and lacked a dedicated `"Reset Link Invalid or Expired"` error card with `"Request New Link"` / `"Back to Login"` actions.

## Fixes Applied Locally
- Updated `SupabaseClient::sendPasswordRecoveryEmail()` and `PasswordRecoveryService::requestPasswordReset()` to send `redirect_to` as a URL query parameter (`/auth/v1/recover?redirect_to=...`).
- Updated `public/auth/callback.php` and `app/views/auth/callback.php` to support `type=recovery` confirmation copy and `"Reset Link Invalid or Expired"` error actions.
- Updated `public/auth/reset-password.php`, `public/auth/login.php`, and `app/views/auth/login.php` to show `"Password Reset Successful"` modal only after confirmed password update.
