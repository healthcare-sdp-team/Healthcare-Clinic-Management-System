# 06 — Hosted Registration Acceptance Status

## Status
- **Runtime Configuration Restored:** `CLINIC_PATIENT_PROVISIONING_SECRET` is now `VALID` in the running `localhost:8000` server (`task-889`), and non-mutating live probes confirmed `GET /auth/register.php -> 200`, `POST invalid CSRF -> 403`, and `POST invalid form -> 422` (preserving non-sensitive fields and never repopulating passwords).
- **Live End-to-End Signup & Email Verification:** **PENDING USER ACTION** — no new synthetic registration email was sent autonomously, per policy ("Before sending another email or creating a new account, reconcile the failed registration attempt through read-only inspection...").
- **Read-Only Database Reconciliation:** `npraiavmlofapoxbvzof` remains at `9` `auth.users` and `1` `consumed` row in `patient_registration_intents`; zero orphan accounts or intents exist from the earlier `503` attempt.

## Ready for Hosted Verification
The user may now resubmit the registration form at `http://localhost:8000/auth/register.php` in the dedicated Chrome window (`127.0.0.1:9224`) to complete hosted signup, email verification, and login for M14.0.
