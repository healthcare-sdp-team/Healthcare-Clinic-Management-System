# Clinic support integration proposal

Hosted Patient submissions already support clinic scope and appointment association. System Support lists system inquiry, complaint and feedback only. Hosted has zero reception RPCs and lacks `support_requests`, `support_replies` and `clinic_receptionists`. The exclusive Receptionist branch targets its own request UUID and `support_request` notification reference. Its reply and status actions cannot update a Patient-visible canonical submission.

| Contract | Deployed | Receptionist branch |
|---|---|---|
| Request | support_submissions with patient_profiles, clinics and appointments FKs, and resolver user_accounts FK | support_requests with Patient, clinic, appointment and assigned user FKs |
| Conversation | support_messages.submission_id and sender_id FKs to canonical submission and user account | support_replies.request_id and author_id FKs to branch request and account; internal flag available |
| History | support_status_events.submission_id and actor_id FKs; immutable event rows | reception_update_inquiry changes branch status/assignment; canonical Patient history remains untouched |
| Readers/writers | Patient submit, list/detail and history; admin_support_overview/detail/reply/set_status; support_notify_new | reception_dashboard, reception_list_inquiries, reception_inquiry_detail, reception_reply_inquiry, reception_update_inquiry, branch submit_support_request(uuid,uuid,text,text,text), list_my_support_requests |
| Access | Patient ownership plus application access for reads, guarded history RPC and System Admin scope for system operations | Branch enables RLS and revokes direct grants. Definer RPCs use reception_internal.clinic() and the active clinic assignment. |

## Proposed architecture

Retain the canonical UUID, scope and appointment FK end to end. Build clinic list/detail/reply/status projections behind the four Receptionist inquiry RPC contracts or adapt callers in the same release. Update the dashboard queue counter. Require active receptionist, application access and valid clinic assignment on every call. Match both the submission clinic and the associated appointment's clinic. Use row locking and canonical state validation, append messages/status events once per request key, write audit records, and generate Patient notices using `support_submission` references. Keep the current Patient projection and System Admin system-only inbox intact. Agree a delegated clinic Admin path only if the Administrator owner requires it.

Use an access-restricted staff-only note table if internal notes are approved. The current Patient message policy exposes every canonical message for an owned submission. Putting internal notes in that table would require a separately approved visibility contract and tests. Add an optional canonical assignment relation only if claiming a request remains required. Keep branch-only tables and RPC definitions untouched during planning. Check every environment for legacy data before any later adoption.

Receptionist approves inbox/UI and assignment behavior. Administrator approves scope boundaries and escalation policy. Database owner approves schema, definer grants, notification deduplication and migration. Patient owner verifies existing list/detail/history and deep links. Disposable checks must cover clinic and appointment inquiries, foreign clinic denial, non-owner Patient denial, staff-only note exclusion, duplicate requests, status history, notification recipient/reference, audit and System Admin scope preservation.
