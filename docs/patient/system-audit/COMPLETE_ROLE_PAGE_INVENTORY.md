# Complete role and route inventory

Routes are tracked in feature/patient at the audit baseline. The route column is relative to the public document root. Navigation records a literal reference somewhere in tracked page or view source, including action and inline links. It does not imply a sidebar entry. Staff authenticated runtime checks were not run. Patient GET evidence is recorded in the functional audit.

## patient — 16 PHP entry points

| File / route | Linked in scanned source | Guard or entry type | Implementation and expected operation | Runtime status |
|---|---|---|---|---|
| `public/patient/appointment-details.php` → `/patient/appointment-details.php` | Yes | patient | Appointment Details: owned detail, cancellation, consultation link | M11.1 hosted GET 200 |
| `public/patient/appointments.php` → `/patient/appointments.php` | Yes | patient | My Appointments: owned scheduling and reschedule projections | M11.1 hosted GET 200 |
| `public/patient/book-appointment.php` → `/patient/book-appointment.php` | Yes | patient | Booking: eligible services, slots, booking RPC | M11.1 hosted GET 200 |
| `public/patient/consultation-details.php` → `/patient/consultation-details.php` | Yes | patient | Consultation Details: published summary and authorized prescription | Blocked: genuine publication absent |
| `public/patient/consultations.php` → `/patient/consultations.php` | Yes | patient | Consultation History: published owned projection | M11.1 hosted GET 200 |
| `public/patient/doctor-profile.php` → `/patient/doctor-profile.php` | Yes | patient | Doctor Profile: published Doctor and clinic locations | M11.1 hosted GET 200 |
| `public/patient/doctors.php` → `/patient/doctors.php` | Yes | patient | Find Doctors: directory and public Doctor data | M11.1 hosted GET 200 |
| `public/patient/index.php` → `/patient/index.php` | Yes | patient | Dashboard: owned appointments, profile, unread notifications | M11.1 hosted GET 200 |
| `public/patient/my-support-requests.php` → `/patient/my-support-requests.php` | Yes | patient | Owned support list: support_submissions | M11.1 hosted GET 200 |
| `public/patient/notifications.php` → `/patient/notifications.php` | Yes | patient | Inbox: recipient notifications and POST read commands | M11.1 hosted GET 200 |
| `public/patient/profile.php` → `/patient/profile.php` | Yes | patient | My Profile: owned profile and preference procedures | M11.1 hosted GET 200 |
| `public/patient/reschedule-appointment.php` → `/patient/reschedule-appointment.php` | Yes | patient | Reschedule: owned versioned appointment and available slots | M11.1 hosted GET 200 |
| `public/patient/services.php` → `/patient/services.php` | Yes | patient | Healthcare services: directory and clinic locations | M11.1 hosted GET 200 |
| `public/patient/submit-support-request.php` → `/patient/submit-support-request.php` | Yes | patient | Support form: canonical submit RPC | M11.1 hosted GET 200 |
| `public/patient/support-request-details.php` → `/patient/support-request-details.php` | Yes | patient | Owned request details: submissions, messages, history RPC | M11.1 hosted GET 200 |
| `public/patient/support.php` → `/patient/support.php` | Yes | patient | Support Centre: static 21 FAQs and workflow links | M11.1 hosted GET 200 |

## doctor — 11 PHP entry points

| File / route | Linked in scanned source | Guard or entry type | Implementation and expected operation | Runtime status |
|---|---|---|---|---|
| `public/doctor/appointments.php` → `/doctor/appointments.php` | Yes | doctor | Appointment list/detail/status, same route | Authenticated runtime not run |
| `public/doctor/availability.php` → `/doctor/availability.php` | Yes | doctor | Schedule, leave and slot management | Authenticated runtime not run |
| `public/doctor/consultations.php` → `/doctor/consultations.php` | Yes | doctor | Consultation management, publication, prescription PDF | Authenticated runtime not run |
| `public/doctor/debug-upload.php` → `/doctor/debug-upload.php` | Indirect or unlinked | 404 stub | Intentional HTTP 404 stub | Authenticated runtime not run |
| `public/doctor/index.php` → `/doctor/index.php` | Yes | doctor | Dashboard: doctor-dashboard-service.php | Authenticated runtime not run |
| `public/doctor/profile-media.php` → `/doctor/profile-media.php` | Yes | doctor | Authenticated private media transport | Authenticated runtime not run |
| `public/doctor/profile-notifications.php` → `/doctor/profile-notifications.php` | Indirect or unlinked | Delegated guard or redirect | Retired notification route, HTTP 410 with My Profile guidance | Authenticated runtime not run |
| `public/doctor/profile-picture.php` → `/doctor/profile-picture.php` | Yes | doctor | Profile picture action | Authenticated runtime not run |
| `public/doctor/profile-public-preview.php` → `/doctor/profile-public-preview.php` | Yes | doctor | Authenticated public-profile preview | Authenticated runtime not run |
| `public/doctor/profile.php` → `/doctor/profile.php` | Yes | doctor | Doctor profile and profile update service | Authenticated runtime not run |
| `public/doctor/settings.php` → `/doctor/settings.php` | Yes | doctor | Doctor settings and notification preferences | Authenticated runtime not run |

## admin — 7 PHP entry points

| File / route | Linked in scanned source | Guard or entry type | Implementation and expected operation | Runtime status |
|---|---|---|---|---|
| `public/admin/index.php` → `/admin/index.php` | Yes | admin | Dashboard via Administrator views and reporting | Authenticated runtime not run |
| `public/admin/notifications.php` → `/admin/notifications.php` | Yes | admin | Recipient inbox and read actions | Authenticated runtime not run |
| `public/admin/profile.php` → `/admin/profile.php` | Yes | admin | Administrator profile | Authenticated runtime not run |
| `public/admin/report-export.php` → `/admin/report-export.php` | Yes | admin | Report export transport | Authenticated runtime not run |
| `public/admin/reports.php` → `/admin/reports.php` | Yes | admin | Report filters, monitoring and analytics | Authenticated runtime not run |
| `public/admin/support.php` → `/admin/support.php` | Yes | admin | System Support Inbox, detail, reply and status actions | Authenticated runtime not run |
| `public/admin/users.php` → `/admin/users.php` | Yes | admin | User accounts and provisioning actions | Authenticated runtime not run |

## receptionist — 1 PHP entry points

| File / route | Linked in scanned source | Guard or entry type | Implementation and expected operation | Runtime status |
|---|---|---|---|---|
| `public/receptionist/index.php` → `/receptionist/index.php` | Indirect or unlinked | Delegated guard or redirect | Protected role destination placeholder | Authenticated runtime not run |

## auth — 8 PHP entry points

| File / route | Linked in scanned source | Guard or entry type | Implementation and expected operation | Runtime status |
|---|---|---|---|---|
| `public/auth/callback.php` → `/auth/callback.php` | Yes | Flow-specific Auth/CSRF | Auth callback | Authenticated runtime not run |
| `public/auth/complete-registration.php` → `/auth/complete-registration.php` | Yes | Flow-specific Auth/CSRF | Legacy completion or recovery entry | Authenticated runtime not run |
| `public/auth/forgot-password.php` → `/auth/forgot-password.php` | Yes | Flow-specific Auth/CSRF | Shared recovery request | Authenticated runtime not run |
| `public/auth/login.php` → `/auth/login.php` | Yes | Flow-specific Auth/CSRF | Shared login and role redirect | Authenticated runtime not run |
| `public/auth/logout.php` → `/auth/logout.php` | Yes | Flow-specific Auth/CSRF | POST logout with CSRF | Authenticated runtime not run |
| `public/auth/password-required.php` → `/auth/password-required.php` | Yes | Flow-specific Auth/CSRF | Restricted staff first-login password completion | Authenticated runtime not run |
| `public/auth/register.php` → `/auth/register.php` | Yes | Flow-specific Auth/CSRF | Patient direct signup | Authenticated runtime not run |
| `public/auth/reset-password.php` → `/auth/reset-password.php` | Yes | Flow-specific Auth/CSRF | Shared reset processing | Authenticated runtime not run |

## Additional shared surfaces

`public/layout-showcase.php` and `public/ui-showcase.php` are development showcases outside the role page counts. Shared role routing lives in `app/services/auth-service.php` and `app/middleware/auth-guard.php`. Shared shell and accessibility/branding styles reside under `app/views` and `public/assets`. Review the preview and showcase policy before public deployment.

## Receptionist branch-only routes

At a706ff8 the alternative Receptionist branch contains 13 PHP entry points. They are not running on this checkout. Source uses clinic-scoped reception RPCs.

- `public/receptionist/appointment.php` → `/receptionist/appointment.php`. Delegates to Receptionist service or role view.
- `public/receptionist/appointments.php` → `/receptionist/appointments.php`. Delegates to Receptionist service or role view.
- `public/receptionist/clinic-profile.php` → `/receptionist/clinic-profile.php`. Delegates to Receptionist service or role view.
- `public/receptionist/doctor-form.php` → `/receptionist/doctor-form.php`. Delegates to Receptionist service or role view.
- `public/receptionist/doctors.php` → `/receptionist/doctors.php`. Delegates to Receptionist service or role view.
- `public/receptionist/index.php` → `/receptionist/index.php`. Delegates to Receptionist service or role view.
- `public/receptionist/inquiries.php` → `/receptionist/inquiries.php`. Delegates to Receptionist service or role view.
- `public/receptionist/inquiry.php` → `/receptionist/inquiry.php`. Delegates to Receptionist service or role view.
- `public/receptionist/report-export.php` → `/receptionist/report-export.php`. Delegates to Receptionist service or role view.
- `public/receptionist/reports.php` → `/receptionist/reports.php`. Delegates to Receptionist service or role view.
- `public/receptionist/reschedule.php` → `/receptionist/reschedule.php`. Delegates to Receptionist service or role view.
- `public/receptionist/schedules.php` → `/receptionist/schedules.php`. Delegates to Receptionist service or role view.
- `public/receptionist/time-off.php` → `/receptionist/time-off.php`. Delegates to Receptionist service or role view.
