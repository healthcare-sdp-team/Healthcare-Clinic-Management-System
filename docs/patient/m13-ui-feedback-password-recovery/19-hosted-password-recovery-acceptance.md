# M13.2 — Hosted Password Recovery Acceptance

- **Status:** **Blocked / Pending Hosted Configuration & Synthetic Account Authorization**.
- **Preconditions Required Before Execution:**
  1. Owner approval to add `http://localhost:8000/auth/callback.php` to `npraiavmlofapoxbvzof` Redirect URLs and apply `17-proposed-reset-password-template.html` to the **Reset Password** email template (leaving **Confirm Signup** untouched).
  2. Owner approval to create one disposable synthetic Patient recovery account (never `PAT006`) and send one fresh recovery email.
- **Note:** The previously exposed recovery token from earlier testing was treated as consumed/unusable and was never reused, logged, or re-tested.
