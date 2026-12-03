# M13.2 — Supabase Recovery Configuration Review (`npraiavmlofapoxbvzof`)

## Confirmed Hosted Configuration (2026-12-02)

The project owner completed and confirmed the following six hosted configuration actions on `npraiavmlofapoxbvzof`:

1. Reset Password email subject updated.
2. Professional blue-header Healthcare Clinic Reset Password HTML template applied (with Reset Password button, Security Notice, fallback URL, and Healthcare Clinic Team footer).
   - **Reconciliation Note:** The applied Dashboard template differs visually from the earlier draft `17-proposed-reset-password-template.html`, while using the exact approved callback URL contract: `http://localhost:8000/auth/callback.php?token_hash={{ .TokenHash }}&amp;type=recovery`.
3. Email preview checked.
4. Template changes saved.
5. `http://localhost:8000/auth/callback.php` added to Supabase **Redirect URLs** (no wildcards; existing Site URL and existing Redirect URLs preserved).
6. Existing **Confirm Signup** email template preserved unchanged.
