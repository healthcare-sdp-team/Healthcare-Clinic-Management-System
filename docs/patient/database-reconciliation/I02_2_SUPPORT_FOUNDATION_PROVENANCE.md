# I02.2 Support Foundation Provenance (DB02)

- **Source:** Schema-only read-only export from `healthcare-development` (`xkpikqcytpfjezzgaxgf`). Zero patient rows, support messages, or credentials exported.
- **Candidate File:** `supabase/reconciliation/migrations/20261214000002_canonical_support_foundation.sql`
- **Included Objects:**
  - `public.notifications.sender_id` (`ALTER TABLE ... ADD COLUMN IF NOT EXISTS sender_id uuid REFERENCES public.user_accounts(id)`) — discovered during disposable execution (`SQLSTATE 42703` in `support_notify_new`).
  - `doctor_internal.support_codes` sequence (`START 1 INCREMENT 1`).
  - `public.admin_profiles` (`IF NOT EXISTS`), `doctor_internal.is_system_admin()`, `doctor_internal.require_system_admin()`.
  - `public.support_submissions`, `public.support_messages`, `public.support_status_events` with exact constraints, indexes, RLS policies (`support_submission_patient_read`, `support_message_patient_read`), and append-only/validation/notification triggers (`support_validate`, `support_notify_new`, `support_messages_append_only`, `support_events_append_only`).
  - `doctor_internal.{support_validate, support_immutable, support_notify_new, support_next}`, `public.submit_support_request()`, and `public.admin_support_{overview, detail, reply, set_status}`.
- **Historical Compatibility:** Ordered before `20261215000000_patient_support_status_history.sql` and `20261217000007_receptionist_canonical_integration.sql` without duplicating `reception_internal.support_in_clinic` or `reception_*_inquiry`.
