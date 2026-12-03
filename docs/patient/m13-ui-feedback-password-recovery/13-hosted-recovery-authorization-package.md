# M13.1 — Hosted Recovery Authorization Package

- **Target Project:** `npraiavmlofapoxbvzof` (`healthcare-patient-testing`).
- **Pre-Conditions:**
  1. Do **NOT** use `PAT006` (`3f1fd56f-7209-4e7f-ad1a-e9c731c1417c`) for password reset testing.
  2. Do **NOT** overwrite the existing **Confirm Signup** email template.
  3. Verify Supabase Auth **Reset Password** email template links to `{{ .SiteURL }}/auth/callback.php?token_hash={{ .TokenHash }}&type=recovery` (or Redirect URL includes `http://localhost:8000/auth/callback.php`).
- **Requested Bounded Authorization:**
  - Authorize creating one disposable synthetic Patient recovery account (`recovery-test-<id>@example.test`) on `npraiavmlofapoxbvzof`.
  - Authorize sending one recovery email via `/auth/forgot-password.php`, verifying via `/auth/callback.php?type=recovery`, resetting password on `/auth/reset-password.php`, signing in with the new password, and deleting the synthetic test account afterward.
