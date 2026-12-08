# M18 — Patient Appointment Preferences Checkpoint Report

**Branch:** `feature/patient` (based on `535714487a07c0c81af3331136ba2aa9291b83c6`)
**Module Scope:** Patient ONLY (`REQ-03` and related `REQ-04`)
**Status:** **Local Implementation, Hosted Verification & Manual Acceptance Complete** — Ready for M18 Git Checkpoint Commit

---

## 1. Requirements & Implementation Scope
- Implements Patient Appointment Preferences across self-registration, cross-browser registration completion, and My Profile management:
  - **Preferred Clinic** (`preferred_clinic_id`, nullable UUID referencing `public.clinics(id) ON DELETE SET NULL`).
  - **Preferred Consultation Type** (`preferred_service_id`, nullable UUID referencing canonical `public.healthcare_services(id) ON DELETE SET NULL`, matching the Doctor module's `consultation_type` representation).
  - **Appointment Reminders Enabled** (`appointment_reminders_enabled`, `boolean NOT NULL DEFAULT true`).
  - **Reminder Lead Time** (`reminder_lead_hours`, `integer DEFAULT 24`, allowed values `{1, 2, 6, 12, 24, 48, 72}` when enabled; `NULL` when disabled).
- Preferences are advisory defaults only and **never** restrict Patients from booking other eligible clinics or services.
- **Scope Clarification (M18 vs M21):** M18 captures, validates, stores, and displays reminder preferences (`appointment_reminders_enabled` and `reminder_lead_hours`); **actual automatic appointment reminder generation is deferred to M21**.

---

## 2. Technical Architecture
- **Data Model (Option A):** Extended canonical `public.patient_profiles` with the 4 additive columns and `public.patient_registration_intents` with `pending_preferences jsonb NULL` (durable, intent-bound, non-secret storage).
- **Catalog Eligibility:** Reuses canonical `doctor_internal.is_directory_doctor(d)` and `doctor_internal.eligible_service(d.id, c.id, cs.id)` helpers across catalog listing, preference updates, and registration provisioning.
- **Zero-Overload Provisioning:** Preserved the original 6-argument `public.provision_patient_account(...)` unchanged and introduced `public.provision_patient_account_with_preferences(...)` (10 arguments).
- **M16 Performance Preservation:** All 5 consolidated read-bundle RPCs, Config E PJAX navigation, skeletons, coalescing, unsaved-form protection, and safe GET `session_write_close()` remain intact. `profile.php` fetches preferences inside the existing `profile_personal` query and loads the catalog in the same `prefetch()` batch.

---

## 3. Registration & My Profile Preferences
- **Registration (`public/auth/register.php`, `app/views/auth/registration-preferences-fields.php`):**
  - Renders optional `Appointment Preferences (Optional)` section with active clinic/service dropdowns, reminder toggle, and lead-time selector.
  - Degrades gracefully if catalog options are unavailable without blocking registration.
  - Persists validated non-secret `pending_preferences` on `patient_registration_intents` during `signUp()`.
- **Cross-Browser Completion (`public/auth/complete-registration.php`):**
  - Recovers intent-bound `pending_preferences` via `checkRecoveryEligibility()` even without the original PHP session.
  - Surfaces a non-silent warning if a previously selected clinic/service became inactive (never silently substituting another clinic/service).
  - Synchronizes verified recovery updates via `RegistrationService::syncRecoveryPreferences()` before atomic provisioning.
- **My Profile (`public/patient/profile.php`, `app/services/patient-service.php`):**
  - **View Mode:** Displays resolved clinic/service display names (or `Currently unavailable` if deactivated, never raw UUIDs), reminder status, and lead time.
  - **Edit Mode (`?edit_preferences=1`):** Supports **Save Preferences**, **Reset Preferences** (restores `{NULL, NULL, true, 24}`), individual clearing (`No preference`), and **Cancel**, using Post/Redirect/Get and `PatientFlash`.

---

## 4. Database Migration Details
- **File:** `supabase/migrations/20261204000000_add_patient_appointment_preferences.sql`
- **Lines / Size:** `660` lines / `27,981` bytes
- **SHA-256:** `9D4B783EC04B10C057CE0CBDEF2046A8AC97D873F2DDFC283C4A98ACC336F388`
- **Transaction & Constraints:** Wrapped in `BEGIN; ... COMMIT;`; adds `patient_profiles_reminder_lead_hours_check` and `patient_profiles_reminder_enabled_lead_check` (`(enabled = true AND lead IS NOT NULL) OR (enabled = false AND lead IS NULL)`).
- **RPCs & Privileges:**
  - `public.list_eligible_preference_options()` (`SECURITY DEFINER`, `STABLE`, `search_path = ''`, owner `postgres`; `EXECUTE` granted to `authenticated, service_role`; revoked from `PUBLIC, anon`).
  - `public.update_patient_preferences(jsonb, jsonb)` (`SECURITY DEFINER`, `VOLATILE`, `search_path = ''`, owner `postgres`; `EXECUTE` granted to `authenticated` only; revoked from `PUBLIC, anon, service_role`).
  - `public.provision_patient_account_with_preferences(...)` (`SECURITY DEFINER`, `search_path = ''`, owner `postgres`; `EXECUTE` granted to `service_role` only; revoked from `PUBLIC, anon, authenticated`).

---

## 5. Security, Validation & Backward Compatibility
- **Authorization & Ownership:** `requireAccount('patient')`, `auth.uid()` ownership, `doctor_internal.role() = 'patient'`, `user_accounts` active/`must_change_password = false`, `has_application_access()`, and active `auth.sessions` checks, re-verified post-`FOR UPDATE` row lock.
- **Input & Concurrency Controls:** `AuthService::verifyCsrf()`, single-use `preferences_token`, `p_expected` optimistic concurrency snapshot (`stale` / `unchanged` / `updated`), strict UUID and canonical string `('1','2','6','12','24','48','72')` validation before integer casting (preventing `22003` overflow), and XSS escaping.
- **Atomic Registration Integrity:** Enforces exact normalized match against `pending_preferences` when present, blocks `consumed` intent replay from recreating missing profiles or overwriting preferences, and aborts active-intent existing-profile conflicts (`SQLSTATE 23505`) without consuming the intent.
- **Backward Compatibility:** Existing 4-field `update_patient_profile` and 6-arg `provision_patient_account` contracts remain untouched; `getProfile(true)` includes strict `PGRST204`/`42703` fallback when preference columns are absent on un-migrated targets.

---

## 6. Verification Evidence (Mocked vs Hosted vs Browser Acceptance)

### A. Local Mocked Regression Suite (`248/248` + `1/1` Standalone)
- **Existing 11-Suite Baseline:** **`196/196`** assertions passed (`EXIT=0` on every suite):
  - `patient-profile-regression.cjs` (`42/42`), `patient-registration-mocked.php` (`29/29`), `m14-m15-ui-and-perf.php` (`20/20`), `m13-feedback-and-recovery.php` (`18/18`), `auth-shared-optimization-mocked.php` (`17/17`), `auth-login-limiter-recovery.php` (`16/16`), `patient-bulk-notifications.php` (`16/16`), `patient-read-bundles-mocked.php` (`13/13`), `patient-profile-edit.php` (`12/12`), `pat-req-14-inbox-navigation.php` (`7/7`), `pat-profile-cache-security.php` (`6/6`).
- **New M18 Preference Suite (`tests/patient-preferences-mocked.php`):** **`52/52`** assertions passed (`EXIT=0`).
- **Standalone `tests/authentication-test.php`:** **PASS** (`EXIT=0`).

### B. Hosted Functional, Registration & Cross-Account Security Tests (`healthcare-patient-testing`)
- **Non-Mutating RPC Security Probes:** `anon` denied (`401`/`404`), `service_role` denied on `update_patient_preferences` (`403`), authenticated Patient denied on `provision_patient_account_with_preferences` (`404`/`PGRST202`), invalid/overflow/forged payloads rejected (`HTTP 400`, `SQLSTATE 22023` / `22003`).
- **Authorized Account (`PAT006`) Preference Lifecycle:** **`17/17`** live checks passed (save clinic/service/48h, reload & navigate persistence, 12h update, disable with `NULL` lead time, independent clears, cancel, reset, unchanged, stale snapshot, invalid form `422`, replayed token, CSRF `403`, protected fields unchanged, and exact original preference restoration verified).
- **Disposable Registration, Cross-Browser Recovery & Cross-Account Isolation:**
  - Disposable registration submitted with `48h` preferences (`status='bound'`), email confirmed, recovered cross-session on `complete-registration.php`, provisioned atomically, persisted across reload & fresh login (`7/7` passed).
  - Cross-account isolation (`XACC-01`–`03`) and consumed-replay / mismatched-preference rejection (`ATOM-01`–`02`) verified (`6/6` passed), with `PAT006` confirmed unchanged.
  - Disposable test records cleaned up via `SERIALIZABLE` transaction and independently verified (`0` remaining disposable rows; `PAT006 = 1`, `inactive` account `= 1`, total `user_accounts = 6`, `patient_profiles = 5`).

### C. Browser Manual Acceptance & Responsive Testing (Chromium CDP)
- **`15/15` Executed Acceptance Checks PASSED** (`0` failed, `0` JS console errors, `0` HTTP >= 400 errors excluding `/favicon.ico`):
  - Verified `/auth/register.php` and `/patient/profile.php` (`view` and `?edit_preferences=1`) at desktop (`1280x800`) and mobile (`375x812`) with zero horizontal overflow (`scrollWidth <= clientWidth`).
  - Verified Save + Reload (`Colombo Central Clinic`, `Cardiology Follow-up`, `Enabled`, `48 hours before`), Cancel, Disable, Reset to Defaults, inline validation (`"Select a valid option."`), all 6 Patient navigation routes, and final `PAT006` restoration (`["No preference","No preference","Enabled","24 hours before"]`).

### D. Untested / Mocked-Only Scenarios
- Live empty-catalog / database-outage UI states (`ACC-13B`) were verified in `tests/patient-preferences-mocked.php` (`PREF-17`, `PREF-18`) rather than induced on the hosted database.
- Active-intent `23505` profile conflict, expired/revoked intent rejection, and wrong-UID/email binding on an unconsumed intent were verified in `tests/patient-preferences-mocked.php` rather than creating a second disposable hosted account.

---

## 7. Deployment, Rollback & Remaining Roadmap
- **Deployment Status:** Migration `20261204000000_add_patient_appointment_preferences.sql` is already deployed and verified on `healthcare-patient-testing`.
- **Rollback Considerations:** Retain additive columns, `pending_preferences`, and `provision_patient_account_with_preferences` during any application rollback while active preference-aware intents exist; drop new RPCs only after all callers are reverted and zero active preference-aware intents remain.
- **Remaining Roadmap:** **M19** (Healthcare Services Directory & Doctor Filters) -> **M20** (Patient-Initiated Rescheduling & Appointment Pagination) -> **M21** (Automatic Appointment Reminders) -> **M22** (Support Centre) -> **M23** (Hosted Integration & RLS) -> **M24** (Responsive & Cross-Browser) -> **M25** (Final Performance Optimization) -> **M26** (Coursework Documentation & Final Submission).
