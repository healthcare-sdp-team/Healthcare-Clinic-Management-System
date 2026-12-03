# 07 — Final Registration Regression Fix Report

- **Root Cause:** `CLINIC_PATIENT_PROVISIONING_SECRET` was missing from `.env` and initially omitted from the testing server launcher, and `supabase projects api-keys` masks `sb_secret_...` with `·` (`U+00B7`), triggering `SupabaseClient::provisioningAdminClient()` `503`.
- **Fix Applied:** Restarted `localhost:8000` (`task-959`) with `CLINIC_PATIENT_PROVISIONING_SECRET` populated from the unmasked `service_role` key in `supabase projects api-keys --remote=npraiavmlofapoxbvzof --output json`, and added `REG-27` in `tests/patient-registration-mocked.php`.
- **Live Verification:** `expireStaleRegistrationIntents()` against `npraiavmlofapoxbvzof` returned `EXPIRE_INTENTS=OK`; `register.php` returned `GET=200`, `CSRF_BAD=403`, `INVALID_FORM=422` without repopulating passwords.
- **Next Step:** Resubmit registration at `http://localhost:8000/auth/register.php` in the dedicated Chrome window (`127.0.0.1:9224`) to complete hosted signup, email verification, and login for **M14.0**.
