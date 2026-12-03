# 04 — Proposed Implementation and Security Review

## Proposed Shared-Auth Diff (Awaiting Approval)
1. **`app/services/login-limiter.php`:** Add `public static function clear(string $email): void` to remove/reset the rate-limit state file for an email after a confirmed password reset.
2. **`app/services/password-recovery-service.php`:** Capture normalized `email` in `verifyRecoveryToken()` return array (session-only, never rendered in HTML).
3. **`public/auth/reset-password.php`:** After `$service->resetPassword(...)` succeeds, call `LoginLimiter::clear($recoverySession['email'])` before redirecting to `/auth/login.php`.

## Security Review
- Does not weaken `LoginLimiter` against brute-force attacks (clearing happens **only** after a verified Supabase recovery `token_hash` + confirmed `PUT /auth/v1/user` password update).
- Preserves enumeration-safe generic login errors and existing CSRF/session isolation.
