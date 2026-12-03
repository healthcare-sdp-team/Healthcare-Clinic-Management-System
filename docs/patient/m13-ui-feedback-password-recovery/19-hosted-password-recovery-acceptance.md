# M13 — Hosted Password Recovery Acceptance

## Live Localhost & Security Checks Executed (`task-599`, Redacted Launcher)
- `REC-LIVE-01`: `GET /auth/forgot-password.php` -> `HTTP 200` (`15 ms`)
- `REC-LIVE-02`: `POST /auth/forgot-password.php` (invalid email) -> `HTTP 422` (`Enter a valid email address.`)
- `REC-LIVE-03`: `POST /auth/forgot-password.php` (invalid CSRF) -> `HTTP 403`
- `REC-LIVE-24`: `GET /auth/callback.php?type=recovery&token_hash=short` -> `HTTP 400` (`Reset Link Invalid or Expired`)
- `REC-LIVE-25`: `GET /auth/reset-password.php` (no recovery session) -> `HTTP 303` -> `/auth/callback.php?type=recovery&expired=1`
- `REC-LIVE-26`: `GET /patient/index.php` (unauthenticated) -> `HTTP 303` -> `/auth/login.php`
- `REC-LIVE-28`: Verified `start-redacted-localhost.mjs` strips `token_hash`/`token`/`code`/`access_token` from logs.
- `REC-LIVE-30`: `npraiavmlofapoxbvzof` verified intact (`auth.users = 8`, `patient_profiles = 4`, `PAT006` preserved).

## Unexecuted Live Email-Delivery Steps
- `REC-LIVE-06`–`REC-LIVE-23`, `27`, `29` (live email delivery, link click-through, live `PUT /auth/v1/user` password update, and subsequent login) remain **unexecuted** because no approved synthetic recipient email address was provided.
