# 06–09 — Performance Investigation, Optimizations, and Comparison (M15)

## Root Causes Identified (M15.0)
1. **Per-Request Auth Overhead (Shared `AuthService::current()`):** Every Patient page invokes `GET /auth/v1/user`, `GET /rest/v1/user_accounts`, and `POST /rest/v1/rpc/has_application_access` sequentially (3 round-trips to Supabase Cloud). Kept intact per security constraint (no shared Auth changes without separate approval).
2. **Missing Request-Scoped Deduplication in `PatientService`:** `getUnreadNotificationCount()`, `getDoctors()` (also used by `getDoctorByCode()`), and `getEligibleClinicServices()` were not memoized per request, risking duplicate Supabase HTTP calls if invoked multiple times within a single controller/shell lifecycle.
3. **Perceived Navigation Latency:** Navigating between PHP pages showed no immediate (<100 ms) visual feedback during Supabase Cloud round-trips.

## Implemented Optimizations (M15.1 & M15.2)
- **`app/services/patient-service.php`:** Added request-scoped memoization for `$cachedUnreadCount`, `$cachedDoctors`, and `$cachedEligibleServices`, with strict cache invalidation in `markNotificationAsRead()` and `markAllNotificationsAsRead()`. Verified in `tests/m14-m15-ui-and-perf.php` (`M15-PERF-01`..`04`).
- **`app/views/patient/shell.php` & `public/assets/css/patient.css`:** Added lightweight `.patient-nav-progress` top bar (`#2563EB` -> `#0D9488`) triggering immediately on internal navigation links and valid form submits, cleared on `pageshow`/`pagehide`, with `prefers-reduced-motion` support.
- **All 10 Patient Controllers:** Verified all 10 routes pass `$patientService ?? null` (and `$patientName` where loaded) to `renderPatientLayout()` so the shell reuses the existing `PatientService` instance and profile/unread caches.

## Before/After Hosted Benchmark Status
- Hosted 5x cold/warm browser timing per route requires an authenticated session inside `127.0.0.1:9224` (not yet logged in during this run; measurements are **not fabricated**).
- Local mocked HTTP & unit verification passed (`patient-profile-regression.cjs` 42/42, `m14-m15-ui-and-perf.php` 13/13).
