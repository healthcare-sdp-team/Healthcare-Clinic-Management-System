# I02.3 Four-Role Integration Matrix

Verified on `i02-3-db-clean` (`127.0.0.1:57321`) across `54/54` fresh tests (`33` + `21`):

- **Patient:** GoTrue signup + `provision_patient_account_with_preferences`, GoTrue login, `list_patient_clinic_locations`, `list_patient_consultation_types`, `book_doctor_appointment_with_type`, legacy `book_doctor_appointment`, `reschedule_patient_appointment`, `cancel_patient_appointment` (slot released), `get_patient_consultation_summary`, `submit_support_request` (system & clinic), `list_patient_support_status_history` → **PASS**.
- **Doctor:** `refresh_doctor_slots`, `change_doctor_appointment_status`, `start_doctor_consultation`, `save_doctor_consultation_draft`, `publish_doctor_consultation_version` (`consultation_published` notification, `clinical_notes` excluded from Patient), media worker isolation → **PASS**.
- **Administrator:** `set_consultation_type`, `set_doctor_consultation_type_eligibility`, `admin_support_reply`, `admin_monitor_appointments` → **PASS** (`admin_my_profile` / `admin_users_overview` noted in `I02_3_ADMIN_PROFILE_COMPATIBILITY.md` as `NOT TESTED` / Admin-owner export pending).
- **Receptionist:** `reception_check_in_appointment` (clinic-scoped, 30-min window, stale version rejected), `reception_reply_inquiry` (canonical `support_submissions`), `reception_report` → **PASS**.
