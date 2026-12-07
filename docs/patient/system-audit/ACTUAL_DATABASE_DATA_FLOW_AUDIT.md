# Actual database data flow audit

~~~mermaid
flowchart LR
 B[Browser] --> P[PHP role route]
 P --> G[Auth guard and shared helper]
 P --> S[Role service and SupabaseClient]
 S --> Q[REST tables or role RPCs]
 G --> Q
 Q --> D[(Canonical Supabase records)]
 D --> Q --> S --> V[Escaped role view]
~~~

The PHP pages call services using the current session. RLS or guarded SECURITY DEFINER projections enforce ownership and role. Browser views render scoped data, empty states or errors. The audit counted hosted schema contracts and used the authorized Patient session for reads. No protected staff data was read. Real hosted Patient data was used for available Patient routes. The FAQ copy and page labels are static content. Synthetic fixtures belong to tests. The current Receptionist destination is explicitly a development placeholder.

| Flow | Source and ownership | Operations and consumers |
|---|---|---|
| Identity and profile | Auth user → user_accounts.id → patient_profiles.account_id or doctor_profiles.account_id; admin_profiles and admin_clinic_assignments where applicable | AuthService establishes role and session. Patient reads own profile and edits via update_patient_profile/update_patient_preferences. Administrator users use admin_users_overview/detail/status. Role owner checks remain in the RPCs. |
| Doctor directory | Doctor account/profile → doctor_clinic_assignments → clinic_services → clinics and healthcare_services | Doctor profile/availability and authorized assignment operations write canonical records. Patient uses list_public_doctors, list_patient_services_and_availability and list_patient_clinic_locations. Eligibility requires published active unrestricted Doctor and active assigned offering. Appointments use canonical clinic/service/Doctor IDs. Actual clinic address rendered. No canonical consultation-type relation found. |
| Scheduling | doctor_schedules and doctor_leaves → appointment_slots → appointments and appointment_history | Doctor availability.php writes versioned schedules/leave/blocks. Patient booking reads eligible slots and books by UUID. Doctor appointments.php reads assigned appointments. Admin index/report monitoring uses admin_monitor_appointments. RLS permits owning Doctor or Patient in direct reads. No staff session comparison was performed. |
| Consultation | appointments.id → consultations.appointment_id → consultation_versions → prescription_items | Doctor consultations.php starts/drafts/completes, publishes or amends under ownership and version guards. Patient list_patient_consultations and get_patient_consultation_summary use the owned published projection, excluding private clinical fields. Hosted publication count zero. |
| Support | Patient profile → support_submissions → messages/status events, optional clinic and appointment FKs | Canonical submit and own reads plus System Admin scope. See [support audit](PATIENT_ADMIN_SUPPORT_INTEGRATION_AUDIT.md). |
| Inbox | notifications.recipient_id → user account; reference UUID and type drive navigation | Recipient policy includes auth.uid and shared application access. Events carry deduplication keys. Patient page has separate CSRF read actions which were left untouched. |

## Appointment lifecycle

~~~mermaid
flowchart LR
 S[Doctor schedule and eligible slot] --> B[Patient booking]
 B --> P[Pending appointment]
 P --> C[Doctor confirmation]
 C --> I[Doctor starts consultation]
 I --> F[Publication completes visit]
 P --> X[Cancellation]
 C --> X
 C --> N[Doctor no show]
 P --> R[Owned or proposed reschedule]
 C --> R
 R --> S2[New eligible slot on same appointment]
 P --> M[Administrator monitor]
 C -. Check-in producer unavailable .-> K[Receptionist handoff]
~~~

Booking uses book_doctor_appointment; hosted appointment_created rows exist and the event helper targets the assigned Doctor. Doctor confirmation and cancellation use change_doctor_appointment_status with owner, status and version checks. Patient cancellation uses cancel_patient_appointment; Patient rescheduling uses reschedule_patient_appointment or responds to a Doctor proposal. The Doctor proposal path uses request_doctor_appointment_reschedule. History records canonical appointment ID, actor and state, and Patient detail reads the same appointment. Doctor no-show has time/consultation constraints. In-progress comes from starting a consultation. Publication completes the encounter. Check-in is a separate missing producer. Hosted status aggregates had four pending, one confirmed and one cancelled. Reschedule/cancellation mutation results from earlier evidence were reused. No fresh hosted transition was executed.

~~~mermaid
flowchart LR
 D[Doctor consultations.php] --> R[Start and draft RPCs]
 R --> V[(Consultation versions)]
 R --> M[(Prescription items)]
 V --> P[Publish or complete]
 P --> A[(Completed appointment)]
 P --> H[Owned published Patient history]
 H --> X[Consultation Details and prescription]
~~~

## Notification producers

| Event | Contract and consumer | Evidence |
|---|---|---|
| Booking | appointment_event → assigned Doctor, appointment UUID, appointment/version key | Six appointment_created rows. Doctor inbox rendering unexecuted. |
| Confirmation | change_doctor_appointment_status → appointment_event → Patient appointment link | One appointment_confirmed row. |
| Reschedule | Patient versioned reschedule and Doctor proposal/response contracts → associated appointment and event key | One appointment_rescheduled row. Full staff-side synchronization unexecuted. |
| Cancellation | Patient/Doctor cancellation → appointment_event → Patient and assigned Doctor, per recipient/version | Two appointment_cancelled rows. |
| No-show / in-progress / completed | Appointment history and clinical workflow. The inspected deployed appointment_event body does not emit a generic inbox item for these status categories. | No matching hosted notification rows. Confirm expected status notification coverage with team. |
| Consultation publication/amendment | Published version drives Patient details; amendment producer uses consultation_version ID and consultation reference in source. Hosted completion delegates to publication. The first version only emits appointment_completed, which the deployed event helper does not send as a Patient notification. The amendment branch explicitly sends consultation_amended. No direct notification trigger was found on the three affected tables. | Zero published versions and no clinical notifications. |
| Support | Submission trigger and System Admin reply/status RPCs → canonical support reference and unique event keys | One submission event category, zero reply/status events. |
| Reminder | Owner-only cron job 4 → qualified Patient, owned appointment, appointment/start epoch in key | Hosted run 16020 succeeded at 22:25 Asia/Colombo, zero reminders. Genuine delivery pending. |

No orphan appointment in the six-row Patient/Doctor/clinic join check. No unvalidated public FK constraint. This is scoped evidence. It did not attempt a complete per-table duplicate audit, an authenticated staff export or publication of new records.
