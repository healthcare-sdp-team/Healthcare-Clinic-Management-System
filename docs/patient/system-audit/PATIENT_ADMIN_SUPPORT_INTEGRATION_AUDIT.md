# Patient and Administrator support integration

| Question | Finding |
|---|---|
| 1. Role pages | Separate. Patient routes are support.php, submit-support-request.php, my-support-requests.php and support-request-details.php under public/patient. Administrator uses public/admin/support.php for inbox, detail and actions. |
| 2–3. Shared records or unrelated tables | Both current system-support consumers use public.support_submissions, support_messages and support_status_events. The unintegrated Receptionist branch uses separate support_requests and support_replies. Hosted has neither of those legacy names nor patient_support_requests. |
| 4. RPC compatibility | Patient writes submit_support_request(text,text,text,text,uuid,uuid,uuid), reads owned tables and list_patient_support_status_history(uuid). Admin calls admin_support_overview, admin_support_detail, admin_support_reply and admin_support_set_status. Deployed bodies use the canonical entities. |
| 5–6. Administrator visibility and detail | Hosted list and detail support system inquiry, complaint and feedback. SUP001 matches the deployed list type/category predicate. No authenticated Administrator session was available to open it. |
| 7–8. Reply and status | The system-admin guard, CSRF-protected PHP posts, reply/transition RPCs, audit and idempotency are implemented. No hosted write was run. |
| 9–10. Patient reply and status | Owned detail reads the same messages and submission status through RLS. No actual staff reply or status transition exists to render. |
| 11–12. Synchronized history and identity | Both sides use support_submissions.id as the internal UUID. SUP001 is the display/search reference. Admin writes status events joined by submission_id, and Patient reads those events by the same UUID. No persisted event on SUP001. |
| 13. Notifications | Hosted insert trigger produced one support_submission_new category row in the aggregate. Reply/status producers reference the same support_submission and derive Patient recipient from the linked profile. Keys are reply message ID or status-event ID and uniqueness is recipient/event. No live reply/status notification exists. |
| 14–15. Clinic routing | Clinic submissions and matching appointment links are modeled and validated, but the System Support Inbox excludes them. Hosted has no reception inbox/reply RPC. The branch-only clinic inbox addresses separate tables and does not complete this canonical workflow. |

The Patient service validates lengths and matching owned appointment/clinic for appointment requests. The hosted submission function requires a Patient profile, checks active clinic scope and supports patient/request-key replay. The support_validate trigger and scope check enforce database-side rules. The RLS policies for submissions/messages tie the row to the signed-in Patient account and shared application access. System-admin RPCs use their own scope check. The existing request is a system/general inquiry, Open, no clinic or appointment association, no messages or events. Created and updated timestamps both show 7 December 2026 at 06:14:22 Asia/Colombo. The audit omits free-text subject/body and internal identifiers. No assignee or live Admin rendering was verified. The earlier history discrepancy is explained by separate current-status and history sections. The empty-history UI is correct.

| Type | Patient and database contract | Response and notification readiness |
|---|---|---|
| General inquiry | inquiry, system or clinic. Subject/message and optional scope validated. SUP001 read verified. | System Admin list/reply/status contract verified. No actual response. Clinic variant lacks canonical producer. |
| Complaint | complaint, same canonical workflow and ownership, no appointment requirement. No genuine hosted row observed. | System contract available. Clinic variant lacks canonical producer. Runtime unexecuted. |
| Feedback | feedback, same canonical workflow and ownership, no appointment requirement. No genuine hosted row observed. | System contract available. Clinic variant lacks canonical producer. Runtime unexecuted. |
| Appointment-related | appointment_request, required matching owned appointment and clinic. Same canonical persistence and own reads. No genuine hosted row observed. | Excluded from System Admin inbox and no deployed clinic responder. Patient-facing response and notification acceptance blocked. |

~~~mermaid
flowchart LR
 P[Patient support pages] --> R[Submit RPC and owned reads]
 R --> S[(support_submissions)]
 A[System Administrator inbox] --> X[System support RPCs]
 X --> S
 X --> M[(Messages and status events)]
 M --> P
 X --> N[(Patient notifications)]
 C[Clinic-scoped submission] --> S
 S -. Canonical clinic responder pending .-> T[Receptionist or clinic owner]
~~~
