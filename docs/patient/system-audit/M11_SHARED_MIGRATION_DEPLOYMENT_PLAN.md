# M11 shared deployment approval

Target healthcare-development (`xkpikqcytpfjezzgaxgf`). Read-only start and end checks found 24 versions through 20261217000004. 20261205000000 belongs to Patient services and availability. Existing tracked M10 A–D SQL byte hashes match their reviewed checksums. Hosted statement-array hashes are a separate ledger fingerprint and cannot establish raw source-file byte identity.

| Order | Review-only candidate | SHA-256 | Required review before separate hosted operation approval |
|---|---|---|---|
| E | [20261217000005_initial_consultation_notification.sql](../shared-migration-candidates/20261217000005_initial_consultation_notification.sql) | `cf889d06cc4549183a36323df0f0cf455b68449e6be7e1dfed2c9f0912335306` | Doctor and database review exact publisher body/ACL, helper, deduplication and rollback semantics. |
| F | [20261217000006_consultation_types.sql](../shared-migration-candidates/20261217000006_consultation_types.sql) | `23414150ccd211a9fe96c5f442280d62479d11cafca6d16f1bd0541e9062f20e` | Database, Administrator, Doctor and clinic assignment owners confirm catalog, scopes and activation. Keep flag off through preflight. |
| G | [20261217000007_receptionist_canonical_integration.sql](../shared-migration-candidates/20261217000007_receptionist_canonical_integration.sql) | `67be23475cfb1bcbd708a95aed072bc7389039e716367751aed879ff248acf64` | Receptionist, Administrator, Doctor and database owners review exact SQL, patch, inherited RPCs, assignment and check-in policy and route acceptance. |

For each candidate recheck the project and version allocation, review the LF-byte hash, compare touched live functions and ACLs against the disposable baseline, and rehearse that one migration only. Request explicit hosted authorization to apply and register only that reviewed filename, hash and version to the named target through the approved migration workflow. Re-query ledger and definitions afterward. Do not run a bulk pending migration operation. See each package report for evidence, impact and forward recovery. None of the candidates was deployed.
