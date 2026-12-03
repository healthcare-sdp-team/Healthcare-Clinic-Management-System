# 10 — Deployment and Runtime Preflight Guide

## Verified Runtime Prerequisites
- **PHP Version:** `PHP 8.2.12` (verified)
- **Required PHP Extensions:** `curl`, `mbstring`, `json`, `openssl`, `session` (all verified loaded)

## Process Environment Variables (Do Not Commit Secrets)
Under the current configuration loader (`app/config/supabase.php` and `PatientService`), feature flags and runtime secrets must be supplied via the process environment (committed defaults remain disabled):
- `SUPABASE_URL`: Target project URL (`https://npraiavmlofapoxbvzof.supabase.co` for testing)
- `SUPABASE_PUBLISHABLE_KEY` / `SUPABASE_ANON_KEY`
- `CLINIC_PATIENT_PROVISIONING_SECRET`: Unmasked `service_role` JWT or `sb_secret_...` key (**note:** `supabase projects api-keys` masks `sb_secret_` with `U+00B7`; use unmasked `service_role` JWT or dashboard secret)
- `CLINIC_PATIENT_AUTH_CALLBACK_URL`: e.g. `http://localhost:8000/auth/callback.php` (localhost-only for testing; update for production domain)
- `CLINIC_PATIENT_AUTH_CALLBACK_ALLOWED_ORIGINS`: e.g. `http://localhost:8000`
- `CLINIC_PATIENT_BULK_NOTIFICATION_READ_ENABLED=1` (testing activation via process env; defaults off when unset)
- `CLINIC_PATIENT_PROFILE_EDIT_ENABLED=1` (testing activation via process env; defaults off when unset)

## Safe Deployment Preflight Checklist
1. Confirm `php -v` >= 8.2 and `curl`, `mbstring`, `openssl`, `json`, `session` are enabled.
2. Confirm `CLINIC_PATIENT_PROVISIONING_SECRET` is unmasked (no `·` characters) before enabling registration.
3. Replace `localhost:8000` callback URLs/origins and Supabase Email Templates with production HTTPS origins.
4. Review `public/layout-showcase.php`, `public/ui-showcase.php`, `public/doctor/debug-upload.php`, and missing `public/index.php`.
5. Resolve team-owned `20261127000000_prepare_doctor_media_worker.sql` managed-Storage compatibility before clean migrations.
