# M11 Package E — Initial consultation notification

**M11.3G hosted status.** Exactly E deployed and was independently verified at ledger version 20261217000005. Genuine hosted publication remains pending. [Hosted deployment report](M11_HOSTED_PACKAGE_E_DEPLOYMENT_REPORT.md)

## M11.3F verification

Two independent disposable publication transactions overlapped. PostgreSQL observed the second waiting on a lock. It rejected the stale attempt with SQLSTATE 40001. The winner left one published version, one completion/history event, and one unread consultation notice for the owning Patient. The amendment and controlled rollback cases also passed again. See [final pre-deployment verification](M11_FINAL_PRE_DEPLOYMENT_VERIFICATION.md).

Candidate [20261217000005_initial_consultation_notification.sql](../shared-migration-candidates/20261217000005_initial_consultation_notification.sql), SHA-256 `cf889d06cc4549183a36323df0f0cf455b68449e6be7e1dfed2c9f0912335306`. It is outside the automatically discovered migration directory. Review target is healthcare-development (`xkpikqcytpfjezzgaxgf`).

Hosted publication body hash after CR removal was `ab3231f363398b2a9a4690b826e10069`, equal to the isolated publisher. The migration checks that fingerprint, owner postgres, SECURITY DEFINER, empty search path and authenticated-only application execute ACL. CREATE OR REPLACE preserves signature, owner and grants. Initial publication uses the appointment Patient profile's account, existing notify helper and recipient/event uniqueness. Its key is consultation_version plus version UUID and the reference is the consultation UUID. Notification failure aborts the first publication transaction. Amendment behavior and history are retained. No historical notices are generated. Patient inbox rendering labels the new category and uses the existing owned Consultation Details destination.

Rollback-only synthetic tests against the existing isolated database verified the canonical initial and amendment events, recipient and consultation identity, completion history, stale retry, other-Doctor rejection, foreign Patient rejection, private-note exclusion and rollback on a controlled notification insert error. The existing inbox navigation suite passed 7/7. Concurrent invocation was not scheduled in this run. The publisher serializes by Doctor and rechecks the locked version before updating.

Preflight after Doctor and database owner review: verify target, ledger, filename/hash, procedure body and ACL, the current notify helper, uniqueness and existing Patient route. Request explicit approval for this one candidate and exact deployment operation. Rehearse the single delta and check signature/security, producer and consumer before release. For recovery prepare a new forward change restoring the original reviewed publisher body. Leave already published visits, appointment history and notices intact. No hosted migration, clinical data or authenticated browser acceptance occurred.
