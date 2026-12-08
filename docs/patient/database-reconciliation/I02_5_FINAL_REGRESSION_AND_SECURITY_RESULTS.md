# I02.5 Final Regression and Security Results

Executed against `i02-5-db-final` (`127.0.0.1:58321`):

- **Existing 54 Regression Assertions:**
  - `tests/i02-2-disposable-db-verification.php`: **33 passed, 0 failed (`PASS`)**.
  - `tests/i02-3-clean-install-verification.php`: **21 passed, 0 failed (`PASS`)**.
- **New I02.5 Assertions (`tests/i02-5-admin-and-gap-closure.php`):**
  - **T01–T09 Gap Closure:** **12 passed, 0 failed (`PASS`)**.
  - **DB08 Admin RPCs:** **18 passed, 0 failed (`PASS`)**.
  - **DB08 Bug-Fix Targeted Assertions:** **10 passed, 0 failed (`PASS`)** (persistence, unchanged `changed=false`, idempotent `request_key`, invalid/empty input rejection, combined email+password, `false/false` rejection, non-admin rejection, no plaintext secrets in `audit_logs`).
- **Schema & Privilege Security:** `31/31` `public` tables have `rowsecurity = true`; `0` `SECURITY DEFINER` functions missing `SET search_path`; `anon`/`authenticated` denied `patient_internal.generate_appointment_reminders()` & `doctor_media_private.reserve()`; `support_messages`, `support_status_events`, and `account_management_events` append-only (`42501`).
