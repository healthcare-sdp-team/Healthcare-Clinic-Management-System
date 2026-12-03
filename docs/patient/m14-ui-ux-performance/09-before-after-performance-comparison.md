# 09 — Before / After Performance Comparison
- **Mocked/Unit Verification:** `tests/m14-m15-ui-and-perf.php` verified `getUnreadNotificationCount()` deduplicates repeated reads (`2 -> 1` call) and invalidates on `markAllNotificationsAsRead()`; `getDoctors()` + `getDoctorByCode()` share `1` call; `getEligibleClinicServices()` deduplicates repeated reads (`2 -> 1` call).
- **Hosted 5x Cold/Warm Comparison:** Pending interactive sign-in inside `127.0.0.1:9224`. Before/after hosted improvement percentages are not fabricated.
