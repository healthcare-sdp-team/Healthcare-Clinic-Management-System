# M11.4F remaining defect approval requests

| Defect and evidence | Proposed owner-controlled next step |
|---|---|
| Historical Doctor media clean-install failure. Prior disposable PostgreSQL 17.12 install failed at statement 15 in `supabase/migrations/20261127000000_prepare_doctor_media_worker.sql`. The install role lacked SET permission for claim settings in `doctor_media_private.reserve`. | Doctor and DB approve a narrowly authorized install step or a separately specified compatible remedy. Test fresh install, claim isolation and scoped grants. Any production provisioning change needs separate rollout approval. Preserve historical SQL. |
| Shared Auth repeat-clear warning. Historical disposable double invocation of `AuthService::clear()` in `app/services/auth-service.php` found unconditional session destruction could warn after the first clear. | Shared Auth approves an active-session guard and exact affected tests. Validate cookie expiry, revocation, redirects, active and inactive sessions, and repeated logout in isolation before rollout. |
| Historical Administrator overflow at 390px and 768px. M11.4D mock did not reproduce it. Related source is `app/views/admin/admin_dashboard.php`, `public/assets/css/admin_dashboard.css` and the shared table renderer. | Administrator and Shared UI approve read-only reproduction with the same populated data and CSS provenance. Capture actual first overflowing element before deciding the smallest correction. Preserve required fields and internal scrolling at six widths. |
| Production-only Doctor JS or PDF defect status | Doctor D-01 profile/preview and Administrator/Receptionist PDF passed mock checks. Owners verify the delivered branch/runtime after integration. Any newly reproduced defect needs precise scope and approval. |

M11.4F implementation is pending these approvals. See the existing M11.4B confirmed defect analysis for full historical evidence.
