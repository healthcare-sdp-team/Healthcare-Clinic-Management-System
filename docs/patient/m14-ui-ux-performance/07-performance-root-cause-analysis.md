# 07 — Performance Root Cause Analysis
1. Shared `AuthService::current()` executes 3 sequential Supabase calls per request (`/auth/v1/user`, `/rest/v1/user_accounts`, `/rest/v1/rpc/has_application_access`) — kept intact for security.
2. `PatientService::getUnreadNotificationCount()`, `getDoctors()` (used by `getDoctorByCode()`), and `getEligibleClinicServices()` lacked request-scoped memoization.
3. No immediate visual progress indicator existed on internal navigation.
