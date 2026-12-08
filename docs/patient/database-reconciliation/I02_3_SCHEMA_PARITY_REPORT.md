# I02.3 Schema Parity Report

- **Disposable Clean-Install `public` Tables:** `29` (all `29` have `rowsecurity = true`).
- **Hosted `xkpikqcytpfjezzgaxgf` `public` Tables:** `30` (all `30` have `rowsecurity = true`).
- **Exact Reconciliation (`30 - 2 + 1 = 29`):**
  - Hosted has `account_management_events` and `admin_clinic_assignments` (`+2` Admin-only tables deployed outside `supabase/migrations/` and outside DB02 scope).
  - Disposable clean install has `patient_support_requests` (`+1` historical Patient support table from `20261210000000`–`20261213000002`).
- **Internal Schemas:** `doctor_internal`, `doctor_media_private`, `patient_internal`, `reception_internal` (`4/4` present).
- **Scheduled Jobs (`cron.job`):** `doctor-expire-holds` (`* * * * *`), `doctor-rolling-window` (`30 * * * *`), `patient-appointment-reminders` (`*/5 * * * *`).
- **Notification Dependency Parity (`A03`):** `notifications.sender_id` (`uuid`, nullable, `FOREIGN KEY (sender_id) REFERENCES user_accounts(id)`) matches hosted `xkpikqcytpfjezzgaxgf` 100%.
- **`SECURITY DEFINER` Search Paths:** `0` functions missing `SET search_path`.
