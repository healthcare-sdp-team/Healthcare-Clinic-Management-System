# M13.7 — Security Verification

- **Account Enumeration Prevention:** `PasswordRecoveryService::requestPasswordReset()` treats Supabase 400/404/422 responses identically to 200 and always displays the neutral notice.
- **Recovery-Session Isolation:** `verifyRecoveryToken()` returns `$_SESSION['password_recovery']` (with 900s TTL) and never writes `$_SESSION['auth']`; `reset-password.php` rejects missing/expired recovery sessions before rendering.
- **CSRF & Rate Limiting:** All POST routes call `AuthService::verifyCsrf()`; `forgot-password.php` enforces a 60s cooldown via `RegistrationLimiter`.
- **Callback & Open-Redirect Safety:** `PasswordRecoveryService::getCallbackUrl()` delegates to `RegistrationService::validateTrustedCallbackUrl()`, rejecting untrusted origins, query strings, and fragments.
- **XSS & Destructive-Dialog Safety:** `PatientFlash` encodes JSON with `JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT`; `patient-feedback.js` uses `.textContent` only and never confirms destructive dialogs on backdrop click.
- **Credential & Role Isolation:** Zero Doctor/Admin/Receptionist files modified; zero secrets logged or committed; `PAT006` password untouched.
