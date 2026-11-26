# Doctor Module database

The 20-entity design includes Supabase-managed auth.users, existing public.user_accounts and 18 new public tables. Supabase's internal Auth and Storage tables are outside this count.

## Migration order and inventory

| Migration after the two existing auth migrations | Purpose |
|---|---|
| 20261126000000_create_doctor_shared_foundation.sql | Profiles, catalogues, assignments, correction requests, notifications and audit |
| 20261126000001_create_doctor_clinical_foundation.sql | Availability, slots, appointments and clinical records |
| 20261126000002_add_profile_and_availability_workflows.sql | Profile, correction and calendar RPCs |
| 20261126000003_add_appointment_and_consultation_workflows.sql | Booking, rescheduling and clinical RPCs |
| 20261126000004_configure_doctor_storage.sql | Private bucket and object access policies |
| 20261126000005_add_doctor_integration_projections.sql | Patient/Doctor projections and Admin assignment RPC |
| 20261126000006_apply_approved_doctor_rules.sql | BR-FINAL-01–18, corrective permissions, timing, Storage and maintenance |

The first two Doctor migrations contain the authoritative column, default, check, constraint and index specification. They enable RLS and remove default API grants within the same transactions that create the tables. The database needs Supabase Auth and Storage schemas and PostgreSQL btree_gist support. All new tables have UUID primary keys with gen_random_uuid() defaults. Business codes are unique, sequence-backed and immutable. Historical foreign keys use NO ACTION.

| Table | Purpose, fields and notable constraints |
|---|---|
| auth.users | Existing managed identity and credential record |
| user_accounts | Existing UUID PK/FK to Auth, text role/status, first-login boolean and timestamps |
| doctor_profiles | Unique Doctor account UUID FK. Text code/name/contact/registration/designation/biography/avatar path, text arrays for specialisations and languages, JSONB qualifications, visibility boolean, integer version. Registration unique. |
| profile_correction_requests | Doctor and optional reviewer UUID FKs; text field/reason/status/notes; JSONB current/proposed/documents; expected version integer and review timestamps. Unique pending Doctor/field pair. |
| clinics | Unique text code, text name/address/contact/email/timezone/status, JSONB operating hours |
| healthcare_services | Unique text code, text name/description/status. Shared catalogue includes consultation types. |
| clinic_services | Clinic/service UUID FKs and unique pair, text status |
| doctor_clinic_assignments | Doctor, clinic-service, assigning account UUID FKs; text status, assignment/end timestamps. Unique active Doctor/clinic-service pair. |
| patient_profiles | Optional unique patient account UUID FK and unique patient code. Text name/NIC/gender/contact/address, date of birth. |
| doctor_schedules | Doctor/clinic UUID FKs; text type; ISO weekday smallint or exception date; local start/end time; slot duration integer; breaks JSONB; clinic service UUID array; working/active booleans; version integer. |
| doctor_leaves | Doctor UUID FK; inclusive start/end dates; text reason/status. Active overlapping ranges excluded. |
| appointment_slots | Composite schedule/Doctor/clinic FK; timestamp range; text status/block reason; hold expiry and version. Overlapping nonexpired intervals excluded. |
| appointments | Patient, Doctor, clinic-service, slot and creator UUID FKs; text code/reason/status/cancellation; lifecycle timestamps and version. Composite slot link verifies Doctor, clinic and exact interval. Active doctor and patient overlaps excluded. |
| appointment_history | Appointment and actor UUID FKs; text action/reason; old/new JSONB. Append-only. |
| appointment_reschedule_requests | Appointment, both slots and requester/responder UUID FKs; text reason/status; expected version; response and expiry timestamps. Unique pending request per appointment and proposed slot. |
| consultations | Unique appointment UUID FK, text code and status, start/completion times |
| consultation_versions | Consultation and actor UUID FKs, previous version of same consultation; integer version; text status, clinical/patient fields and amendment reason; date follow-up; JSONB snapshots and publication time |
| prescription_items | Version UUID FK; required nonblank medicine, dosage and frequency; nullable duration and instructions; integer order unique per version |
| notifications | Recipient UUID FK; text event/type/title/message/reference/delivery status, UUID reference, boolean/read timestamp, integer attempts and retry time. Unique recipient/event pair. |
| audit_logs | Actor UUID FK; text action/entity type; entity/request UUIDs; text array of changed field names; timestamp. Append-only. |

Partial indexes support active assignments, weekly/exception schedule lookups, available slots, pending corrections/reschedules, appointment timelines and notification retries. History and audit indexes support chronological retrieval. No 10,000-row performance target is claimed.

~~~mermaid
erDiagram
    AUTH_USERS ||--o| USER_ACCOUNTS : account
    USER_ACCOUNTS ||--o| DOCTOR_PROFILES : doctor
    USER_ACCOUNTS o|--o| PATIENT_PROFILES : patient
    USER_ACCOUNTS ||--o{ NOTIFICATIONS : recipient
    USER_ACCOUNTS ||--o{ AUDIT_LOGS : actor
    DOCTOR_PROFILES ||--o{ PROFILE_CORRECTION_REQUESTS : requests
    CLINICS ||--o{ CLINIC_SERVICES : offers
    HEALTHCARE_SERVICES ||--o{ CLINIC_SERVICES : catalogue
    CLINIC_SERVICES ||--o{ DOCTOR_CLINIC_ASSIGNMENTS : service
    DOCTOR_PROFILES ||--o{ DOCTOR_CLINIC_ASSIGNMENTS : assigned
    DOCTOR_PROFILES ||--o{ DOCTOR_SCHEDULES : schedules
    CLINICS ||--o{ DOCTOR_SCHEDULES : location
    DOCTOR_PROFILES ||--o{ DOCTOR_LEAVES : leave
    DOCTOR_SCHEDULES ||--o{ APPOINTMENT_SLOTS : generates
    CLINIC_SERVICES ||--o{ APPOINTMENTS : service
    APPOINTMENT_SLOTS ||--o{ APPOINTMENTS : booked_via
    PATIENT_PROFILES ||--o{ APPOINTMENTS : patient
    DOCTOR_PROFILES ||--o{ APPOINTMENTS : doctor
    APPOINTMENTS ||--o{ APPOINTMENT_HISTORY : history
    APPOINTMENTS ||--o{ APPOINTMENT_RESCHEDULE_REQUESTS : requests
    APPOINTMENTS ||--o| CONSULTATIONS : consultation
    CONSULTATIONS ||--o{ CONSULTATION_VERSIONS : versions
    CONSULTATION_VERSIONS ||--o{ PRESCRIPTION_ITEMS : medicines
~~~

## Permissions and workflows

| Access area | Doctor | Patient | Administrator | Receptionist |
|---|---|---|---|---|
| Profiles | Own profile and correction history excluding internal reviewer notes/IDs | Own patient row and approved Doctor directory projection | Doctor profile read, visibility and correction review | No broad profile access |
| Clinics and schedules | Own assignments, schedules, leave and slots | Eligible catalogue and slot projections | Catalogues and assignment RPC; scheduler owner runs maintenance | Scope pending |
| Appointments | Assigned appointments/history, minimum patient projection and status RPC | Own appointments and requests, booking and reschedule response | No broad clinical access | Registration and booking scope pending |
| Clinical data | Own consultations; latest published patient-facing history during confirmed/in-progress care | Own completed summaries and published prescriptions through projection | No clinical access by role alone | No clinical access |
| Notifications and audit | Own notifications; trusted audit writers only | Same | Same; audit reporting scope pending | Own notifications |

Anonymous access is denied. User-token requests reuse has_application_access() for status and first-login restrictions. Narrow SECURITY DEFINER RPCs use fixed search paths, schema-qualified names and role/ownership checks. Normal Doctor operations do not need service-role credentials. Direct base-table writes are closed for application roles.

- **Profile (BR-FINAL-01–03):** update_doctor_profile accepts contact_number, languages and biography. Picture changes have a separate trusted foundation. Correction requests accept full_name, registration_number, designation, specialisations or qualifications. Admin approval compares the current target value with the stored JSONB original. Unrelated profile edits do not invalidate approval. Rejection preserves profile data. The Doctor reads status and receives a generic in-app decision notification. Internal reviewer notes and reviewer account IDs are excluded from the app role's column grants.
- **Directory (BR-FINAL-06):** list_public_doctors is for authenticated Patients. It returns Doctor code, name, opaque picture ID, designation, specialisations, qualifications, languages, biography and active clinic/service labels and codes. Contact number, registration, email, authentication UUID, correction data and private Storage paths are excluded. Hidden/inactive/restricted Doctors are excluded from new-booking eligibility. Historical record policies are independent of directory visibility.
- **Availability (BR-FINAL-13–16):** same-day hours only, always Asia/Colombo. A date exception replaces weekly hours for the relevant Doctor, clinic and date. Today plus the following 29 local dates are generated. An empty clinic_service_ids array means active eligible assignments at that clinic. Complete intervals stay within operating hours and exclude breaks and leave. Refresh preserves booked and manually blocked slots. Valid held slots survive, and expired holds are cleaned by scheduled or just-in-time work.
- **Appointments (BR-FINAL-07–08):** list_doctor_booking_slots uses cursor_at and cursor_slot together after the first page. Pass both null initially and both values from the last row thereafter. Booking uses one stable request UUID for immediate retry. Doctor no-show is manual, requires confirmed status and no consultation, and is allowed at least 15 minutes after the booked start. Pending or confirmed appointments may be rescheduled. Expiry is the earliest of creation plus 24 hours, original start and proposed start. Acceptance uses fresh time after locks and changes both slots and the appointment atomically. Rejection or expiry preserves the appointment.
- **Consultations (BR-FINAL-09–10, 17):** start requires an owned confirmed appointment whose start has arrived, no existing consultation and no active reschedule. Start and initial publish update appointment state in the same transaction. Completion requires symptoms and diagnosis. Each optional prescription item requires nonblank medicine, dosage and frequency. Published records and prescriptions are immutable. Amendments create a new version. list_doctor_care_history is appointment-scoped and permits cross-Doctor summaries, published prescriptions and medical advice only during confirmed/in-progress care. Pending or terminal appointments alone do not grant cross-Doctor access. Internal notes, draft and superseded content are excluded from that projection. list_patient_consultations returns completed_at and actual latest published_at separately.
- **Notifications (BR-FINAL-11):** in-app only. Doctor receives new booking and accepted/rejected reschedule events. Patient receives confirmation, reschedule request and published amendment events. Cancellation reaches affected users. Correction decisions reach the Doctor. Existing event uniqueness and mark-read behaviour remain. Delivery-tracking fields remain reserved.
- **Deferred (BR-FINAL-12 and 18):** no Receptionist booking grants, clinic assignments or offline account linking. Future booking on behalf of a Patient must reuse slot locking, ownership verification, exclusions and audit actor handling. Future linking requires verified identity and a one-time authorised flow. Clinic-wide holidays, overnight schedules and multi-timezone behaviour are outside the approved scope.
- **Shared:** list_eligible_clinic_services, get_doctor_appointment_patient, set_doctor_clinic_assignment, mark_doctor_module_notification_read. External notification delivery remains separate from the committed inbox event.

## Structured fields and Storage

Qualifications contain title and institution strings. Specialisations/languages are nonblank text arrays and reject normalised duplicates. Operating hours are a JSONB object keyed by ISO weekday strings with arrays of start/end intervals. Schedule breaks use the same HH:MM interval shape. Correction values use a field-specific JSON type. Evidence metadata is an array of path, MIME type and positive size_bytes. Consultation snapshots contain code and name. Appointment history generated by RPC uses status, slot and version data.

Both buckets are private. doctor-profile-pictures allows JPEG, PNG and WebP up to 5 MiB. profile-correction-documents allows PDF, JPEG and PNG up to 10 MiB per file and at most three metadata entries per request. Owner or authorised Admin evidence access is checked against request ownership and the private key prefix. Patients and Receptionists cannot list or read evidence.

New public pictures use a flat opaque UUID. Legacy account-prefixed picture references are owner-only and excluded from the directory. Patient bucket listing and direct signing are denied. A future trusted endpoint must authorise the caller using can_read_public_doctor_picture before retrieving or signing that opaque picture. Previously issued signed URLs remain usable until expiry. Use short TTLs or authorised proxy delivery when immediate revocation is required.

Trusted database routines verify stored owner and MIME/size metadata before attaching files. They are closed to application and service-role callers until the trusted upload integration is configured. The worker must validate bytes, MIME, size and original format independently and ensure persisted ownership is genuine. SQL metadata checks do not validate image/PDF content. Replace an avatar by switching the versioned pointer after validation, then clean up the returned old object. Removal clears the pointer first. Keep existing files on failed writes. No automatic evidence deletion is configured.

## Scheduler setup after local verification

Enable Supabase Cron in the approved environment and run jobs as the migration owner or a specifically authorised scheduler role. Keep doctor_internal out of exposed API schemas. No job is registered by these migrations.

~~~sql
select cron.schedule('doctor-expire-holds','* * * * *',
  'select doctor_internal.expire_due_doctor_requests()');
select cron.schedule('doctor-rolling-window','30 18 * * *',
  'select doctor_internal.maintain_doctor_availability(null,100)');
~~~

The second example assumes the scheduler uses UTC and a group project with at most 100 Doctors. Check scheduler timezone and batch capacity. For a larger set, pass each returned last_doctor to the next batch, using separate transactions, until the processed count is zero. Expiry work is independently bounded and also runs just in time during relevant transactions.

## Dedicated local development

Use a fresh **local Supabase database**, which already has Auth and Storage schemas. Do not replay migrations over a database that already has migration history. These PowerShell commands target a dedicated local instance:

~~~powershell
$doctorDevDb = 'postgresql://postgres@127.0.0.1:54322/postgres'
Get-ChildItem supabase/migrations/*.sql | Sort-Object Name | ForEach-Object {
    psql "$doctorDevDb" -v ON_ERROR_STOP=1 -f $_.FullName
    if ($LASTEXITCODE) { throw "Migration failed: $($_.Name)" }
}
~~~

Set DOCTOR_FIXTURE_ADMIN_KEY to the **local** Auth provisioning key and DOCTOR_FIXTURE_PASSWORD to a private synthetic password with at least 12 characters. Supply database credentials through a private PostgreSQL client mechanism if required.

~~~powershell
$env:DOCTOR_FIXTURE_URL = 'http://127.0.0.1:54321'
& 'C:\xampp\php\php.exe' supabase/seeds/doctor-auth-fixtures.php --confirm-local-development
if ($LASTEXITCODE) { throw 'Local Auth fixture provisioning failed' }
psql "$doctorDevDb" -v ON_ERROR_STOP=1 -c "set clinic.doctor_fixture = 'confirmed-local'" -f supabase/seeds/doctor-module-development.sql
psql "$doctorDevDb" -v ON_ERROR_STOP=1 -f tests/doctor-module-database.sql
psql "$doctorDevDb" -v ON_ERROR_STOP=1 -f tests/authentication-rls.sql
& 'C:\xampp\php\php.exe' tests/authentication-test.php
psql "$doctorDevDb" -c "select tablename, rowsecurity from pg_tables where schemaname='public' order by tablename"
psql "$doctorDevDb" -c "select table_name,column_name,data_type,is_nullable,column_default from information_schema.columns where table_schema='public' order by table_name,ordinal_position"
~~~

Fixture emails use admin-01, doctor-01 to doctor-05, patient-01 to patient-10 and receptionist-01 to receptionist-02 at doctor-fixture.example.com. Doctor 04 starts inactive. Doctor 05 starts first-login restricted. Existing fixture credentials and states are preserved. Nine profiles are linked to patient accounts and one represents offline registration. The tenth patient account supports missing-profile tests.

The SQL fixture transaction uses the approved correction and hold rules directly. Historical slots exercise consultation start and no-show without starting future appointments. Expiry and notification writes are scoped to fixture records. A repeat run checks required fixture anchors and fails if expected data is missing. Existing fixture state is preserved. For a rebuild, discard the isolated development database. Do not selectively delete immutable history from a mixed database.

## Verification results

The corrective migration and both authentication migrations passed on isolated PostgreSQL 17.12 with minimal Auth and Storage schema fixtures. The seed completed and a second run preserved the row counts. Removing a required fixture in a rollback test triggered the incomplete-fixture error. The Doctor SQL workflow/RLS suite, existing authentication SQL and PHP suites, and fixture PHP lint passed.

Two independent PostgreSQL sessions verified same-slot contention and idempotent retry, overlapping bookings for the same Patient on different Doctor slots, duplicate concurrent reschedule acceptance, acceptance waiting past expiry, publication versus a concurrent draft save, and booking while an assignment ends.

The measured fixture run produced 18 accounts, 5 Doctor profiles, 10 Patient profiles, 3 clinics, 5 services, 8 clinic-service links, 10 assignments, 24 schedules, 3 leaves, 884 slots, 27 appointments, 69 history rows, 5 reschedule requests, 10 consultations, 11 versions, 4 prescription items, 6 profile corrections, 62 notifications and 144 audit rows. Slot count depends on local date and time. Counts were measured before the separate concurrency mutations.

The Supabase CLI and Docker commands both returned CommandNotFoundException in the test environment. GoTrue provisioning, verified JWTs over REST, PostgREST schema reload and named arguments, real object listing/download/signing, trusted binary validation and Cron registration/execution remain unverified. Local PostgreSQL policy tests operate on metadata fixtures only. If a disposable Docker-based database rejects the seed connection-address guard, run the SQL seed via the dedicated local database's Unix socket instead of relaxing the guard. Verify the target before executing.

## Hosted deployment after explicit approval

Confirm the target and compare its history, tables and private buckets before applying. Run from an approved Supabase CLI working copy with project configuration.

~~~powershell
supabase link --project-ref APPROVED_DEVELOPMENT_PROJECT_REF
supabase migration list --linked
supabase db push --linked --dry-run
supabase db push --linked
~~~

Hosted seeding is outside this procedure. Review incompatible existing clinic timezones, empty legacy prescriptions and any legacy future consultations before applying the corrective migration. Review exposed schemas and existing RPC overloads before the initial migration chain, since the preserved foundational files grant earlier workflow functions by name. Real Supabase Auth, PostgREST, Storage and scheduler integration need separate verification before hosted application.
