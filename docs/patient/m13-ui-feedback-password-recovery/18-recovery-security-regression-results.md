# M13.2 — Recovery Security & Regression Results

- **PHP Syntax Lint (`php -l`):** `105/105` passed (`0` errors).
- **`tests/m13-feedback-and-recovery.php`:** `18/18` passed (including `M13-REC-02b` verifying `/auth/v1/recover?redirect_to=http%3A%2F%2Flocalhost%3A8000%2Fauth%2Fcallback.php` query string and `M13-REC-02c` rejecting `http://localhost:3000/auth/callback.php`).
- **Existing Patient & Registration Suites:** `69/69` passed (`16` bulk notifications, `12` profile edit, `7` PAT-REQ-14, `6` profile cache, `28` mocked registration).
- **Previous M13.1 CDP Exit Code 1 Cause:** All 21/21 browser assertions passed; Node exited with `1` only because `fs.rmSync(profileDir)` ran immediately after `chrome.kill()` before Windows released the temp directory handle. Fixed in `verify-m13-ui-cdp.mjs` with a 500ms settle delay and `try/catch`.
