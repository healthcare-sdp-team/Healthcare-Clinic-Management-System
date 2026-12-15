# M11.4F F-04 Integrated Runtime Report

Verified in `review/m11-4f-system-defect-corrections` via `php tests/m11-shared-foundation.php` and `node tests/fixtures/patient-profile-regression.cjs --navy-review --browser`:

- **Shared Foundation:** 31/31 assertions passed (silent imports, canonical `theme.css` SHA-256 `FBBCA05C57EA606C837EEDCEAA36553F33CE2544E7498F26F073F024F797CE74`, allowlisted assets, single logout confirmation).
- **Patient HTTP + Browser:** 26/26 mock-backed HTTP assertions + 16/16 existing Patient HTTP smoke + 8 Chromium workflow/viewport checks passed.
- **Four-Role Navy Browser:** 7 route guards, 9 PDF assertions, 12 Receptionist routes (`index.php`..`time-off.php` 200, `inquiry.php` 404), 24 responsive checks (4 roles × 6 widths, 0 overflow), 4 sidebar accessibility checks, 12 token propagation/restoration runs, 2 Doctor profile script checks, 2 logout open/cancel checks, and Patient computed-style parity passed.
- **Browser Automation Strategy:** `chrome_devtools` MCP attachment to the user's personal Chrome profile was unavailable (`DevToolsActivePort` missing); automated verification used headless Chromium with an isolated temporary profile bound to loopback (`127.0.0.1`).
