# M11.4B actual data loading matrix

The fields below are grouped by canonical record and page projection. **H** means an observed hosted read, **D** recorded disposable behavior, **S** static or configuration, and **U** source present with hosted behavior unverified. Roles retain controllers, validation and credential boundaries. Direct names in the last column are source references, not a claim that the browser observed each request or that every fallback is deployed.

## patient

| Route | Fields, source, scope and actions | Classification | Direct data references |
|---|---|---|---|
| `/patient/appointment-details.php` | Owned reference; detail bundle, clinic location, published consultation lookup; cancel and reschedule-response POSTs. | H · authenticated page evidence | `findPublishedConsultationIdForAppointment`, `getBookedConsultationTypes`, `getClinicAddresses`, `getProfile`, `getUnreadNotificationCount`, `loadAppointmentDetailBundle` |
| `/patient/appointments.php` | Owned appointments bundle with legacy reads; links by reference; filters and pagination stay role-owned. | H · authenticated page evidence | `getBookedConsultationTypes`, `getProfile`, `getUnreadNotificationCount`, `loadAppointmentsBundle`, `resolveAppointmentDoctorCodes` |
| `/patient/book-appointment.php` | Public Doctor code and eligible clinic-service UUID; slots RPC; CSRF preview then booking RPC. | H · authenticated page evidence | `bookAppointment`, `getAvailableBookingDates`, `getClinicAddresses`, `getConsultationTypes`, `getDoctorByCode`, `getEligibleClinicServices`, `getProfile`, `getServicesDirectory`, `getUnreadNotificationCount`, `prefetch` |
| `/patient/consultation-details.php` | Owned published version bundle or summary fallback; UUID route and appointment back-link. | U · no published data | `findPublishedConsultationAppointmentId`, `getProfile`, `getUnreadNotificationCount`, `loadAppointmentsBundle`, `loadConsultationDetailBundle` |
| `/patient/consultations.php` | Owned consultation history and appointment references; empty state when no publication. | H · authenticated page evidence | `getConsultationHistory`, `getProfile`, `getUnreadNotificationCount`, `loadAppointmentsBundle`, `prefetch` |
| `/patient/doctor-profile.php` | Exact public Doctor code; specialties, published assignments and eligible clinic addresses; Book link. | H · authenticated page evidence | `getClinicAddresses`, `getConsultationTypes`, `getDoctorByCode`, `getProfile`, `getServicesDirectory`, `getUnreadNotificationCount`, `prefetch` |
| `/patient/doctors.php` | Published directory and eligible service assignment/slot projection; profile and booking by Doctor code. | H · authenticated page evidence | `getClinicAddresses`, `getConsultationTypes`, `getDoctors`, `getProfile`, `getServicesDirectory`, `getUnreadNotificationCount`, `prefetch` |
| `/patient/index.php` | Owned dashboard bundle or legacy reads; eligible offerings and recipient unread notifications. | H · authenticated page evidence | `getAppointmentHistory`, `getEligibleClinicServices`, `getNotifications`, `getProfile`, `getUnreadNotificationCount`, `loadDashboardBundle` |
| `/patient/my-support-requests.php` | Canonical submission list, category/status; detail by submission UUID. | H · authenticated page evidence | `getProfile`, `getSupportRequests`, `getUnreadNotificationCount` |
| `/patient/notifications.php` | Notifications bundle/fallback; mark-read POSTs; canonical links by reference/UUID. | H · authenticated page evidence | `getProfile`, `getUnreadNotificationCount`, `loadNotificationsBundle`, `resolveAppointmentReferencesByIds`, `resolveNotificationRecordReferences` |
| `/patient/profile.php` | Own profile and eligible preference catalog; CSRF protected profile/preference writes. | H · authenticated page evidence | `arePreferencesSchemaAvailable`, `getPreferenceCatalog`, `getProfile`, `getUnreadNotificationCount`, `prefetch` |
| `/patient/reschedule-appointment.php` | Reference→owned appointment; slot UUID and expected version; CSRF protected reschedule. | H · authenticated page evidence | `getBookedConsultationTypes`, `getProfile`, `getRescheduleAvailableDates`, `getRescheduleContext`, `getUnreadNotificationCount` |
| `/patient/services.php` | Directory groups eligible offerings by service, clinic and Doctor; filtering and booking/navigation. | H · authenticated page evidence | `getClinicAddresses`, `getConsultationTypes`, `getProfile`, `getServicesDirectory`, `getUnreadNotificationCount`, `prefetch` |
| `/patient/submit-support-request.php` | Eligible clinic and owned appointment selectors; canonical submit RPC with request key. | H · authenticated page evidence | `getAppointmentsForSelection`, `getClinics`, `getProfile`, `getUnreadNotificationCount`, `submitSupportRequest` |
| `/patient/support-request-details.php` | Owned submission UUID; canonical messages and status events; back to list. | H · authenticated page evidence | `getProfile`, `getSupportRequest`, `getUnreadNotificationCount` |
| `/patient/support.php` | 21 static FAQ entries, client category/search and keyboard disclosure; links to support flows. | H · page, S · FAQs | `getProfile`, `getUnreadNotificationCount` |

## doctor

| Route | Fields, source, scope and actions | Classification | Direct data references |
|---|---|---|---|
| `/doctor/appointments.php` | Assigned Doctor appointments, filters and care history; status/proposal actions remain server-authorized. | H · authenticated page evidence | `appointment_slots`, `change_doctor_appointment_status`, `get_doctor_appointment_details`, `list_doctor_appointments`, `list_doctor_care_history` |
| `/doctor/availability.php` | Own Doctor assignments/settings, schedules and slots; protected schedule, block and leave actions. | H · authenticated page evidence | `appointment_slots`, `appointments`, `decide_clinic_leave`, `doctor_clinic_assignments`, `doctor_clinic_consultation_settings`, `doctor_leaves`, `doctor_profiles`, `doctor_schedules`, `mark_doctor_module_notification_read`, `request_clinic_leave`, `save_clinic_consultation_settings`, `save_doctor_schedule`, `set_doctor_slot_block` |
| `/doctor/consultations.php` | Assigned appointment, version and prescription context; start/save/publish/amend actions. | H · authenticated page evidence | `amend_doctor_consultation`, `appointment_slots`, `consultation_versions`, `consultations`, `doctor_consultation_read_context`, `get_doctor_appointment_details`, `list_doctor_consultations`, `prescription_items`, `start_doctor_consultation` |
| `/doctor/debug-upload.php` | Disabled diagnostic. Source returns 404 with no data dependency. | S · disabled 404 | — |
| `/doctor/index.php` | Own Doctor identity, appointments, schedule, availability and module notifications. | H · authenticated page evidence | `appointment_slots`, `mark_doctor_module_notification_read` |
| `/doctor/profile-media.php` | Media service and authorized profile context; media response endpoint. | U · binary | `media`, `profile` |
| `/doctor/profile-notifications.php` | Intentional HTTP 410; no consumer shell adoption. | S · retired 410 | — |
| `/doctor/profile-picture.php` | Profile service upload/delete validation; action endpoint, no generic visual wrapper. | U · action | `deletePicture`, `profile`, `updatePicturePath`, `uploadPicture` |
| `/doctor/profile-public-preview.php` | Doctor profile plus assigned clinics/services; read-only preview. | H · duplicate script error | `assignments`, `profile` |
| `/doctor/profile.php` | Own profile plus assignments; CSRF profile and related media workflows. | H · duplicate script error | `assignments`, `profile`, `update` |
| `/doctor/settings.php` | Role configuration and profile destinations; no business-data feed inferred. | H · authenticated page evidence | — |

## admin

| Route | Fields, source, scope and actions | Classification | Direct data references |
|---|---|---|---|
| `/admin/index.php` | Admin monitor RPCs; date/status/clinic/Doctor/service filters; aggregate tables and charts. | H · 390/768 px monitoring overflow | `admin_monitor_appointments`, `admin_monitor_services`, `admin_monitor_users`, `clinics`, `doctor_profiles`, `healthcare_services` |
| `/admin/notifications.php` | Recipient-scoped notification service and authorized destinations; CSRF POSTs. | H · authenticated page evidence | `getIdentity`, `getUnreadNotificationCount` |
| `/admin/profile.php` | Admin profile RPC/service, credential actions and guarded self-deactivation. | H · authenticated page evidence | — |
| `/admin/report-export.php` | Same report filters/RPCs as HTML, binary GET; malformed prefix and trailer. | H · malformed binary | — |
| `/admin/reports.php` | Report RPCs for bookings, cancellations, clinics and services; filter/paginate, export current filters. | H · authenticated page evidence | — |
| `/admin/support.php` | System Administrator check, canonical support RPCs and reply/status POST actions. | H · authenticated page evidence | — |
| `/admin/users.php` | Admin users overview/detail, step-up and scope; guarded account provisioning and status actions. | H · authenticated page evidence | — |

## receptionist

| Route | Fields, source, scope and actions | Classification | Direct data references |
|---|---|---|---|
| `/receptionist/appointment.php` | Clinic-scoped detail; check-in/version, cancellation and no-show actions. | D · hosted application pending | `reception_appointment_detail` |
| `/receptionist/appointments.php` | Clinic-scoped list with range, Doctor, service and status. | D · hosted application pending | `reception_list_appointments` |
| `/receptionist/clinic-profile.php` | Scoped clinic read/update; validated clinic contact and operating hours. | D · hosted application pending | `reception_get_clinic` |
| `/receptionist/doctor-form.php` | Scoped Doctor search/list, registration and assignment changes. | D · hosted application pending | `reception_find_doctor`, `reception_list_doctors` |
| `/receptionist/doctors.php` | Scoped list and service removal/update action. | D · hosted application pending | `reception_list_doctors` |
| `/receptionist/index.php` | Clinic-scoped totals and dashboard links. | D · hosted application pending | — |
| `/receptionist/inquiries.php` | Canonical clinic submissions, category/status filters and detail links. | D · hosted application pending | `reception_list_inquiries` |
| `/receptionist/inquiry.php` | Canonical detail, reply and status update; request keys and clinic scope. | D · hosted application pending | `reception_inquiry_detail` |
| `/receptionist/report-export.php` | Same scoped report data and date filters as HTML; binary output. | D · hosted application pending | — |
| `/receptionist/reports.php` | Clinic-scoped report RPC, date filters and PDF link. | D · hosted application pending | — |
| `/receptionist/reschedule.php` | Scoped appointment and valid slots, expected version plus POST. | D · hosted application pending | `reception_appointment_detail`, `reception_reschedule_slots` |
| `/receptionist/schedules.php` | Scoped calendar/date range and optional Doctor filter. | D · hosted application pending | `reception_schedule` |
| `/receptionist/time-off.php` | Scoped leave status list and authorized decision POST. | D · hosted application pending | `reception_list_leave` |

## auth

| Route | Fields, source, scope and actions | Classification | Direct data references |
|---|---|---|---|
| `/auth/callback.php` | Auth callback mode, intent/session and approved redirect flow; dedicated Auth surface. | U · source and prior disposable checks | — |
| `/auth/complete-registration.php` | Authorized pending registration intent and provisioning flow. | U · source and prior disposable checks | — |
| `/auth/forgot-password.php` | Recovery flow, rate and response privacy; mailbox delivery depends on configured Auth runtime. | U · source and prior disposable checks | — |
| `/auth/login.php` | Shared authentication and session/account gate; first-login and role destination routing. | H · genuine role sessions | `login`, `logout` |
| `/auth/logout.php` | CSRF protected logout POST; redirect, no shell. | D · shared Auth evidence | — |
| `/auth/password-required.php` | Restricted authenticated session plus required-password workflow. | U · source and prior disposable checks | `changeFirstLoginPassword` |
| `/auth/register.php` | Registration validation, eligible preference reference data and trusted provisioning dependency. | U · source and prior disposable checks | — |
| `/auth/reset-password.php` | Recovery state and password validation; token handling remains in Auth. | U · source and prior disposable checks | `resetPassword` |

## Query, state and navigation rules

- Patient dashboard and appointment reads use `get_patient_dashboard_bundle`, `get_patient_appointments_bundle`, and `get_patient_appointment_detail_bundle` where available, with scoped fallbacks. Upcoming applies the page's future and active-status predicate, never cancelled. Completed is its own status. Observed counts were 1 upcoming, 0 completed, 3 unread after SUP001. The canonical Patient had four appointments in total. Compare the exact same status and date filters when verifying counts.
- Directory uses `list_public_doctors`, `list_patient_services_and_availability`, `list_eligible_clinic_services`, `list_patient_clinic_locations`, and `list_doctor_booking_slots`. Eligible published active assignments join available slots and offerings. Appointment reads and writes resolve owned references, slot UUIDs and version conditions. Writes include `book_doctor_appointment`, `reschedule_patient_appointment`, `cancel_patient_appointment` and `respond_to_doctor_appointment_reschedule`. Keep Package F gated.
- Consultation history/detail uses published versions, `get_patient_consultation_detail_bundle` or `get_patient_consultation_summary`, and corresponding prescription items. Record genuine empty states separately from error/deny states. Notifications use `get_patient_notifications_bundle` or scoped fallback; keep recipient identity and destination existence checks. Support uses `submit_support_request` and scoped reads of canonical submissions/messages plus `list_patient_support_status_history`.
- Doctor lists use assignment-filtered table/calendar modes, typed date/status filters, allowlisted sorting and paging. The authorized Doctor had zero assigned appointments. Administrator monitoring aggregates by period and filters; appointment, user, clinic and service denominators differ. Report pagination is HTML-only where specified and PDF uses the same validated filter range. System Support search, sorting and paging are server-side; only system inquiry, complaint and feedback appear.
- Receptionist dashboard uses `reception_dashboard` and reports use `reception_report`. Both are clinic-scoped. Preserve date and appointment status filters, distinguish repeated occurrences, and keep check-in eligibility server-derived. Review every metric against the RPC response and matching time window before runtime release.
- Server-rendered workflow pages initially block on their read. Preserve existing documented loading, retry/error, empty and filtered-empty behavior. Never show an empty authorized list when an RPC errored. Client-enhanced navigation must preserve URL filters, pagination and fallback navigation. Static FAQ text and navigation labels are legitimate documentation/configuration; the UI showcase samples are excluded from production field evidence. No confirmed business fixture was found in the audited hosted page evidence. Legacy profile and engineering diagnostic paths require explicit scope review before generic navigation adoption.
