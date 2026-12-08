# I02.2 Reconciliation Manifest

## Bootstrap Prerequisites (`supabase_admin` prior to migrations)

1. `CREATE EXTENSION IF NOT EXISTS pg_cron;`
2. `supabase/bootstrap/grant_doctor_media_worker_params.sql` (`GRANT SET ON PARAMETER "request.jwt.claim", "request.jwt.claims", "request.jwt.claim.sub", "clinic.media_operation" TO postgres;`)

## Staged Candidate Migration Chain (`supabase/reconciliation/migrations/`)

1. `20261124000000`–`20261204000000`: Exact copies of 24 historical migrations.
2. `20261205000000_patient_services_and_availability_directory.sql`: Exact copy (canonical `20261205000000`).
3. *Superseded (Excluded from execution when `20261217000007` is present):* `20261205000000_receptionist_foundation.sql` (first staged as `20261205000001`, which caused `reception_internal` collision on `20261217000007`; superseded by `20261217000007`).
4. `20261206000000_patient_reschedule_appointment.sql` → `20261207000000_patient_appointment_reminders.sql` (`patient_internal` schema + `cron.schedule`) → `20261208000000`–`20261214000001`.
5. `20261214000002_canonical_support_foundation.sql` (DB02 additive candidate).
6. `20261215000000`–`20261217000003`.
7. *Duplicate Rule:* `20261217000004_m10_patient_reminder_activation.sql` skipped in clean-install staging (byte-for-byte identical to `20261207000000`).
8. `20261217000005_initial_consultation_notification.sql` (DB05).
9. `20261217000006_consultation_types.sql` (DB06).
10. `20261217000007_receptionist_canonical_integration.sql` (DB07).
