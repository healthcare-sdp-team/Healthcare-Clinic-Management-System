# 02 — Runtime Configuration Audit

## Environment Variable Status (Testing Process & `.env`)
| Variable | `.env` Status | Previous Launcher (`task-786`) | Fixed Launcher (`task-889`) |
| --- | --- | --- | --- |
| `SUPABASE_URL` | PRESENT | VALID | VALID |
| `SUPABASE_PUBLISHABLE_KEY` | PRESENT | VALID | VALID |
| `SUPABASE_ANON_KEY` | PRESENT | VALID | VALID |
| `CLINIC_PASSWORD_CHANGE_SECRET` | PRESENT | PRESENT (from `.env`) | PRESENT (from `.env`) |
| `SUPABASE_SECRET_KEY` | PRESENT | PRESENT (unused by `supabase.php`) | PRESENT (unused by `supabase.php`) |
| `CLINIC_PATIENT_PROVISIONING_SECRET` | MISSING | **MISSING** | **VALID** (loaded in memory via `supabase projects api-keys --remote=npraiavmlofapoxbvzof`) |
| `CLINIC_PATIENT_AUTH_CALLBACK_URL` | MISSING | VALID (`http://localhost:8000/auth/callback.php`) | VALID (`http://localhost:8000/auth/callback.php`) |
| `CLINIC_PATIENT_AUTH_CALLBACK_ALLOWED_ORIGINS` | MISSING | VALID (`http://localhost:8000`) | VALID (`http://localhost:8000`) |
| `CLINIC_PATIENT_BULK_NOTIFICATION_READ_ENABLED` | MISSING | VALID (`1`) | VALID (`1`) |
| `CLINIC_PATIENT_PROFILE_EDIT_ENABLED` | MISSING | VALID (`1`) | VALID (`1`) |

## Notes
- `.env` on disk was not modified.
- `app/config/supabase.php` intentionally reads `CLINIC_PATIENT_PROVISIONING_SECRET` (not `SUPABASE_SECRET_KEY`) so administrative provisioning access requires explicit runtime configuration.
- No secrets, keys, or tokens are printed or stored in source files or logs.
