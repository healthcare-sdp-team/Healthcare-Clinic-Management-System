# 13 — Shared-Scope Optimization Proposals (Awaiting Separate Approval)

Per strict scope rules, **no shared files (`auth-service.php`, `auth-guard.php`, `supabase-client.php`, or SQL migrations) have been modified**. Below are the exact proposed diffs, affected call sites, security equivalence analysis, and rollback plan for separate approval.

---

## Proposal 1 — Request-Scoped `SupabaseClient` Connection Reuse (`AuthService` -> `PatientService`)
- **Measured Bottleneck (`task-1526`):** `requireAccount()` in `app/middleware/auth-guard.php` creates a `SupabaseClient` that is discarded after returning `$account`. `new PatientService($account)` then creates a second `SupabaseClient`, paying an extra TCP+TLS handshake (`+37–88 ms` warm, up to `426 ms` cold).
- **Affected Call Sites:** `app/middleware/auth-guard.php` (`requireAccount`), `app/services/patient-service.php` (`__construct`), and Patient controllers passing `authGuardClient()`. Other roles (`doctor`, `admin`, `receptionist`) are untouched.
- **Proposed Diff (`app/middleware/auth-guard.php`):**
```diff
+function authGuardClient(?SupabaseClient $set = null): ?SupabaseClient
+{
+    static $client = null;
+    if ($set !== null) {
+        $client = $set;
+    }
+    return $client;
+}
+
 function requireAccount(?string $role = null, bool $api = false, bool $allowRestricted = false): array
 {
     AuthService::start();
     try {
-        $account = isset($_SESSION['auth'])
-            ? (new AuthService(SupabaseClient::fromEnvironment()))->current()
+        $client = SupabaseClient::fromEnvironment();
+        authGuardClient($client);
+        $account = isset($_SESSION['auth'])
+            ? (new AuthService($client))->current()
             : throw new AuthDenied();
```
- **Security Equivalence:** Zero change to TLS verification, headers, tokens, or multi-user isolation (request-scoped static resets per PHP request; no cross-request state; unit tests changing `SUPABASE_URL` mid-process are unaffected).

---

## Proposal 2 — Consolidate `user_accounts` + `has_application_access()` & Eliminate Redundant `login()` Identity Call
- **Measured Bottleneck (`task-1526`):**
  - Every authenticated request executes 3 sequential Auth calls (`831–2232 ms` total): `GET /auth/v1/user` (`436–1537 ms`), `GET /rest/v1/user_accounts` (`179–775 ms`), and `POST /rest/v1/rpc/has_application_access` (`167–228 ms`).
  - Sign In (`AuthService::login()`) executes `POST /auth/v1/token?grant_type=password` (which already returns `$tokens['user']`), then redundantly calls `GET /auth/v1/user`, `GET /rest/v1/user_accounts`, and `POST /rest/v1/rpc/has_application_access` before redirecting (`303`) to `/patient/index.php` where `requireAccount()` repeats all 3 calls.
- **No Cross-Request Auth Cache:** `GET /auth/v1/user` remains mandatory on every `AuthService::current()` request so revoked sessions, disabled accounts, and role changes take effect immediately.
- **Proposed SQL Migration (`supabase/migrations/20261203000001_combine_account_access_rpc.sql`):**
```sql
begin;

create or replace function public.get_authenticated_account_access()
returns table (
    id uuid,
    role text,
    status text,
    must_change_password boolean,
    has_access boolean
)
language sql
stable
security definer
set search_path = ''
as $$
    select
        account.id,
        account.role,
        account.status,
        account.must_change_password,
        (
            account.status = 'active'
            and not account.must_change_password
            and (
                account.password_session_floor is null
                or exists (
                    select 1
                    from auth.sessions as session
                    where session.user_id = account.id
                      and session.id::text = (select auth.jwt() ->> 'session_id')
                      and session.created_at >= account.password_session_floor
                )
            )
        ) as has_access
    from public.user_accounts as account
    where account.id = (select auth.uid());
$$;

revoke all on function public.get_authenticated_account_access() from public, anon, authenticated, service_role;
grant execute on function public.get_authenticated_account_access() to authenticated;

commit;
```
- **Proposed PHP Diff (`app/services/auth-service.php`):**
  1. In `login()`: pass verified `$tokens['user']` into `$this->account($state['access'], $tokens['user'])` so `login()` skips the duplicate `GET /auth/v1/user` immediately after password grant (`-450–1500 ms` on Sign In).
  2. In `account(string $access, ?array $verifiedIdentity = null)`: keep `GET /auth/v1/user` whenever `$verifiedIdentity === null` (`current()`), and replace the two sequential PostgREST requests (`user_accounts` + `has_application_access`) with one `POST /rest/v1/rpc/get_authenticated_account_access` call (`-170–240 ms` per request across all roles).
- **Migration & Rollback Plan:** Additive RPC only (`has_application_access()` stays intact for all existing RLS policies). Rollback is reverting `auth-service.php` + `DROP FUNCTION IF EXISTS public.get_authenticated_account_access();`.
- **Expected Savings:** `-210–390 ms` on every normal page load; `-650–1700 ms` on Sign In -> Dashboard.
