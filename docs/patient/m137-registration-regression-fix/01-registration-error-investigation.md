# 01 — Registration Error Investigation

## Reported Symptom
Submitting the Patient registration form at `http://localhost:8000/auth/register.php` displayed:
> `"Registration service temporarily unavailable. Please try again later."`

## Code Path Traced
1. `public/auth/register.php` validates CSRF + form fields via `RegistrationService::validate()`, enforces `RegistrationLimiter::checkAndRecord()`, and calls `$registration->signUp($validated)` (line 81).
2. `app/services/registration-service.php` (`signUp()`, line 166) calls `$client->expireStaleRegistrationIntents($normalizedEmail)` before creating a new registration intent.
3. `app/services/supabase-client.php` (`expireStaleRegistrationIntents()`, line 174) calls `$this->provisioningAdminClient()->request(...)`.
4. `app/services/supabase-client.php` (`provisioningAdminClient()`, lines 149–158) checks `$this->patientProvisioningSecret` (loaded from `CLINIC_PATIENT_PROVISIONING_SECRET` in `app/config/supabase.php`). When missing or malformed, it throws `SupabaseException('Patient provisioning secret is missing or malformed.', 503)`.
5. `app/services/registration-service.php` (line 176) catches `SupabaseException` and throws `RegistrationSupabaseException('Unable to initiate registration', 503, $error)`.
6. `public/auth/register.php` (lines 99–107) catches `RegistrationSupabaseException` with HTTP `503` and sets `$error = 'Registration service temporarily unavailable. Please try again later.'` (HTTP `503`).
