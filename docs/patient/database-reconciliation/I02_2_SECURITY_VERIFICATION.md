# I02.2 Security Verification

Executed `tests/i02-2-disposable-db-verification.php` against `http://127.0.0.1:56321` (`i02-2-db-iso`) using HS256-signed JWTs (`33 passed, 0 failed`):

- **Shared Session Security (`has_application_access`):**
  - Valid active session → `HTTP 200 true` (`PASS`).
  - Expired JWT → Gateway rejected `HTTP 401 PGRST303` (`PASS`).
  - Missing `session_id` → `HTTP 200 false` (`PASS`).
  - Malformed `session_id` → `HTTP 200 false`, zero SQL UUID cast errors (`PASS`).
  - Foreign `session_id` → `HTTP 200 false` (`PASS`).
- **Role & Ownership Isolation:**
  - Patient denied `set_consultation_type` (`DB06-AUTHZ`: `PASS`) and `reception_check_in_appointment` (`DB07-WRONG-ROLE`: `PASS`).
  - Patient 2 denied Patient 1 consultation summary (`PAT-ISOLATION`: `PASS`) and support status history (`DB02-PAT-ISOLATION`: `PASS`).
  - Clinic 2 Receptionist denied Clinic 1 check-in (`DB07-WRONG-CLINIC`: `PASS`) and clinic inquiry reply (`DB07-CLINIC-ISOLATION`: `PASS`).
  - `private_notes` / `clinical_notes` excluded from `get_patient_consultation_summary` (`DB05-PRIVACY`: `PASS`).
- **Concurrency & Idempotency:**
  - Stale version check-in rejected (`DB07-STALE`: `PASS`); duplicate `submit_support_request` `request_key` returns `duplicate: true` (`DB02-IDEMPOTENT`: `PASS`).
  - Exactly 1 `patient-appointment-reminders` `pg_cron` job (`*/5 * * * *`).
