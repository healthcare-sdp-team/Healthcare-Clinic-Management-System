# 04 — Implementation and Security Review

## Changes Applied
1. **Runtime Server Launcher (`task-889`):** Restored `CLINIC_PATIENT_PROVISIONING_SECRET` in memory from `supabase projects api-keys --remote=npraiavmlofapoxbvzof --output json` (`type -eq "secret"`) alongside `SUPABASE_URL`, `SUPABASE_PUBLISHABLE_KEY`, `SUPABASE_ANON_KEY`, `CLINIC_PATIENT_AUTH_CALLBACK_URL`, `CLINIC_PATIENT_AUTH_CALLBACK_ALLOWED_ORIGINS`, `CLINIC_PATIENT_BULK_NOTIFICATION_READ_ENABLED`, and `CLINIC_PATIENT_PROFILE_EDIT_ENABLED`.
2. **Targeted Regression Test (`tests/patient-registration-mocked.php`):** Added `REG-27` verifying that missing `CLINIC_PATIENT_PROVISIONING_SECRET` causes `SupabaseClient` + `RegistrationService::signUp()` to fail safely with `RegistrationSupabaseException` (HTTP `503`) without leaking secret formats or values.

## Security Review
- `.env` on disk was preserved unchanged; no secrets were written to source files or logs.
- Enumeration-safe duplicate/validation behavior, CSRF validation (`403`), rate limiting (`429`), registration intent binding, atomic provisioning, and non-repopulation of password fields remain intact.
- No shared Auth or other-role runtime files were modified.
