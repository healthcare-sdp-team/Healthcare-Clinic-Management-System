# M11.4F F-02 Shared Auth Session Clear Correction

- **Original Defect:** Double invocation of `AuthService::clear()` (or calling `clear()` without an active PHP session) emitted `PHP Warning: session_destroy(): Trying to destroy uninitialized session in app/services/auth-service.php on line 380`.
- **Root Cause:** `AuthService::clear()` unconditionally called `setcookie(...)` and `session_destroy()` without checking `session_status() === PHP_SESSION_ACTIVE` or `!headers_sent()`.
- **Implemented Correction (`app/services/auth-service.php`):**
  - Clears `$_SESSION = []` unconditionally.
  - Returns early if `session_status() !== PHP_SESSION_ACTIVE`.
  - Guards `setcookie(...)` with `if (ini_get('session.use_cookies') && !headers_sent())`, preserving all existing cookie attributes (`expires`, `path`, `secure`, `httponly => true`, `samesite => 'Lax'`).
  - Calls `session_destroy()` only when a PHP session is active.
- **Preserved Contracts:** Logout redirects, CSRF verification, account status checks, first-login enforcement, password-session-floor, session revocation, and role authorization remain unchanged.
