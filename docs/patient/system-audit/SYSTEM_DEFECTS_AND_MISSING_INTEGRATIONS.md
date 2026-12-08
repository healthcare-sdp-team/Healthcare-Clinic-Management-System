# Defects and missing integrations

Only verified incompatibilities are counted as confirmed defects. Open runtime evidence gaps are listed separately. This audit made no corrections.

| ID / severity | Owner | Affected source and contract | Expected and actual evidence | Correction and approval |
|---|---|---|---|---|
| D01 High | Receptionist + database | public/receptionist/index.php, branch a706ff8, hosted reception RPCs | Integrated Receptionist operations expected. Current checkout renders a guarded placeholder; hosted has zero reception RPCs. Branch migration prefix 20261205000000 conflicts with the deployed Patient directory version. | Reconcile branch, schema and forward-only migration jointly. Shared and hosted deployment approvals required. |
| D02 High | Receptionist + Administrator + database | public/patient/submit-support-request.php, public/admin/support.php, branch receptionist inquiries | Canonical clinic requests need a responder. Admin filters system categories. Branch inbox uses support_requests/support_replies, independent from canonical submissions/messages. No hosted clinic responder found. | Standardize clinic routing on the canonical UUID and role policies. Shared approval required. |
| D03 High | Receptionist + Doctor | Current Receptionist placeholder and appointment status contracts | Distinct authorized check-in producer unavailable. Doctor consultation start is a separate operation. | Agree state model and canonical producer before implementation. Shared approval required. |
| D04 Medium | Shared team | Patient directory, clinic services and Doctor eligibility | Canonical consultation-type catalog and eligibility projection absent in inspected source/catalog. | Define contract and evidence. Shared approval required. |

| D05 Medium | Doctor + database | public/doctor/consultations.php, complete_doctor_consultation, publish_doctor_consultation_version and appointment_event | Initial publication completes the appointment but supplies no Patient inbox event in the inspected hosted path. Amendments have an explicit event branch. | Confirm the intended first-publication notification contract, then implement and verify it with approval. |

No Critical defect was confirmed within the inspected evidence. No other severity findings are implied by successful reads.

| Open evidence / severity if required | Owner | Required acceptance |
|---|---|---|
| Genuine publication and prescription / High | Doctor | Publish a genuine owned encounter and verify safe Patient output and notification linkage. |
| SUP001 response and status / Medium | Administrator | Authorized inbox view, approved genuine reply/status change and Patient read-back. |
| Staff runtime and UI coverage / High | Role owners and Auth | Read-only sessions for Doctor and Administrator. Receptionist follows contract integration. Check browser errors, mobile layouts and shared navigation. |
| Permanent trusted registration / High | Infrastructure | Install the accepted app commit and scoped provisioning credential through the approved runtime, then verify restart. |
| Reminder notification delivery / Medium | Operations and Patient | Observe a genuine eligible appointment produce one correctly linked notice. |
| Coursework compliance / unclassified | Submission owner | Obtain official brief and approved SRS and reconcile M11 evidence. |

Whether a separate Administrator clinic-management UI is required remains an official SRS question. No authenticated live publication was performed.
