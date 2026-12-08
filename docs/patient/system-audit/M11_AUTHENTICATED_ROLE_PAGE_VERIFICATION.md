# M11.4A authenticated role page verification

The three Chrome contexts were independently authenticated against the hosted-backed localhost runtime. The role navigation and access guards identified Patient on 9224, Doctor on 9223 and System Administrator on 9222. A loopback runtime check confirmed the healthcare-development connection. No cookie, password or token was read. The application makes database calls on the server, so browser Network evidence covers the app responses and visible data rather than independent per-RPC status.

## Patient

| Page | Route | Result and evidence |
|---|---|---|
| Dashboard | `/patient/index.php` | PASS 200. One upcoming, zero completed and three unread after SUP001, matching the canonical counts. |
| Healthcare Services | `/patient/services.php` | PASS 200. Four service cards rendered with clinic and Doctor eligibility information. |
| Find Doctors | `/patient/doctors.php` | PASS 200. Two published Doctor cards rendered with profile and booking links. |
| Doctor Profile | `/patient/doctor-profile.php?code=…` | PASS 200. Name and specialisations matched the directory card, and two clinic addresses rendered. |
| Book Appointment | `/patient/book-appointment.php?code=…` | PASS 200. Read-only checks covered six eligible Doctor/clinic-service combinations. One showed four available dates and eight slots on the selected date. The other five showed the no-dates state. The canonical type control was absent with the flag OFF. |
| My Appointments | `/patient/appointments.php` | PASS 200. Owned appointment cards and detail links rendered. Canonical record count was four. |
| Appointment Details | `/patient/appointment-details.php?reference=APT038` | PASS 200. The Patient, Doctor, clinic, service, schedule and pending status matched the scoped record. Eligible cancellation and reschedule actions were visible. |
| Reschedule Appointment | `/patient/reschedule-appointment.php?reference=APT038` | PASS 200. The eligible appointment and scheduling form rendered. |
| Notifications | `/patient/notifications.php?filter=unread` | PASS 200. One unread support reply linked to SUP001. Three unread persisted. |
| Consultation History | `/patient/consultations.php` | PASS 200. Genuine publication empty state. |
| Consultation Details | `/patient/consultation-details.php?id=…` | BLOCKED. No genuine published version or detail link exists for acceptance. |
| My Profile | `/patient/profile.php` | PASS 200. Profile rendered under the authorized Patient. |
| Support Centre | `/patient/support.php` | PASS 200. All 21 FAQs rendered. Reminder search, combined category filter, no-results behavior and keyboard expansion with Enter passed. |
| Submit Support Request | `/patient/submit-support-request.php` | PASS 200 for read-only rendering. |
| My Support Requests | `/patient/my-support-requests.php` | PASS 200. SUP001 displayed In Progress. |
| Support Request Details | `/patient/support-request-details.php?id=…` | PASS 200. Exact SUP001 reply, history and matching timestamp rendered. |

Priority Patient pages checked at 1440, 768 and 390 px had no document overflow. No rendered PHP warnings or uncaught JavaScript exception were observed on the passed Patient pages. A favicon 404 was observed during rescheduling without impairing the page.

## Doctor

Dashboard, settings, availability, appointment table, calendar and consultation management returned 200. Availability returned real schedule rows. The authorized Doctor has zero matching appointments in the unfiltered page. Appointment detail for that Doctor is blocked by missing assigned data. The known Patient-owned appointment returned 404 under the Doctor account. Consultation and prescription acceptance is blocked by missing genuine records.

Profile and public profile preview rendered real profile content with 200 and reproducible JavaScript syntax errors. Both include the global Doctor profile script twice. The profile correction notification URL intentionally returns 410, per its source. See [confirmed defects](M11_ACTUAL_HOSTED_CROSS_ROLE_ACCEPTANCE.md).

## System Administrator

Dashboard and appointment monitoring, service demand, user activity, user management, profile, notifications, reports, System Support filtering and SUP001 details returned 200 with authorized content. User management's Patient and Doctor filters returned three and two rows respectively. The appointment monitoring row for APT038 matched the Patient portal's fields where displayed. Clinic and service data are present in monitoring filters and service reporting. No standalone clinic or service management route was identified in the verified runtime. Operational Insights report PDF returned 200 with a malformed payload. Dashboard appointment monitoring overflowed at 390 and 768 px. System Support inbox and detail remained within the measured viewport at all three widths.

## Receptionist

Hosted database deployment and the owner-controlled local application integration passed. Hosted application release and authorized Receptionist role acceptance remain pending. The recorded disposable browser run covered all 13 routes, including PDF export.
