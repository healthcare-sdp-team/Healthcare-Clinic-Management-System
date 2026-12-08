# I02.3 Frozen Migration Manifest

- **Bootstrap (`supabase_admin`):** `supabase/bootstrap/grant_doctor_media_worker_params.sql` (`A2259F67191B09CD5F1BB5AB958DB19ACF2592AE6E45C7482EC7E174F3EFA980`)
- **Candidate Chain (`supabase/reconciliation/migrations/` — 46 files):**
  - `20261124000000`–`20261204000000`: 24 historical migrations (exact copies)
  - `20261205000000_patient_services_and_availability_directory.sql` (`5D659E0D6C343B733B50FAAB9A828A0F7F52C8AAA168B11AB04E87A805BEB651`)
  - *Excluded (A01 Superseded):* `20261205000000_receptionist_foundation.sql` (superseded by `20261217000007`)
  - `20261206000000`–`20261214000001`: 11 historical migrations (incl. `20261207000000` providing `patient_internal` + `cron.schedule`)
  - `20261214000002_canonical_support_foundation.sql` (`7647B10FA98F628898120F27EAFFCB9CB80A8C482A72942F4AC9EE1CF016F9A2`)
  - `20261215000000`–`20261217000003`: 5 historical/M10 migrations
  - *Excluded (DB04 Duplicate):* `20261217000004_m10_patient_reminder_activation.sql` (`B224A6C9...`, identical to `20261207000000`)
  - `20261217000005_initial_consultation_notification.sql` (`CF889D06CC4549183A36323DF0F0CF455B68449E6BE7E1DFED2C9F0912335306`)
  - `20261217000006_consultation_types.sql` (`23414150CCD211A9FE96C5F442280D62479D11CAFCA6D16F1BD0541E9062F20E`)
  - `20261217000007_receptionist_canonical_integration.sql` (`BEF3475699C22FC12BECEECEBBCC6A7EC0743E24589FAC7972C8B10B409EB510`)
