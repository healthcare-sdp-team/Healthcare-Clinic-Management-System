# M11.4F Cross-Role Data Compatibility

## Disposable PostgreSQL 17.12 Schema & RLS Verification (`m11f-clean-install`)

Verified 24 canonical base tables across `public` (22) and `doctor_media_private` (2), all with `relrowsecurity = true`:
- `public.user_accounts`, `public.patient_profiles`, `public.doctor_profiles`, `public.clinics`, `public.healthcare_services`, `public.clinic_services`, `public.doctor_clinic_assignments`, `public.doctor_clinic_consultation_settings`, `public.doctor_schedules`, `public.doctor_leaves`, `public.appointment_slots`, `public.appointments`, `public.appointment_history`, `public.appointment_reschedule_requests`, `public.consultations`, `public.consultation_versions`, `public.prescription_items`, `public.notifications`, `public.patient_registration_intents`, `public.patient_support_requests`, `public.profile_correction_requests`, `public.audit_logs`, `doctor_media_private.operations`, `doctor_media_private.objects`.

## Preserved Mock & Local Compatibility

- Patient directory (`22/22`), reschedule & filters (`32/32`), preferences (`52/52`), read bundles (`19/19`), and Receptionist 12-route checks all passed without schema duplication.
- Unrelated historical migration `20261215000000_patient_support_status_history.sql` requires `public.support_status_events` (not present in `feature/patient` local migration history).
