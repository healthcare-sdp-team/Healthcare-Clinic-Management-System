# 03 — Hosted Navigation & Interactive Performance Comparison (`PAT006`, 5x Cold & 5x Warm)

Measured against hosted `npraiavmlofapoxbvzof` via `127.0.0.1:9224` (`1440x900`).
- **Pre-M16 Warm Baseline:** Earliest hosted baseline (`2995 ms` Dashboard, etc.).
- **Post-Pagination/Dedup (`m16-perf-bench-before.json`):** After eliminating empty pagination round-trips and duplicate unread counts.
- **Final Combined (`m16-perf-bench-final.json`, `task-1939`):** With `authGuardClient()` connection reuse, `get_authenticated_account_access()` combined RPC deployed, `PatientService::prefetch()` (`curl_multi` including `appointment_labels` & `consultation_history`), `session_write_close()` on pure GET routes, PJAX-lite navigation, and instant client-side UI controls.

| Page | Pre-M16 Warm | Final Cold (`task-1939`) | Final Warm (`task-1939`) | Warm Δ vs Pre-M16 | Warm TTFB | Post-Auth Sequential APIs (`task-1933`) |
| --- | --- | --- | --- | --- | --- | --- |
| `01-dashboard` | `2995 ms` | **`1876 ms`** | **`1485 ms`** | **`-50.4%`** | `1343 ms` | `0` (`5` `curl_multi`) |
| `02-doctors` | `1925 ms` | `1670 ms` | `1821 ms` | `-5.4%` (`-13.2%` cold) | `1466 ms` | `0` (`3` `curl_multi`) |
| `03-doctor-profile` | `1900 ms` | `1832 ms` | `1519 ms` | `-20.1%` | `1223 ms` | `0` (`3` `curl_multi`) |
| `04-book-appointment` | `2078 ms` | `1690 ms` | `1511 ms` | `-27.3%` | `1175 ms` | `0` (`4` `curl_multi`) |
| `05-appointments` | `2727 ms` | **`1651 ms`** | **`1604 ms`** | **`-41.2%`** | `1433 ms` | `1` (`resolve_doctor_codes`) + `4` `curl_multi` |
| `06-appointment-details` | `2403 ms` | `2432 ms` (re-check) | **`2229 ms`** | **`-7.2%`** | `1885 ms` | `3` + `2` `curl_multi` |
| `07-notifications` | `2181 ms` | `1845 ms` | `1762 ms` | `-19.2%` | `1404 ms` | `1` + `2` `curl_multi` |
| `08-consultations` | `2104 ms` | `1728 ms` | `1531 ms` | `-27.2%` | `1170 ms` | `0` (`3` `curl_multi`) |
| `09-consultation-details` | `2220 ms` | `1842 ms` | `1855 ms` | `-16.4%` | `1544 ms` | `1` (`summary`) + `3` `curl_multi` |
| `10-profile` | `1903 ms` | **`1472 ms`** | **`1442 ms`** | **`-24.2%`** | `1295 ms` | `0` (`2` `curl_multi`) |

## Interactive UI, PJAX, & Logout Timings (`task-1947`, Chrome CDP `127.0.0.1:9224`)
| Operation | Measured Latency | Target | Status |
| --- | --- | --- | --- |
| Login page GET load (5 runs) | `20–44 ms` | `<= 500 ms` | Pass |
| Interactive Sign In (`POST /auth/login.php` -> `303` -> Dashboard) | `postLoginToRedirectMs = 2764 ms`; `dashTtfbMs = 1997 ms`; `dashDomInteractiveMs = 2068 ms`; `dashLoadMs = 2217 ms`; `totalPostLoginToDashLoadMs = 5058 ms` | `<= 1500 ms` | Cloud-RTT limited |
| Logout completion (`POST /auth/logout.php -> /auth/login.php`) | `719 ms` | `<= 1000 ms` | Pass |
| Sidebar PJAX click immediate feedback (`aria-current="page"` + progress bar) | `1.3 ms` | `<= 100 ms` | Pass |
| Sidebar PJAX click-to-interactive (`/patient/index.php` -> `/patient/appointments.php`) | `1913 ms` (down from `3492 ms`, `-45.2%`) | `<= 1000 ms` | Cloud-RTT limited |
| PJAX Back / Forward (`doctors.php` <-> `appointments.php`) | Verified (`title` & `pathname` synced) | Smooth history | Pass |
| Doctor live search (`#search` `input`) | `0.9 ms` | `<= 150 ms` | Pass |
| Doctor specialisation/clinic dropdown (`change`) | `0.5 ms` | `<= 100 ms` | Pass |
| Appointment live search (`#appointment-search` `input`) | `1.5 ms` | `<= 150 ms` | Pass |
| Appointment status dropdown (`#appointment-status` `change`) | `1.0 ms` | `<= 100 ms` | Pass |
| Book Appointment date-to-slot instant swap (`DOC007`, `2026-12-09`, `5` slots) | `0.5 ms` | `<= 100 ms` | Pass |
| Logout confirmation modal open / close | `10.8 ms` / `0 ms` | `<= 100 ms` | Pass |

## Remaining Measured Bottleneck & Coursework Acceptance
- Every authenticated route executes 2 sequential Supabase Cloud calls (`GET /auth/v1/user` `~503–812 ms` + `POST /rest/v1/rpc/get_authenticated_account_access` `~168–208 ms` with `conn=0`) plus 1 parallel `curl_multi` batch (`~350–410 ms`).
- **Unmet Engineering Targets (Accepted for Coursework Submission):** Complete Sign In (`5058 ms` vs `1500 ms`), PJAX click-to-interactive (`1913 ms` vs `1000 ms`), and normal warm pages (`1442–2229 ms` vs `1000 ms`) remain above targets due to uncached per-request Auth verification over external `ap-northeast-1` Supabase Cloud RTT. Dashboard warm median (`1485 ms`) meets `<= 1500 ms`. Accepted for coursework submission while preserving all security controls.
