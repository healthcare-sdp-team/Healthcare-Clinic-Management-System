# I02.2 Four-Role Database Compatibility

All 4 roles verified against `i02-2-db-iso` (`127.0.0.1:56321`) in `tests/i02-2-disposable-db-verification.php` (`33/33 PASS`):

- **Patient:** `list_patient_clinic_locations`, `list_patient_consultation_types`, `book_doctor_appointment_with_type`, `get_patient_consultation_summary`, `submit_support_request` (system & clinic), `list_patient_support_status_history` → `PASS`.
- **Doctor:** `refresh_doctor_slots`, `change_doctor_appointment_status`, `start_doctor_consultation`, `save_doctor_consultation_draft`, `publish_doctor_consultation_version` (creates 1 `consultation_published` notification) → `PASS`.
- **Administrator:** `set_consultation_type`, `set_doctor_consultation_type_eligibility`, `admin_support_reply` (transitions `open -> in_progress`), `admin_monitor_appointments` → `PASS`.
- **Receptionist:** `reception_check_in_appointment` (clinic-scoped, version-checked), `reception_reply_inquiry` (canonical `support_submissions`), `reception_report` → `PASS`.
