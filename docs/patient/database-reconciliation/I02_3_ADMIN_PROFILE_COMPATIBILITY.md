# I02.3 Administrator Profile Compatibility (`A02`)

- **Table Schema Parity (`public.admin_profiles`):** `20261214000002_canonical_support_foundation.sql` matches hosted `xkpikqcytpfjezzgaxgf` 100% across all 7 columns (`account_id` PK/FK, `full_name`, `contact_number`, `admin_level` CHECK `system|clinic`, `created_by` FK, `created_at`, `updated_at`), RLS enabled (`rowsecurity = true`), and direct table grants revoked.
- **Internal Helpers:** `doctor_internal.is_system_admin()` and `doctor_internal.require_system_admin()` match hosted definitions.
- **Supported Contracts:** `admin_support_*`, `admin_monitor_*`, `set_consultation_type`, `set_doctor_consultation_type_eligibility`.
- **Remaining Admin-Owner Gap (Outside DB02 Scope):** `admin_my_profile`, `admin_update_profile`, `admin_users_overview`, `admin_report_*`, `admin_is_system_admin`, `mark_admin_notifications_read`, `admin_clinic_assignments`, and `account_management_events` were deployed on hosted outside `supabase/migrations/` and require a separate Admin-owner migration export if full Admin Portal clean-install parity is desired.
