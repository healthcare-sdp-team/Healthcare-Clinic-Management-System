# M19 — Healthcare Services Directory & Doctor Filters Checkpoint Report

**Milestone:** M19 — Healthcare Services Directory & Doctor Filters  
**Branch:** `feature/patient`  
**Base HEAD:** `4d55ea58dd06ee265ccc897b6b07773bc4c7676b`  
**Target Hosted Project:** `healthcare-patient-testing` (`npraiavmlofapoxbvzof`)  

---

## 1. Assignment Requirements & M19 Scope

M19 delivers a dedicated **Healthcare Services Directory** and **enhanced Find Doctors filtering** within the Patient Portal so patients can:
- Browse eligible healthcare services, descriptions, clinics, and eligible doctor counts.
- Filter services and doctors by keyword, clinic, healthcare service / consultation type, and clinic-local appointment availability (`Has Open Slots`, `Available Today`, `Next 7 Days`).
- Navigate cleanly between Dashboard, Healthcare Services, Find Doctors, Doctor Profile, and Book Appointment while preserving selected `code` (`doctor_code`) and `clinic_service` (`clinic_service_id`) context.
- Optionally apply their saved M18 appointment preferences (`preferred_clinic_id`, `preferred_service_id`) with an explicit one-click **Apply My Preferences** action without restricting default results or writing back to their profile.

**Scope boundaries:** Patient role only. Zero modifications to Doctor, Receptionist, or Admin modules, shared authentication, existing RPCs, existing RLS policies, or shared Supabase transport.

---

## 2. Healthcare Services Directory & Find Doctors Architecture

### 2.1 Healthcare Services Directory (`public/patient/services.php`)
- Added **Healthcare Services** (`/patient/services.php`, `heart-pulse` icon) between **Dashboard** and **Find Doctors** in `app/config/patient-navigation.php`.
- Provides server-rendered `GET` filtering by keyword (`search`), `clinic`, and `availability` (`has_open_slots`, `today`, `next_7_days`), an explicit **Apply My Preferences** button when saved clinic/service preferences resolve to eligible directory items, and **Clear Filters**.
- Displays service cards with service code, description, eligible clinics, eligible doctor count, clinic-local availability badge (`Available today`, `Available this week`, `Open slots`, `No open slots`, or `Availability unavailable` during fallback), next eligible appointment timestamp formatted in clinic timezone, **Find Doctors** link (`/patient/doctors.php?service=...&clinic=...&availability=...`), and direct **Book Now** link (`/patient/book-appointment.php?code=...&clinic_service=...`) when a single active offering matches.

### 2.2 Find Doctors Filter Enhancements (`public/patient/doctors.php`)
- Added `Consultation Type / Service` (`#service`) and `Availability` (`#availability`) filters alongside existing `Search Doctor`, `Specialisation`, and `Clinic` filters.
- Added explicit **Apply My Preferences** (`#apply-doctor-preferences-btn`) and **Clear Filters**.
- Normalizes both canonical codes (`CLN005`, `SRV010`) and display-name aliases (`Colombo Central Clinic`, `Cardiology Follow-up`) or UUIDs to canonical option keys on initial load, while updating `window.history.replaceState` and dynamic `Book Appointment` `clinic_service` links consistently in client-side JavaScript (`csId`).

### 2.3 Doctor-Clinic-Service Offering Architecture
- Models offerings at the `(doctor_code, clinic, service, clinic_service_id)` granularity rather than aggregating clinic-wide or doctor-wide slot counts.
- Prevents cross-assignment false positives (e.g., Doctor offering Service A at Clinic A and Service B at Clinic B will not match `Clinic A + Service B`) and cross-clinic availability leakage.
- **Important Slot-Counting Note:** Because a doctor's open `appointment_slots` row at a clinic can be eligible for more than one assigned `clinic_service_id` (when `doctor_schedules.clinic_service_ids` is empty or includes multiple services), `open_slot_count` values across different service offerings **may refer to the same underlying appointment slots and must not be summed as unique appointments**.

---

## 3. Canonical Booking Eligibility, Availability & Database RPC

### 3.1 Canonical Helpers Reused
`public.list_patient_services_and_availability()` reuses existing canonical SQL helpers without altering them:
- `doctor_internal.is_directory_doctor(d public.doctor_profiles)` — public active doctor account with `must_change_password = false`.
- `doctor_internal.eligible_service(doctor uuid, clinic uuid, service uuid)` — active `doctor_clinic_assignments`, `clinic_services`, `clinics`, and `healthcare_services`.
- `doctor_internal.bookable_slot(slot public.appointment_slots, service uuid, allow_hold boolean default false)` — called with `allow_hold = false` so held, booked, past, or schedule-mismatched slots are excluded.
- `doctor_internal.role()` and `public.has_application_access()`.

### 3.2 Availability & Clinic-Local Date Boundaries
- Evaluated using `v_now := pg_catalog.statement_timestamp()` converted to each clinic's timezone (`e.clinic_timezone`, e.g., `Asia/Colombo`):
  - `has_open_slots`: `open_slot_count > 0`
  - `available_today`: `(sl.start_at AT TIME ZONE e.clinic_timezone)::date = (v_now AT TIME ZONE e.clinic_timezone)::date`
  - `available_next_7_days`: `(sl.start_at AT TIME ZONE e.clinic_timezone)::date BETWEEN current_clinic_date AND (current_clinic_date + 6)` (current clinic-local calendar date plus the following six calendar dates — 7 inclusive days).
- Filters `doctor_clinic_assignments` by `a.status = 'active'` with `SELECT DISTINCT` in `eligible` so inactive historical assignments cannot duplicate offerings or inflate slot counts.

### 3.3 RPC Security & Permissions
- `SECURITY DEFINER`, `STABLE`, `SET search_path = ''`, owned by `postgres`.
- Validates `auth.uid()`, `role = 'authenticated'`, `doctor_internal.role() = 'patient'`, `pg_catalog.pg_input_is_valid(v_session_id, 'uuid')` **before** casting `v_session_id::uuid`, active `user_accounts` (`status = 'active'`, `must_change_password = false`), `has_application_access()`, and live non-expired `auth.sessions` row; raises SQLSTATE `42501` otherwise.
- `REVOKE ALL` from `PUBLIC, anon, authenticated, service_role`; `GRANT EXECUTE` only to `authenticated`.
- Returns only public directory fields and aggregate availability flags/counts; excludes private Patient/Doctor PII and raw `appointment_slots` rows.

### 3.4 Missing-RPC Fallback Behaviour
- `PatientService::getServicesDirectory()` handles PostgREST `PGRST202` and PostgreSQL `42883` by falling back to `getDoctors()` + `getClinicServices()` with `availability_known => false` and `null` availability fields, keeping directory discovery functional while disabling the availability dropdown (`Availability unavailable`).
- Authorization (`403`/`42501`) and unrelated database errors (`500`/`50000`) fail closed without falling back.

---

## 4. Migration Checksum & Deployment Evidence

- **Migration File:** `supabase/migrations/20261205000000_patient_services_and_availability_directory.sql`
- **Lines:** `167` | **Bytes:** `6,944`
- **Local SHA-256:** `8AB74553ED790044D2502C03E44DEC0DAA1EF6B5A43FF75E31EB4FDF0D4FDF78`
- **Hosted Deployment (M19.3):** Applied to `healthcare-patient-testing` (`npraiavmlofapoxbvzof`); dependency preflight passed `35/35`; hosted metadata confirmed `jsonb` return type, `postgres` owner, `SECURITY DEFINER`, `STABLE`, empty `search_path`, `authenticated`-only `EXECUTE` grant, and recorded hosted function MD5 `de48f620a2f95e9f208b4da010e1304f` (noted as hosted MD5 metadata rather than a direct local-source equality claim).

---

## 5. Dashboard, Navigation, M18 Preferences & Booking Context

- **Dashboard Integration (`public/patient/index.php`):** Added `View All Services` (`/patient/services.php`) and clickable `.patient-list-item--link` items linking to `/patient/doctors.php?service=...&clinic=...`, which `doctors.php` normalizes to canonical codes (`CLN005`, `SRV010`).
- **M18 Preference Integration:** Default directory views remain unrestricted. When saved clinic/service preferences are present and active, `Apply My Preferences` appears on `services.php` and `doctors.php` and applies filters client-side/via `GET` without writing to `patient_profiles`. Inactive saved preferences are flagged cleanly without exposing raw UUIDs.
- **Booking Context Preservation:** `services.php`, `doctors.php` (both PHP and dynamic JS), and `doctor-profile.php` pass `code` (`doctor_code`) and `clinic_service` (`clinic_service_id`), matching `book-appointment.php` (`bookingInput($input, 'code')` and `bookingInput($input, 'clinic_service')`).

---

## 6. Verification Evidence Summary

*Verification types are explicitly separated below.*

### 6.1 Local Mocked & Unit Regression Suites (Mocked HTTP Router / Static Assertions)
Executed against the final working tree: **13 suites, 268/268 assertions passed, 0 failed, 0 skipped, all exit code 0**, plus standalone `tests/authentication-test.php` (`PASS`, exit code 0):
- `tests/patient-read-bundles-mocked.php`: 13/13 (`EXIT=0`)
- `tests/auth-shared-optimization-mocked.php`: 17/17 (`EXIT=0`)
- `tests/m14-m15-ui-and-perf.php`: 20/20 (`EXIT=0`)
- `tests/auth-login-limiter-recovery.php`: 16/16 (`EXIT=0`)
- `tests/m13-feedback-and-recovery.php`: 18/18 (`EXIT=0`)
- `tests/patient-bulk-notifications.php`: 16/16 (`EXIT=0`)
- `tests/patient-profile-edit.php`: 12/12 (`EXIT=0`)
- `tests/pat-req-14-inbox-navigation.php`: 7/7 (`EXIT=0`)
- `tests/patient-registration-mocked.php`: 29/29 (`EXIT=0`)
- `tests/fixtures/patient-profile-regression.cjs`: 42/42 (`EXIT=0`, plus 16/16 HTTP smoke)
- `tests/pat-profile-cache-security.php`: 6/6 (`EXIT=0`)
- `tests/patient-preferences-mocked.php`: 52/52 (`EXIT=0`)
- `tests/patient-services-directory-mocked.php`: 20/20 (`EXIT=0`)

### 6.2 Hosted Functional & Security Testing (Live `healthcare-patient-testing` + `localhost:8000`)
- **29/29 executed checks passed (0 failed):**
  - **RPC Security (6/6):** Authenticated active `PAT006` (`HTTP 200`); `anon` Bearer (`HTTP 401`, `42501`); missing `Authorization` (`HTTP 401`, `42501`); `service_role` (`HTTP 403`, `42501`); malformed JWT (`HTTP 401`, `PGRST301`); missing `apikey` (`HTTP 401`).
  - **Canonical Cross-Checks (2/2):** Matched `list_public_doctors` (`1` doctor) and `list_eligible_clinic_services` (`2` clinic-services); `0` duplicate offerings; `0` leaked private keys.
  - **Patient HTTP Integration (21/21):** Verified `services.php`, `doctors.php`, `index.php`, `doctor-profile.php`, `book-appointment.php`, `profile.php` (including `PAT006` preference preservation), and read-only `appointment-details.php` (`HTTP 200` for existing `APT015`) / `consultation-details.php` (safe missing-reference `HTTP 400`).

### 6.3 Browser Acceptance, Responsive & Accessibility Testing (Chromium CDP)
- **M19.5 Acceptance (`ACC-M19-01`–`ACC-M19-33`):** `33/33` passed, `0` console errors, `0` uncaught exceptions, `0` unexpected HTTP errors.
- **Non-Empty M18 Preference Lifecycle:** Verified temporarily via `My Profile` UI on both `services.php` and `doctors.php` (apply, override, clear, `0` profile `POST` requests), followed by guaranteed restoration and fresh reload verification of `PAT006`'s original baseline.
- **M19.6 Targeted Checks:** Dashboard link click (`Colombo Central Clinic` + `Cardiology Follow-up` → `CLN005` + `SRV010` + `clinic_service`), `Specialisation` filter compatibility, keyboard `Tab` focus with visible focus ring, No-JS server-rendered filtering parity (`Emulation.setScriptExecutionDisabled`), and `5` Chromium responsive viewports (`1440×900`, `1280×800`, `768×1024`, `375×812`, `320×568`) with `0` horizontal overflow and `0` clipped controls.

### 6.4 Representative Performance Measurements (Pre-M25)
- Direct Supabase `list_patient_services_and_availability`: `1,036 ms` (vs `list_public_doctors`: `392 ms`, `list_eligible_clinic_services`: `251 ms`).
- Localhost PHP pages: `index.php` (`1,156 ms`), `services.php` (`1,682–4,730 ms`), `doctors.php` (`2,080–2,463 ms`), `doctor-profile.php` (`4,973 ms`), `book-appointment.php` (`2,463 ms`).
- One directory RPC call per page load; M16 `session_write_close()` and `prefetch()` preserved.

---

## 7. Deployment & Rollback Considerations

- **Additive Deployment:** `20261205000000_patient_services_and_availability_directory.sql` adds only `public.list_patient_services_and_availability()` without altering existing tables, indexes, RLS policies, or RPCs.
- **Rollback:** `DROP FUNCTION IF EXISTS public.list_patient_services_and_availability();` cleanly reverts the database change; `PatientService::getServicesDirectory()` automatically falls back on `PGRST202`/`42883` if the RPC is absent.

---

## 8. Remaining Limitations

- **Positive same-day availability (`available_today = true`):** Hosted test data has slots only on `2026-12-09` (covered by mocked tests `DIR-04`, `DIR-14` and negative live check `today` → `0`).
- **Cross-clinic & cross-assignment isolation:** Hosted dataset has `1` clinic (`CLN005`) and `1` public doctor (`DOC007`) (covered by mocked tests `DIR-02`, `DIR-03`).
- **Multi-timezone & date-boundary scenarios:** Hosted clinic uses `Asia/Colombo`; multi-timezone and midnight boundary behavior are verified via static SQL inspection.
- **Past, booked, and blocked slot exclusion:** Verified via static SQL inspection of canonical `doctor_internal.bookable_slot(sl, e.clinic_service_id, false)` rather than manufactured live slot states.
- **Non-Patient, inactive-account, and invalid-session live authorization:** Covered by static SQL inspection (`42501` guards) and mocked test `DIR-08` rather than live role/account manipulation.
- **Physical-device & cross-browser testing:** Responsive checks used Chromium emulation only.
- **Performance optimization:** Final performance tuning is scheduled for **M25**.

---

## 9. M20–M26 Roadmap

- **M20–M24:** Remaining Patient Portal milestones (booking/appointment management, notifications, consultations, and security/accessibility hardening).
- **M25:** End-to-end performance optimization and latency reduction.
- **M26:** Final integrated verification, regression, and submission packaging.
