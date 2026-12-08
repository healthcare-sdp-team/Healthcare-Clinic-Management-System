# I02.2 Migration Inventory

## Baseline Counts (Discrepancy Resolved)

- **Local `supabase/migrations/`:** `44` `.sql` files (`20261124000000`–`20261217000004`).
- **Hosted `xkpikqcytpfjezzgaxgf` Ledger:** `27` entries (`20261124000000`–`20261217000007`).
- **Reconciliation Breakdown:**
  - **24 exact ledger-matched local files** (`20261124000000`–`01`, `20261126000000`–`06` [6 files, hosted timestamps `20261125113021`–`58`], `20261127000001`–`05` [5 files, hosted timestamps `20261126182224`–`20261127065348`], `20261130000000`, `20261201000000`, `20261205000000` Patient directory, `20261206000000`, `20261215000000`, `20261216000000`, `20261217000001`–`04`).
  - **20 local-only files** (`20261127000000`, `20261127000006`, `20261128000000` [objects live on hosted via untracked deployment], `20261128000001`, `20261203000002`–`04`, `20261204000000`, `20261205000000_receptionist_foundation` [superseded], `20261207000000` [duplicate of `20261217000004`], `20261208000000`–`20261214000001`).
  - **3 hosted-ledger-only entries** (`20261217000005`–`07`, recovered from `docs/patient/shared-migration-candidates/`).
  - **Untracked hosted schema:** `admin_profiles`, `notifications.sender_id`, `support_submissions`, `support_messages`, `support_status_events`, `submit_support_request`, `admin_support_*`.

## Key Hashes (SHA-256)

- `20261127000000_prepare_doctor_media_worker.sql`: `AAFA43F32CEBE5C1C86FE9A739DF86572DF48C081C41BC5D9903157A1A762CB4`
- `20261205000000_patient_services_and_availability_directory.sql`: `8AB74553ED790044D2502C03E44DEC0DAA1EF6B5A43FF75E31EB4FDF0D4FDF78`
- `20261205000000_receptionist_foundation.sql`: `9CA9040DAF00F584F19589990527D38C3604722296A10961AC243A210F35A8E7`
- `20261207000000_patient_appointment_reminders.sql`: `B224A6C9AA93BE8CDE936643437D4D691C806A27A73B18055AA3E58EEC524DA5`
- `20261217000004_m10_patient_reminder_activation.sql`: `B224A6C9AA93BE8CDE936643437D4D691C806A27A73B18055AA3E58EEC524DA5`
- `20261217000005_initial_consultation_notification.sql`: `CF889D06CC4549183A36323DF0F0CF455B68449E6BE7E1DFED2C9F0912335306`
- `20261217000006_consultation_types.sql`: `23414150CCD211A9FE96C5F442280D62479D11CAFCA6D16F1BD0541E9062F20E`
- `20261217000007_receptionist_canonical_integration.sql`: `BEF3475699C22FC12BECEECEBBCC6A7EC0743E24589FAC7972C8B10B409EB510`
