# M11.4B security and infrastructure dependencies

| Control or dependency | Existing evidence | Closure and owner |
|---|---|---|
| Role, session and CSRF | Shared auth guard and RPC checks; authenticated cross-role 403 and foreign Doctor record 404 already verified | Keep code paths unchanged through adoption. Run existing Auth harness, representative unauthorized reads and one-submit/replay tests in disposable fixtures. Shared Auth owner. |
| Ownership, RLS and private clinical fields | Patient-owned records, assigned Doctor scope, clinic-scoped Receptionist, approved Admin scope and hosted RLS/ACL inspections | Verify reverse Patient isolation with second existing authorized Patient, foreign Doctor and Receptionist clinic scope with approved fixtures. Shared UI renders projected fields only. DB/role owners. |
| Output and data boundaries | Common renderers include raw trusted content slots; binary import leak confirmed | Escape text and attributes, restrict asset keys/links, guard trusted markup composition, require zero-output imports. Preserve CSRF and do not expose account metadata, credentials, clinical notes or administrative links via generic configuration. |
| Trusted registration | Hosted-backed runtime probe found provisioning configuration absent; prior temporary evidence only | Operations and Auth owners choose permanent runtime and persistent secret storage, then schedule controlled restart and verify trusted registration without revealing secrets. Mailbox ownership and recovery capability require separate owner validation. |
| Reminder availability | Scheduler active, latest run succeeded, zero genuine reminder notices | Await natural eligible appointment and inspect recipient notice/dedup read-only. No manual scheduler call. |
| Clinical acceptance | No genuine published data, no shared Doctor assignment for APT038 | Obtain an already-authorized overlapping Doctor and Patient appointment or separately approve a controlled scenario. Verify published version, prescription visibility, note isolation and expected clinical notice. |
| Receptionist release | G hosted and local owner review commit available | Owner chooses destination branch/runtime, adopts patch, provides existing authorized Receptionist context, and completes clinic scoping and all-route verification. |
| Clean installation | Historical Doctor media migration permission blocker | Doctor/DB owner agrees to least-privilege, isolation-preserving remediation and clean disposable rehearsal. |
| Retention | Synthetic account cleanup and audit history decisions remain open | Data owners approve scope, retention and evidence handling separately. No cleanup implied. |

No production data, privileges, accounts, deployment configuration or protected sessions were changed in this audit.
