# 03 — Confirmed Root Cause

## Confirmed Root Cause

1. When restarting the redacted `localhost:8000` PHP testing server (`task-786`), `CLINIC_PATIENT_PROVISIONING_SECRET` was omitted completely, and `.env` on disk does not set `CLINIC_PATIENT_PROVISIONING_SECRET`.
2. In the first launcher fix (`task-889`), `CLINIC_PATIENT_PROVISIONING_SECRET` was populated from `supabase projects api-keys --remote=npraiavmlofapoxbvzof --output json` using `type -eq "secret"`. However, Supabase CLI masks `sb_secret_...` values with UTF-8 middle-dot characters (`U+00B7`, `c2b7`), causing `preg_match('/\Asb_secret_[A-Za-z0-9_-]+\z/', $key)` in `SupabaseClient::provisioningAdminClient()` to fail with `503 | Patient provisioning secret is missing or malformed.`
3. Selecting the unmasked `service_role` key (`name -eq "service_role"`, 219-char JWT) from `supabase projects api-keys` satisfies `SupabaseClient::jwtRole($key) === 'service_role'`, and live probe `expireStaleRegistrationIntents()` succeeded (`EXPIRE_INTENTS=OK`).

## Read-Only Supabase State (`npraiavmlofapoxbvzof`)

- `auth.settings`: `disable_signup=false`, `mailer_autoconfirm=false`.
- `auth.users`: `9` (unchanged: `8` baseline + `1` disposable M13 recovery account `<disposable-recovery-uid>`). No orphan Auth user was created.
- `patient_registration_intents`: `1` historical `consumed` row. No orphan `initiated` or `bound` intent was created.
