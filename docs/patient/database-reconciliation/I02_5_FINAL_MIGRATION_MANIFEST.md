# I02.5 Final Migration Manifest (47 Candidate Migrations)

- **Bootstrap (`supabase_admin`):** `CREATE EXTENSION IF NOT EXISTS pg_cron;` + `supabase/bootstrap/grant_doctor_media_worker_params.sql` (`A2259F67191B09CD5F1BB5AB958DB19ACF2592AE6E45C7482EC7E174F3EFA980`)
- **42 Included Original Migrations:** `20261124000000`–`20261204000000` (24), `20261205000000_patient_services_and_availability_directory.sql` (1), `20261206000000`–`20261214000001` (11), `20261215000000`–`20261217000003` (5) — note `20261205000000` staging copy has Windows CRLF (`5D659E0D...`, zero SQL diff from LF original `8AB74553...`).
- **2 New Additive Candidates:**
  - `20261214000002_canonical_support_foundation.sql` (`7647B10FA98F628898120F27EAFFCB9CB80A8C482A72942F4AC9EE1CF016F9A2`)
  - `20261214000003_admin_portal_foundation.sql` (`5AE08EAC64157189C78C6DE1C1B00FE43CF51045426FF52BC2A569D2AC96F259`)
- **3 Recovered DB05–DB07 Artifacts:**
  - `20261217000005_initial_consultation_notification.sql` (`CF889D06CC4549183A36323DF0F0CF455B68449E6BE7E1DFED2C9F0912335306`)
  - `20261217000006_consultation_types.sql` (`23414150CCD211A9FE96C5F442280D62479D11CAFCA6D16F1BD0541E9062F20E`)
  - `20261217000007_receptionist_canonical_integration.sql` (`BEF3475699C22FC12BECEECEBBCC6A7EC0743E24589FAC7972C8B10B409EB510`)
- **2 Approved Exclusions (Original Files Preserved):** `20261205000000_receptionist_foundation.sql` (superseded by `20261217000007`), `20261217000004_m10_patient_reminder_activation.sql` (duplicate of `20261207000000`).
