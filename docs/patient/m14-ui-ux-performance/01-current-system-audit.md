# 01 — Current System Audit (M14.0)

## Scope Inspected
- **10 Patient Pages:** `public/patient/index.php`, `doctors.php`, `doctor-profile.php`, `book-appointment.php`, `appointments.php`, `appointment-details.php`, `notifications.php`, `consultations.php`, `consultation-details.php`, `profile.php`.
- **Patient Shell & CSS:** `app/views/patient/shell.php`, `public/assets/css/patient.css`, `public/assets/css/patient-feedback.css`.
- **Patient Auth & Recovery Views:** `public/auth/login.php`, `register.php`, `forgot-password.php`, `reset-password.php`, `callback.php`, `complete-registration.php`.

## Key Findings
1. **Sidebar & Visual Hierarchy:** Prior Patient portal inherited the light sidebar (`#F1F5F9`/`#FFFFFF`) from `layout.css`, reducing visual separation between navigation and the `#F8FAFC` content workspace.
2. **Card & Surface Consistency:** Cards mixed legacy `.card` and `.ui-card` rules with inconsistent hover states and shadow depth.
3. **Navigation Feedback:** Navigating between PHP-rendered Patient pages gave no immediate (<100 ms) visual progress indicator while waiting for hosted Supabase REST/RPC round-trips.
4. **Performance Architecture:** Each Patient page runs `AuthService::requireRole('patient')` (3 sequential Supabase calls: `/auth/v1/user`, `/rest/v1/user_accounts`, `/rest/v1/rpc/has_application_access`) plus `PatientService` queries. Within `PatientService`, `getUnreadNotificationCount()`, `getDoctors()`, and `getEligibleClinicServices()` lacked request-scoped memoization.
5. **Hosted Baseline Status:** Auth/Recovery before screenshots were captured at `1440x900` (`auth-login-1440.png`, `auth-register-1440.png`, `auth-forgot-1440.png`, `auth-callback-expired-1440.png`), and live `Find Doctors` UI was observed in the user's authenticated screenshot (`Ram`). Automated 5x cold/warm hosted measurements on `127.0.0.1:9224` remain pending interactive login inside the dedicated CDP Chrome window.
