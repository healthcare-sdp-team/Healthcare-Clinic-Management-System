# M11.4F F-02 Session Security Regression

Executed against `app/services/auth-service.php` in `review/m11-4f-system-defect-corrections`:

1. **`tests/m11-4f-auth-clear-regression.php` (29 passed, 0 failed):**
   - `AUTH-F02-01`..`04`: Clear without active PHP session, active session cleared once, repeated clear on already-cleared session, and repeated expired/idle `current()` guard calls all completed with **zero PHP warnings**.
   - `AUTH-F02-06`..`11`: Signed-out protected route (`401`), four-role login (`patient`, `doctor`, `admin`, `receptionist`), wrong-role denial (`403`), invalid CSRF rejection (`403`), double-logout/clear with cookie invalidation (`Max-Age=0`/`deleted`), and post-logout protected route denial (`401`).
   - `AUTH-F02-12`..`15`: Inactive account (`401`), revoked/expired JWT (`401`), staff first-login redirect (`/auth/password-required.php`), and server stderr check (zero `session_destroy()` warnings).
2. **`tests/auth-login-limiter-recovery.php` (16 passed, 0 failed):**
   - Verified rate limiting, lockout recovery, doctor login preservation, and recovery-only session redirects.
