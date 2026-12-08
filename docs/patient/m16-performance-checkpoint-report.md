# M16 — Patient Performance Checkpoint & Deferral Report

**Branch:** `feature/patient` (on top of `d5a1d1e22954cbe214ebc456941e6e6daff9c8e3`)
**Hosted Target:** `healthcare-patient-testing` (`npraiavmlofapoxbvzof`)
**Status:** **Performance Improvements Preserved — Further Performance Optimization DEFERRED** until mandatory coursework functionality is completed (next step: **M17 — Full Assignment Requirements Gap Audit**)

---

## 1. Preserved Improvements
- **Config E Frontend & Session Handling:**
  - Same-URL in-flight PJAX request coalescing (`activeNavUrl === targetUrl.href`, `0` duplicate/canceled requests on repeated clicks).
  - Immediate destination skeletons (`9.8 ms` feedback, `aria-busy` & live-region announcements, `prefers-reduced-motion`).
  - Latest-navigation-wins (`navSeq`), stale response rejection, unsaved form protection (`hasUnsavedFormChanges()`), and live-DOM `DocumentFragment` error recovery (`previousFragment`).
  - Safe GET `session_write_close()` on `appointments.php` and `book-appointment.php` (after `AuthService::csrf()` and `empty($_SESSION['patient_ui_flash'])`).
- **Consolidated Read-Only Patient Bundle RPCs (`20261203000004_patient_read_bundles_and_indexes.sql`, SHA-256 `129C59619FA42C494205766A08571C407800966B597436E12D4DD6EE68DD353E`):**
  - Deployed to `npraiavmlofapoxbvzof`: `get_patient_dashboard_bundle`, `get_patient_appointments_bundle`, `get_patient_appointment_detail_bundle`, `get_patient_notifications_bundle`, `get_patient_consultation_detail_bundle`, and partial index `notification_unread_recipient_idx`.
  - Strict `PGRST202` / `42883` fallback in `PatientService::callReadBundleRpc()`; no fallback on `401`, `403`, `42501`, `22023`, `5xx`, network errors, or malformed payloads.

---

## 2. Measured Performance & Connection Reuse Summary
- **5-Priority-Page Warm Median Average:** `2122 ms` (Config E) -> **`1364 ms`** (**`-35.7%`**):
  - `01-dashboard`: `1896 ms -> 1379 ms` (`-27.3%`, cold `1739 ms`, warm TTFB `1239 ms`)
  - `05-appointments`: `2290 ms -> 1339 ms` (`-41.5%`, cold `1480 ms`, warm TTFB `1180 ms`)
  - `06-appointment-details`: `2355 ms -> 1501 ms` (`-36.3%`, cold `1545 ms`, warm TTFB `1328 ms`)
  - `07-notifications`: `2147 ms -> 1317 ms` (`-38.7%`, cold `1457 ms`, warm TTFB `1128 ms`)
  - `09-consultation-details`: `1922 ms -> 1284 ms` (`-33.2%`, cold `1495 ms`, warm TTFB `1156 ms`)
- **PJAX & Duplicate Clicks:**
  - Immediate skeleton feedback: **`9.8 ms`**.
  - Completed PJAX navigation (`index.php` -> `appointments.php`): `2641 ms` -> **`1894 ms`** (`-28.3%`).
  - Repeated same-URL click (`120 ms` apart): **`1` request sent, `0` cancellations**.
- **Request Waterfall & Connection Reuse (`probe-bundle-waterfall.php`):**
  - Normal optimized route: **`3` sequential API requests** (`GET /auth/v1/user` `conn=1`, `POST /rest/v1/rpc/get_authenticated_account_access` `conn=0` / `tcp=0.0 ms` / `tls=0.0 ms`, `POST /rest/v1/rpc/get_patient_*_bundle` `conn=0` / `tcp=0.0 ms` / `tls=0.0 ms` in `178.8–198.1 ms`).
  - All 5 hosted RPCs executed (`HTTP 200`); `anon` (`HTTP 401`) and `service_role` (`HTTP 403`) rejected on all 5 RPCs.
- **Local Verification:** **`196/196`** assertions passed across all 11 mocked/local regression suites (`EXIT=0` on every suite), `125` PHP files (`0` errors), `14` JS/CJS files (`0` errors).

---

## 3. Remaining Limitations (Explicitly Recorded)
1. **Manual User Acceptance:** Manually navigated all 10 Patient pages — **Improved, but still slow**; further performance optimization is **DEFERRED** until mandatory coursework functionality is completed (starting with the **M17** gap audit).
2. **Unmet Targets:** Aspirational `< 500 ms` warm and `< 1000 ms` cold targets are not achieved over cross-region (`+05:30` -> `ap-northeast-1`) Supabase Cloud RTT.
3. **Dashboard Latency Spike:** Maximum observed warm Dashboard duration reached **`13,227 ms`** (`06-appointment-details` max `4,082 ms`).
4. **Appointment Details Empty Smoke:** `PAT006` currently has `0` active appointments in `npraiavmlofapoxbvzof`, so the `06-appointment-details` smoke test covered an empty/missing-reference state (`Appointment reference required`) rather than a populated real appointment workflow.
5. **Cross-Patient Hosted Authorization:** Live cross-patient appointment/notification tests remain incomplete (no secondary active Patient session used in hosted RPC probe).
6. **Non-Patient & Inactive Account Hosted Checks:** Tested locally in mocked suites (`13/13` `patient-read-bundles-mocked.php`), not executed live against hosted Supabase.
7. **`> 100` Appointments Pagination:** Keyset pagination (`has_more_appointments`) was tested locally only, not with `> 100` live hosted rows.
8. **Non-Interleaved Final Benchmark:** The final 5-page benchmark (`task-2722`) compared against the previously recorded Config E medians rather than an interleaved legacy run.
9. **Local Development Server:** Windows `php -S localhost:8000` remains single-process and runs without PHP OPcache (`opcache.enable=0`).
