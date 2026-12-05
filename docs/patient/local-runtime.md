# Patient local runtime

Use the existing disposable `clinic-patient-012-iso` stack for Patient development. Its API is on `http://127.0.0.1:55321`, PostgreSQL is on port `55322`, and Mailpit is on `http://127.0.0.1:55324`. Verify the stack and migration ledger before running local writes. The original local stack uses different ports.

Run PHP 8.2 with cURL, mbstring, JSON, OpenSSL, and session support. From the project directory, run `C:\xampp\php\php.exe -S 127.0.0.1:19091 -t public` with these process settings:

| Setting | Local value |
|---|---|
| `SUPABASE_URL` | `http://127.0.0.1:55321` |
| `SUPABASE_PUBLISHABLE_KEY` or `SUPABASE_ANON_KEY` | The corresponding public key from the isolated stack |
| `CLINIC_PATIENT_PROVISIONING_SECRET` | The isolated server-only provisioning credential. Required for local signup. |
| `CLINIC_PATIENT_AUTH_CALLBACK_URL` | `http://127.0.0.1:19091/auth/callback.php` |
| `CLINIC_PATIENT_AUTH_CALLBACK_ALLOWED_ORIGINS` | `http://127.0.0.1:19091` |

Process settings take precedence over the ignored `.env`. Use one public key format and clear stale overrides. Keep actual credentials in process settings or the ignored local configuration. The checked-in `.env.example` contains placeholders. For authorized local testing, set `CLINIC_PATIENT_PROFILE_EDIT_ENABLED=1` and `CLINIC_PATIENT_BULK_NOTIFICATION_READ_ENABLED=1` in the PHP process environment.

Set the isolated Auth site URL to `http://127.0.0.1:19091`, allow the exact callback URL, and enable email confirmation. The isolated signup template should link to the PHP callback with a signup token hash. Use Mailpit and synthetic accounts, then confirm through the callback form before signing in. Use `127.0.0.1` consistently. PHP's session cookie is HTTP-only and SameSite=Lax, and uses the Secure attribute over HTTPS.

Check the local Auth health endpoint before troubleshooting a Patient page. Patient read failures use page feedback where the session has already been verified. An outage during session verification follows the shared login redirect. Patient logs use operation labels so diagnostic output can be reviewed without collecting request bodies or authentication material.
