# Patient and System Administrator verification of SUP001

| Field | Hosted read-only result | Browser evidence |
|---|---|---|
| Visibility | Owner join exists and row satisfies deployed overview's system/category condition. Search matches reference when optional filters allow it. | M11.1 Patient detail rendered. Actual Administrator inbox visibility is pending an authorized System Administrator session. |
| Record and subject | Overview returns support_submissions.id and subject; detail loads the canonical row by UUID. Patient detail uses the same table and ID. | Compare UUID and subject privately. No subject or UUID is stored in this report. |
| Kind and state | system / inquiry; open | Prior Patient view showed Open. Staff view unexecuted. |
| Associations and history | No clinic or appointment FK value, zero messages and zero status events | Prior Patient view showed the empty history message. Staff comparison unexecuted. |
| Notification | One hosted support_submission_new across the project, no support_reply or support_status rows. Owner retains two unread notices. | Preserve read state. |

No verified inbox omission exists. If the row is absent after authorized sign-in, capture the effective System Admin scope, search/status/date filters and RPC result before assigning a cause.

## Deployed path and controls

`public/patient/submit-support-request.php` → `app/services/patient-service.php` → `submit_support_request(text,text,text,text,uuid,uuid,uuid)` → `support_submissions`. The validation trigger and FK contracts enforce scope, and the insert trigger sends system-scope new-submission notices to active System Admins. `public/admin/support.php` and `app/services/admin-support-service.php` use `admin_support_overview` and `admin_support_detail`, gated by the PHP role/scope guard and `doctor_internal.require_system_admin()`. Detail uses the canonical UUID and returns messages, history and allowed transitions. Source shows reply and status forms posting with CSRF and action keys to `admin_support_reply` and `admin_support_set_status`. Runtime rendering was not checked.

Reply appends `support_messages` and may update status with a matching `support_status_events` entry. Status-only actions append a status event and update the submission. Message and event inserts are append-only. Patient detail reads submissions/messages under `support_submission_patient_read` and `support_message_patient_read` (application access and ownership by auth.uid), and history via `list_patient_support_status_history(uuid)`. Notification identity is recipient plus event key, with reference type `support_submission` and the same submission UUID. Replies use `support-reply:<message-id>`, and status-only transitions use `support-status:<event-id>`.

## Disposable acceptance plan

The isolated local database contains canonical support tables and Patient submit/history RPCs. M11.3A rechecked the catalog and found all four `admin_support_*` RPCs absent, along with `require_system_admin`, `is_system_admin`, and `support_next`. The inspected Git refs have PHP callers and an Administrator monitoring migration, but no version-controlled SQL defining the Support Inbox RPCs. The prior isolated support SQL covers the Patient side. The original team database lacked the three tables in M11.2. Prior Package A verified disposable Admin monitoring only. Disposable parity requires the Administrator/database owners' approved deployable definitions for the missing RPCs, helpers, grants and dependencies. All 15 end-to-end checks remain unexecuted.

With that approved bundle, install into a dedicated synthetic environment and compare definitions, signatures, grants and policies with hosted. Seed owning and unrelated Patients plus System and non-System Admins. Test submit/replay, canonical list/detail, related and unrelated visibility, a reply without resolve, status transition, same-ID Patient read-back, append-only history, audit, linked notices and key retries. Run allowed and denied operations as scoped application identities. Verify clinic submissions stay outside System Support. Record fixtures and results without production data.

## Separate hosted write approval, pending and unexecuted

After read-only acceptance and disposable parity, ask the authorized System Administrator who owns the support workflow and the hosted data owner to approve one genuine reply. The proposed existing candidate is SUP001, conditional on both owners explicitly selecting and approving it. Its current protection remains in force. The owners can select a different existing open system inquiry that warrants a genuine response. The approved System Administrator would use the Support Inbox reply form, calling `admin_support_reply` with the target UUID, approved reply text, resolve=false and a fresh key. Expect one message, Open → In Progress, one history event and one Patient reply notice. If a separate status-control test is needed, obtain explicit approval for `admin_support_set_status` In Progress → Resolved with a distinct key on the agreed record. Expect one new event, resolution audit data and one Patient status notice. Messages, status history, notifications and audit evidence persist in hosted records. Verify the same UUID, reply text, state and events in Patient detail and the linked Patient notice without marking it read. Neither operation has run.
