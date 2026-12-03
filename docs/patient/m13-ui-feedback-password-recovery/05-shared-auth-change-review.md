# M13.7 — Shared Auth Change Review (Pending Shared Auth Owner Approval)

Existing shared Auth files (`public/auth/callback.php`, `app/services/supabase-client.php`, `public/auth/login.php`, `app/views/auth/login.php`, `app/services/auth-service.php`) were **NOT** modified in this pass.

## Minimal Proposed Shared Auth Diffs

### 1. `app/services/supabase-client.php`
Add 4 helper methods for Supabase Auth recovery:
- `sendPasswordRecoveryEmail(string $email, string $redirectTo): void` (`POST /auth/v1/recover`)
- `verifyRecoveryTokenHash(#[SensitiveParameter] string $tokenHash): array` (`POST /auth/v1/verify`, `type: 'recovery'`)
- `updateUserPassword(#[SensitiveParameter] string $accessToken, #[SensitiveParameter] string $newPassword): void` (`PUT /auth/v1/user`)
- `signOutSession(#[SensitiveParameter] string $accessToken): void` (`POST /auth/v1/logout?scope=global`)

### 2. `public/auth/callback.php`
- Extend `$allowedTypes` from `['signup', 'email']` to `['signup', 'email', 'recovery']`.
- On `POST` when `$pending['type'] === 'recovery'`:
  - Call `(new PasswordRecoveryService())->verifyRecoveryToken($pending['token_hash'])`.
  - `session_regenerate_id(true)`, store `$_SESSION['password_recovery']`, and `authRedirect('/auth/reset-password.php')`.
  - Never set `$_SESSION['auth']`.
  - Preserve existing `signup` / `email` behavior unchanged.
