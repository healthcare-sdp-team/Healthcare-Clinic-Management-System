# M11 final Patient source verification

The repository is healthcare-sdp-team/Healthcare-Clinic-Management-System on feature/patient. The initial local and independently read GitHub head was ce35df77622f6d520cb9bab5e919dc2acd7eab49. The accepted registration commit 3572e5b and verification commit ce35df7 were present. The index was empty. Local changes were limited to supabase/config.jsonc and the untracked confirmation and recovery templates. The M11 commit records this verification and the readiness documents.

## Source inventory

| Patient page | Tracked route under public/patient |
|---|---|
| Dashboard | index.php |
| Healthcare Services | services.php |
| Find Doctors | doctors.php |
| Doctor Profile | doctor-profile.php |
| Book Appointment | book-appointment.php |
| My Appointments | appointments.php |
| Appointment Details | appointment-details.php |
| Reschedule Appointment | reschedule-appointment.php |
| Notifications | notifications.php |
| Consultation History | consultations.php |
| Consultation Details | consultation-details.php |
| My Profile | profile.php |
| Support Centre | support.php |
| Submit Support Request | submit-support-request.php |
| My Support Requests | my-support-requests.php |
| Support Request Details | support-request-details.php |

Support Centre contains 21 FAQ entries. The Patient shell, services, flash helper, shared Auth guard, registration service, Supabase client and reusable UI components remain tracked, along with Patient CSS, feedback and dirty-form scripts, local Inter font, tests, fixtures, SQL and M10 reports. PHP 8.2.12 lint passed on the 16 routes and six associated PHP files. Node syntax checks passed for Patient feedback, Patient dirty forms, layout, Auth and registration scripts. A static pass resolved 313 literal include, asset and Patient route references. Dynamic navigation and browser rendering use the recorded M10 verification rather than fresh M11 browser execution. The focused tracked-runtime scan found no matching diagnostic route or debug call. Early preview commits are historical. The final runtime cleanup is recorded in 67a684c.

## Repository security

Filename-only pattern screening of the tracked snapshot and Git history covered JWT-shaped strings, Supabase secret keys, common access-token patterns, private-key markers, credential-bearing PostgreSQL URLs and obvious quoted password assignments. The scan returned no matches. History path checks returned no tracked private environment, session or private-key files for the inspected patterns. The tracked .env.example uses blank credential placeholders. The actual .env and local hosted runtime directory are ignored. The provisioning credential is read from server configuration and used by the private provisioning client. This was a targeted static screen, with no credential validation or claim of exhaustive secret or PII detection. Coursework packaging still needs a separate evidence-redaction and archive-content check.

## Canonical migrations

| Version and file | SHA-256 |
|---|---|
| 20261217000001_m10_patient_clinic_locations.sql | A46952F0EA110C9250C3751F2A9AAECA9242C84E3E10C91FBB4120DB14731826 |
| 20261217000002_m10_patient_registration.sql | B325784F8B915F62C3B0E56D1DEADBC31DECE3E665D8523930151A2555FB6409 |
| 20261217000003_m10_shared_session_security.sql | 2FD3F8CB7F6C49846B2293053B7706E1FDFD23206A1E18B24875EF45D70C7500 |
| 20261217000004_m10_patient_reminder_activation.sql | B224A6C9AA93BE8CDE936643437D4D691C806A27A73B18055AA3E58EEC524DA5 |

Hashes matched on disk, index and worktree use LF, and deployable SQL version prefixes are unique. Review copies under docs are outside the deployment path. The [M10 verification report](M10_FINAL_VERIFICATION_REPORT.md) records hosted deployment and the verified 24-entry ledger through 20261217000004. M11 reused that hosted evidence and performed source-level checks only.
