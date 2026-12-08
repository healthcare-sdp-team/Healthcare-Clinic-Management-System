# M11.4F F-04 Doctor JavaScript Verification

Fresh headless Chromium verification on `review/m11-4f-system-defect-corrections` (`--navy-review --browser`):

- `/doctor/profile.php`: `one tag, one request, zero uncaught errors` (`doctor-profile.js` registered once via allowlist, zero `DP_BOOT` redeclaration).
- `/doctor/profile-public-preview.php`: `one tag, one request, zero uncaught errors`.
