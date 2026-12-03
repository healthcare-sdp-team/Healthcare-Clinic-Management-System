# 08 — Performance Optimization Report
- Added request-scoped memoization for `getUnreadNotificationCount()`, `getDoctors()`, and `getEligibleClinicServices()` in `app/services/patient-service.php`, with strict cache invalidation on `markNotificationAsRead()` and `markAllNotificationsAsRead()` (including uncertain `SupabaseException` catches).
- Added lightweight `.patient-nav-progress` top bar in `app/views/patient/shell.php` + `public/assets/css/patient.css` triggering immediately on internal navigation and valid form submits, cleared on `pageshow` / `pagehide`.
- Verified via `tests/m14-m15-ui-and-perf.php` (`13/13` passed) and `tests/pat-profile-cache-security.php` (`6/6` passed).
