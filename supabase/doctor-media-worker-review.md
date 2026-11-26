# Phase 5 trusted media migration review

## Release boundary

Apply the migration and disable script only to a fresh disposable environment for review. No shared-project migration, login, secret provisioning, scheduler or web route is part of this preparation. The application can continue submitting corrections without evidence using the existing public RPC.

The exact forward SQL is in [the Phase 5 migration](migrations/20261127000000_prepare_doctor_media_worker.sql). The previous Doctor migrations are prerequisites.

## Hosted migration crosswalk

The read-only hosted history identifies the seven Doctor migrations by filename stem. Authentication versions already match. The crosswalk below is the release mapping. Do not rename tracked files or repair hosted history as part of this change.

| Repository version | Hosted version | Migration |
|---|---|---|
| 20261124000000 | 20261124000000 | create_authentication_foundation |
| 20261124000001 | 20261124000001 | enable_staff_first_login_password_change |
| 20261126000000 | 20261125113021 | create_doctor_shared_foundation |
| 20261126000001 | 20261125113027 | create_doctor_clinical_foundation |
| 20261126000002 | 20261125113034 | add_profile_and_availability_workflows |
| 20261126000003 | 20261125113040 | add_appointment_and_consultation_workflows |
| 20261126000004 | 20261125113045 | configure_doctor_storage |
| 20261126000005 | 20261125113050 | add_doctor_integration_projections |
| 20261126000006 | 20261125113058 | apply_approved_doctor_rules |
| 20261127000000 | Pending explicit approval | prepare_doctor_media_worker |

After approval, use a disposable release checkout and give its seven historical migration copies the mapped hosted version prefixes. Keep the two Auth prefixes and the new prefix as written. Verify the hosted function signatures, migration names, bucket settings and Storage policies again. Compare the known hosted dependencies to the repository definitions before deployment. Run the linked CLI migration list and dry run from the release checkout. The dry run must show only the reviewed Phase 5 migration. If it proposes history repair or historical replays, stop and resolve that difference separately. The hosted project has not been linked or changed by this preparation. The Supabase CLI was unavailable during authoring, so the reviewed file was prepared locally with the explicit version above.

## Database changes

| Object | Responsibility |
|---|---|
| `doctor_media_private.operations` | Bind operation UUID, authenticated account and Auth session to action, version and SHA-256 intent. Track expiry and durable result. |
| `doctor_media_private.objects` | Reserve non-reusable keys and file slots, record MIME, byte count and digest, seal verified uploads and queue retired or unlinked keys. |
| `doctor_media_worker` | Dedicated NOLOGIN group role, no RLS bypass, schema usage and execution of eight bridge functions. No new table or direct internal function grants. |
| `reserve`, `begin_upload`, `finish_upload` | Validate action and manifest, allocate keys and lock the operation while the worker writes and verifies Storage bytes. |
| `commit_operation`, `operation_result` | Validate identity and intent, apply the existing authorised operations, preserve the committed result for response recovery and keep reads scoped to the original live session. |
| `expire_operations`, `next_cleanup`, `finish_cleanup` | Queue expired files, lock a candidate, verify references and record idempotent deletion/retry state. |
| `set_actor`, `storage_matches`, `intent`, `is_linked` | Private helpers. Worker cannot execute them directly. |
| `doctor_internal.verified_object` | Preserve the native Storage-owner check. Accept a matching staged worker row only under the active private commit operation and verify actual Storage MIME and size. |

The bridge uses fixed function search paths and restores the caller's Auth settings when bridge calls exit. It checks that the Auth session belongs to the verified actor and is live, then reuses Doctor role and application-access checks. The worker independently calls Supabase Auth to verify the access token before using its session claim and again before commit. Bridge identity arguments are trusted-worker inputs. A stolen worker database login would let an attacker exercise this interface with known live session identifiers. Keep that login isolated, use explicit SET ROLE and no other memberships or grants, and review effective privileges including PUBLIC before deployment.

Storage stays private. No Storage policy or owner metadata changes are proposed. A user JWT obeys the existing write restrictions. Supabase-generated S3 access keys cover all buckets and bypass RLS. The implementation uses a dedicated Supabase secret key in the isolated worker as a Storage credential. The underlying privilege is project-wide. Code-level bucket allowlisting limits normal calls and does not limit a stolen key. Use deployment secret management and provision the worker login and Storage secret separately after approval.

## Worker and runtime

The private worker consumes files from a future authenticated ingress. It exposes no public HTTP route. The ingress must use existing Doctor access and CSRF checks, validate the upload transport, bind the Phase 4 confirmation to the operation and pass only server-managed temporary paths. Use opaque operation UUIDs. No web route should accept client-supplied account IDs, Storage keys, local paths or unverified claims.

Worker environment names are `DOCTOR_MEDIA_DATABASE_DSN`, `DOCTOR_MEDIA_DATABASE_USER`, `DOCTOR_MEDIA_DATABASE_PASSWORD`, `DOCTOR_MEDIA_STORAGE_ORIGIN`, `DOCTOR_MEDIA_STORAGE_SECRET`, `DOCTOR_MEDIA_QPDF` and `DOCTOR_MEDIA_CLAMDSCAN`, plus the existing Supabase Auth URL and publishable key. Use a verified TLS database connection for hosted execution. Disable production error display and parameter capture. The cleanup entry point logs counts or a generic failure and should run as a supervised OS-scheduled job, once the deployment environment and cadence have been approved.

PHP 8.2 CLI has Fileinfo and cURL. The local XAMPP GD, pgsql and PDO PostgreSQL extensions can be enabled per process. The installed deployment runtime has not been verified. GD decodes JPEG, PNG and WebP with a provisional 16-megapixel decoded resource budget and re-encodes avatars. The existing 5 MiB and 10 MiB byte caps remain in force. Review memory budget and decoder compatibility before deployment. qpdf in check mode validates PDF structure. Evidence requires a working ClamAV daemon and `clamdscan --fdpass` with a local socket. Missing tools, scan failure or timeout prevent evidence upload. qpdf and ClamAV are open-source tool proposals. Installation, licensed dependency review if applicable, patching, signatures, runtime memory and operational cost were not provisioned. The tested local runtime did not have those tools on PATH.

## Failure and cleanup behaviour

The worker validates all files before reserving an operation. Each create-only Storage upload is read back and checked by byte count and SHA-256 before the bridge seals it. Only a sealed manifest can commit. The bridge serialises on the operation, takes the existing Doctor advisory lock before profile row work, and invokes the authorised picture routine or submits and links correction evidence in a single transaction. The request and its audit events roll back if attaching fails. Storage writes remain separate; a failed transaction leaves a staged object eligible for future reconciliation.

If the response is lost, the same active Doctor session can query the durable operation result or repeat the identical operation. An expired operation cannot commit. Its files are queued after a two-minute grace period. After a picture reference changes successfully, the retired key is queued in the same transaction. The cleanup worker locks each candidate and checks both applicable reference types before deletion. A failed deletion retries after five minutes. A second check/delete after ten minutes helps reconcile delayed Storage writes or lost delete responses. Keys are never recycled and linked evidence is never selected for automatic cleanup. Independent Storage failures beyond the retry window require an operator reconciliation of ledger and Storage API inventory before deleting any object.

## Disable and recovery

Pause the ingress and worker scheduler. Let active private transactions settle and reconcile any ambiguous results. Deploy [the reviewed disable SQL](rollback/doctor-media-disable.sql) as an explicit change if rollback is required. It removes worker execution and restores the previous `verified_object` body. It retains the ledger, audit records and all committed profile/evidence references. Existing read policies continue to authorise linked objects by reference. Do not delete objects or drop ledger tables during rollback. Pending cleanup remains operator-managed until the bridge resumes. Re-enable using a reviewed forward fix that restores the verifier and explicit grants, since the original creation migration is not a re-enable script. Never delete Storage metadata rows in place of the Storage API.

## Reproducible checks

Run `tests/doctor-media-database.php` with PHP pgsql and `DOCTOR_MEDIA_TEST_PORT` against a new disposable PostgreSQL 17 cluster bound to 127.0.0.1. It applies the repository migration chain with minimal Auth/Storage metadata shims. To include worker HTTP tests, run `tests/fixtures/doctor-media-storage.php` as a local PHP test-server router with the same port setting and a fresh temporary `doctor-media-test-*` directory in `DOCTOR_MEDIA_TEST_OBJECTS`. Point `DOCTOR_MEDIA_TEST_STORAGE_ORIGIN` and `SUPABASE_URL` to that loopback server, set a dummy publishable-key-shaped value, and enable PDO PostgreSQL and GD as well. The loopback fixture deliberately persists an upload before returning a failure response. Never use the fixture router with real credentials or a shared database.

Run `tests/doctor-media-validation.php` with PHP GD and Fileinfo. The hosted private upload/download, real PDF structural check, malware scan, worker scheduler, authenticated profile regression and browser/accessibility matrix remain separate acceptance checks.

## Release coordination

- Project owner confirms the target ref, a completed backup or PITR window that covers the proposed release, who can restore, and a named person to stop the release if a check fails. In the Supabase Dashboard, open the verified project, then **Database → Backups**. Record the latest completed backup time and status or the available PITR restore interval. The disable SQL is an application-level rollback and does not establish that point-in-time recovery is available.
- Ask all affected team members whether their unpublished migrations change `doctor_internal.verified_object`, `replace_validated_doctor_picture`, `attach_validated_correction_evidence`, `submit_doctor_profile_correction`, `review_doctor_profile_correction`, Auth session/account checks, Doctor profile or correction tables, or Storage policies. Confirm outstanding Admin review integration and the absence of competing migration execution in the agreed window.
- Propose 18:30–19:00 Asia/Colombo on a team-agreed weekday, with the owner available for preflight and post-checks. Confirm the date and low-traffic window with the team. Keep the isolated new worker and cleanup scheduler stopped during the schema-only release.
- From the repository root, run `& ./supabase/prepare-phase5-release.ps1` to prepare the temporary release checkout. It checks the exact approved migration SHA-256 and copies only the explicitly mapped migrations. The canonical files are untouched. Install the official npm CLI in a separate temporary prefix. Run CLI v3 `init`, `link --project-ref xkpikqcytpfjezzgaxgf`, `migration list --remote`, and `db push --remote --dry-run` in that release checkout. Treat any role, seed, or migration other than the reviewed Phase 5 file as a blocker. Use the normal CLI sign-in or securely injected environment credentials.

## Credential lifecycle and scheduler proposal

Provisioning and enabling the scheduler require separate approval. Use an isolated service account and process with a worker-only secret store, verified TLS, a dedicated PostgreSQL login with the ability to `SET ROLE doctor_media_worker`, and the separate Storage secret. Confirm the actual login has no unrelated grants or roles. Check environment visibility from the web service account, outbound access to the verified Supabase project and scanner socket, and worker-owned temporary files with restricted permissions and no shared writable location. Review PHP memory and wall-clock limits using the 16 MP decoded boundary and three maximum-size files.

For rotation, pause new operations, drain in-flight work, issue replacement credentials through secret management, validate the replacement in the approved environment, switch the worker, then revoke the retired credentials. For suspected disclosure, disable ingress and cleanup, revoke the affected Storage secret or database login/membership promptly, and reconcile open operations and committed references before restarting. The PostgreSQL role cannot restrict permissions carried by the independent Storage secret.

Proposed cleanup scheduling is a single-instance service with a **five-minute delay after completion**, running the existing CLI entry point under the isolated worker identity. Use a systemd timer on an approved Linux host, or the deployment scheduler's equivalent. Prevent overlapping instances and configure a bounded service timeout consistent with the 20-candidate batch and 30-second per-call timeout. Log counts and exit status only. Alert on repeated failures or increasing overdue cleanup backlog. Current code expires operations after 30 minutes, waits a two-minute grace period before queuing, retries failed deletions after five minutes, and schedules a second check/delete ten minutes after the first success. Suspend scheduling and reconcile candidate references before retrying if the worker is interrupted or the backlog grows. No scheduler is enabled by this preparation.

## Local UI preview and browser checklist

Set `DOCTOR_MEDIA_LOCAL_PREVIEW=1` only in the local loopback PHP development server. The preview requires the PHP development server, a loopback request, and a loopback Host header. Existing authentication still gates the Profile page. The native inputs have no submission names or upload routes. The photo uses an in-browser object URL, and supporting document selection is separate from the submitted correction form. Selection, metadata, validation feedback, and removal can be reviewed with synthetic files.

At 360, 768, 1024 and 1440 CSS pixels, use browser responsive mode at 100% zoom. Check the Sidebar/Topbar, Profile information cards, and that any horizontal scroll is confined to the correction history table. Tab and Shift+Tab through the file controls and remove buttons. Confirm every input has a spoken label and hint, focus remains visible, and removal returns focus to the chooser. Select a JPEG/PNG/WebP image and verify its preview, then remove it. Select three synthetic evidence files, attempt a fourth, and verify that the prior selection persists with a status announcement. Verify that selecting a file generates no upload request in the Network panel. Repeat true upload, version conflict, removal confirmation and private download checks after authorised integration.

## Isolated HTTP ingress

The web application forwards submitted multipart files and the verified user's token through `DoctorMediaGateway` to `supabase/workers/doctor-media-http.php`. Bind the latter to a private IPv4 loopback listener in a separate PHP process or pool outside the application document root. Route exactly `POST /doctor-media` to that script, forward the Authorization header, and keep network listeners and privileged credentials out of the public application process. Do not use the PHP development server for production. Turn off request-body and header logging on both sides. The worker rejects any non-loopback source, wrong route, missing bearer or incorrect ingress key.

The web process needs `DOCTOR_MEDIA_WORKER_ORIGIN=http://127.0.0.1:<port>` and `DOCTOR_MEDIA_INGRESS_SECRET`. Use a random secret of at least 32 characters, provided through secret management to both processes. Only the isolated worker receives the Storage secret or worker database login. Both processes independently require `DOCTOR_MEDIA_PICTURE_ENABLED=1` before picture writes and `DOCTOR_MEDIA_EVIDENCE_ENABLED=1` before evidence writes. The flags default off. Enable only after the relevant worker path, database migration, dependencies, monitoring and appropriate login access have been verified. Evidence must stay off until both supported content validation and real scanner behaviour have passed.

Set upload body, request and FastCGI timeouts deliberately in both processes. Permit at least four upload slots at PHP level so the application can reject a fourth evidence file instead of PHP truncating it to three. Support at least 10 MiB per file and more than 30 MiB per multipart request. The application and worker enforce the actual caps. Use worker-owned restricted temporary directories and disable error display. Rotate the ingress secret in both processes while traffic is drained, separately from Storage and database credentials. The CLI cleanup process and its schedule remain separate from public traffic.

The optional disposable gateway test mode runs the worker HTTP entry point on a separate loopback port with synthetic secrets and the existing Storage/Auth shim. Supply its fixture-only database login name `doctor_media_fixture_login` and PostgreSQL connection round trip. The test creates that login only in the disposable cluster, verifies multipart transfer and replay, and deliberately leaves the scanner absent to assert that evidence does not create a request. Never run that test against a hosted project.

If CLI linking falls back to IPv6, open the verified project's Dashboard **Connect → Session pooler**, select the **Session** mode on port **5432**, and verify IPv4 reachability from the release environment. An authorised owner can provide a CLI session permitted to read `database_pooling_config_read` and migration metadata, or run the linked CLI dry run from an authorised IPv6-capable environment. Do not share the connection string or database password in chat. Confirm recovery separately in **Database → Backups**, including latest completed backup or usable PITR interval and the authorised restore operator.
