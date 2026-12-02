# M13.1 — Existing Issues Audit

1. **Forgot Password Link (`404`):** `app/views/auth/login.php` links to `/auth/forgot-password.php`, which did not exist. `public/auth/callback.php` only accepted `signup` and `email` token types (`recovery` was rejected).
2. **Inconsistent Success/Error Feedback:** Patient actions (`book-appointment.php`, `appointment-details.php`, `notifications.php`, `profile.php`) used separate ad-hoc session keys and inline banners without a unified toast/modal feedback contract or global logout confirmation.
3. **Notification Summary Layout & Dashboard Logout:** `.patient-notification-summary` in `public/assets/css/patient.css` used 2 columns instead of 3 on desktop; `public/patient/index.php` rendered a duplicate `.patient-logout` block below the cards in addition to the topbar logout form.
4. **Disabled Feature Flags:** `PatientService::isProfileEditingEnabled()` and `public/patient/notifications.php` check `getenv(...) === '1'`. Passing `'true'` left both features disabled on `localhost:8000`.
