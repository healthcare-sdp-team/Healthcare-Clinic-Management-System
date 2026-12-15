# M11.4G Cross-Role Integration Plan

M11.4G implementation is **not started** here; this plan defines the readiness matrix once owner packages from M11.4D/E/F land on integrated branches:

| Workflow | Source -> Dest | Canonical Tables / RPCs | Missing Integration / Gate |
|---|---|---|---|
| Patient -> Doctor appointment connection | `/patient/book-appointment.php` -> `/doctor/appointments.php` | `appointments`, `appointment_slots`, `appointment_history` | Genuine hosted overlap test + Shared UI prerequisite on `feature/patient` |
| Patient -> Admin appointment visibility | `/patient/appointments.php` -> `/admin/index.php?view=appointments` | `appointments`, `admin_monitor_appointments` | Package A + P integration |
| Doctor -> Receptionist coordination | `/doctor/appointments.php` -> `/receptionist/appointments.php` | `appointments`, `appointment_reschedule_requests` | Receptionist production runtime release (9-file boundary) |
| Doctor -> Patient consultation & Rx | `/doctor/consultations.php` -> `/patient/consultation-details.php` | `consultations`, `consultation_versions`, `prescription_items` | Genuine Doctor-published consultation & Rx acceptance |
| Patient -> Admin / Receptionist support | `/patient/submit-support-request.php` -> `/admin/support.php` / `/receptionist/inquiries.php` | `support_submissions`, `support_messages`, `support_status_events` | Preserve `SUP001`; reconcile `support_status_events` migration ordering |
| Notification synchronization | All clinical/support triggers -> `*/notifications.php` | `notifications` | Hosted read-state & recipient-scope verification |
| Infrastructure & Runtime Gates | Auth / Registration / Reminders / Package F | `user_accounts`, `patient_registration_intents` | Permanent registration runtime, natural reminder delivery, reverse Patient isolation, deployed RLS verification, Package F flag check |
