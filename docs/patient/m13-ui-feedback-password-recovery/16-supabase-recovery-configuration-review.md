# M13.2 — Supabase Recovery Configuration Review (`npraiavmlofapoxbvzof`)

## Read-Only Inspection
- `GET https://npraiavmlofapoxbvzof.supabase.co/auth/v1/settings` confirmed `external.email = true`, `disable_signup = false`, `mailer_autoconfirm = false`.
- `SUPABASE_ACCESS_TOKEN` was not present in the local shell environment, so Dashboard-only fields (`SITE_URL`, `uri_allow_list`, SMTP, and HTML email templates) require Dashboard review/approval by the project owner.

## Required Hosted Configuration Changes (Awaiting Owner Approval)
1. **Authentication -> URL Configuration -> Redirect URLs:**
   - Add exact testing callback URL: `http://localhost:8000/auth/callback.php` (do **not** use unrestricted wildcards).
   - Optionally update **Site URL** for testing to `http://localhost:8000` (only if approved; `redirect_to` query parameter works once allowlisted).
2. **Authentication -> Email Templates -> Reset Password:**
   - Replace `{{ .ConfirmationURL }}` with `17-proposed-reset-password-template.html` (`http://localhost:8000/auth/callback.php?token_hash={{ .TokenHash }}&type=recovery`).
   - **Do NOT modify** the **Confirm Signup** email template.
