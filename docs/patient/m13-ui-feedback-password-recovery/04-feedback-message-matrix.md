# M13.5 — Feedback Message Matrix

| Area | Trigger | Component | Outcome Guarantee |
|---|---|---|---|
| Auth | Forgot password submit | Notice banner | Neutral enumeration-safe message after `/auth/v1/recover` |
| Auth | Reset password submit | PRG notice on login | Only after `PUT /auth/v1/user` succeeds + recovery session revoked |
| Auth | Logout | Confirmation modal (`data-patient-confirm`) | Requires explicit confirmation before POST `/auth/logout.php` |
| Booking | Confirmed booking | Success toast (`PatientFlash`) | Includes confirmed `$appointmentId` |
| Appointment | Cancel / Reschedule | Dialog confirmation + PRG toast | Destructive cancel cannot confirm via backdrop click; `unconfirmed` shows warning |
| Notifications | Mark read / Mark all read | Confirmation modal (bulk) + PRG toast | Reports exact count or `All Caught Up`; uncertain/failed shows warning |
| Profile | Save / Unchanged / Stale / Error | PRG toast (`PatientFlash`) | Matches `update_patient_profile` status (`updated`, `unchanged`, `stale`, `uncertain`) |
