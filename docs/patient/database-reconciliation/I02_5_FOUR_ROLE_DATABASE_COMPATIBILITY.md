# I02.5 Four-Role Database Compatibility

- **Patient:** **PASS** — registration provisioning, GoTrue login, directory, clinic locations, consultation types, typed/legacy booking, rescheduling, cancellation + slot release, consultation & prescription visibility, system/clinic support, status history, notifications, reminders.
- **Doctor:** **PASS** — slot refresh, appointment confirmation, consultation start/draft/publish + prescription publication + initial notification, private `clinical_notes` protection, media worker claim isolation.
- **Administrator:** **PASS** — **18/18 DB08** + monitoring/support + **10/10** targeted bug-fix assertions PASS (`admin_update_profile` and `admin_profile_record_credential_change` fixed via `pg_catalog.array_append`).
- **Receptionist:** **PASS** — clinic-scoped check-in, parallel check-in protection, clinic inquiry reply, authorized report.
