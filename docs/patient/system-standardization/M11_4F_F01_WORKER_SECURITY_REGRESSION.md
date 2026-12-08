# M11.4F F-01 Worker Security Regression

Executed in a rolled-back transaction on the clean-installed disposable PostgreSQL 17.12 database (`supabase_db_m11f-clean-install`), plus `php tests/doctor-media-validation.php`:

1. **RLS & Privilege Isolation:** Verified `relrowsecurity = true` on `doctor_media_private.operations` and `doctor_media_private.objects`, and `has_function_privilege(..., 'doctor_media_private.reserve(...)', 'EXECUTE') = false` for both `authenticated` and `anon`.
2. **Missing/Invalid Actor & Session:** `doctor_media_private.set_actor(gen_random_uuid(), gen_random_uuid())` raised `SQLSTATE 42501` (`Media operation not authorised`).
3. **Authorized Worker Execution:** `doctor_media_private.reserve(..., 'remove_picture', 1, 'null'::jsonb, '[]'::jsonb)` with valid `auth.users`, `auth.sessions`, `user_accounts`, and `doctor_profiles` returned `{"state": "open"}`.
4. **No JWT Claim Leakage:** `current_setting('request.jwt.claim.sub', true)` outside `reserve()` returned empty/null.
5. **Foreign Doctor Isolation:** `doctor_media_private.operation_result(...)` with a different Doctor actor raised `SQLSTATE 42501`.
6. **File Validation Suite:** `php tests/doctor-media-validation.php` passed (`PASS JPEG, PNG, WebP, content mismatch, unsafe names, truncated/empty/oversized files, 16 MP boundary and fail-closed evidence validation.`).
