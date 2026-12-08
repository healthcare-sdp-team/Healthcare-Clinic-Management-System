# M11.4D exact owner integration packages

The packages below refer only to the already accepted M11.4D source. The requester confirmed completion of all 20 checklist items across four roles. The original 87-file patch and closure baseline were reverified against the accepted implementation. See [controlled closure](M11_4D_CONTROLLED_CLOSURE.md).

Each owner authorizes and stages the exact files in their own target only after the prerequisites are present. Review the target differences first. On regression, revert the affected owner transfer in reverse dependency order after confirming no remaining consumers rely on it. Preserve the accepted baseline. No migration, runtime or hosted data change is bundled. Review-only test commit `ba660d8` is excluded from production transfers.

## Package UI

Owner is Shared UI with Administrator for A-02. Source review commit is `4e5267d`. Reconcile and port the M11.4C document and registry prerequisites first. Verify drawer, assets, token propagation, import silence and delivered Admin PDF.

- `app/components/layout/assets.php`
- `app/components/layout/dashboard-layout.php`
- `app/components/ui/stat-card.php`
- `app/views/availability-shared.php`
- `public/assets/css/layout.css`
- `public/assets/css/theme.css`

## Package P

Owner is Patient. Source review commit is `9fd3574`. After UI lands in the Patient target, verify all 16 routes, 21 FAQs, PJAX, CSRF and owned records.

- `app/views/patient/shell.php`
- `public/assets/css/patient.css`
- `public/patient/appointment-details.php`
- `public/patient/appointments.php`
- `public/patient/book-appointment.php`
- `public/patient/consultation-details.php`
- `public/patient/consultations.php`
- `public/patient/doctor-profile.php`
- `public/patient/doctors.php`
- `public/patient/index.php`
- `public/patient/my-support-requests.php`
- `public/patient/notifications.php`
- `public/patient/profile.php`
- `public/patient/reschedule-appointment.php`
- `public/patient/services.php`
- `public/patient/submit-support-request.php`
- `public/patient/support-request-details.php`
- `public/patient/support.php`

## Package D

Owner is Doctor. Source review commit is `b6a3b05`. After UI and availability adapter, verify profile and preview boots, calendar startup and assignment scope.

- `app/views/doctor/appointments.php`
- `app/views/doctor/consultations.php`
- `app/views/doctor/profile.php`
- `app/views/doctor/shell.php`
- `public/doctor/appointments.php`
- `public/doctor/availability.php`
- `public/doctor/profile-public-preview.php`

## Package A

Owner is Administrator with Shared UI for A-02. Source review commit is `2cc7a4f`. After UI, verify scoped routes, monitoring and delivered PDFs. A-02 stat-card is in UI, so coordinate that commit.

- `app/views/admin/admin_dashboard.php`
- `app/views/admin/profile.php`
- `app/views/admin/reports.php`
- `app/views/admin/shell.php`
- `app/views/admin/support.php`
- `app/views/admin/users.php`
- `public/admin/notifications.php`
- `public/assets/css/admin_dashboard.css`

## Package R

Owner is Receptionist. Source review commit is `d06df9d`. After UI, compare against 149e5770 and transfer the nine paths below. Verify 13 routes, clinic scope, check-in and export before separate commissioning.

- `app/views/receptionist/appointment.php`
- `app/views/receptionist/doctor-form.php`
- `app/views/receptionist/doctors.php`
- `app/views/receptionist/inquiry.php`
- `app/views/receptionist/reports.php`
- `app/views/receptionist/reschedule.php`
- `app/views/receptionist/schedules.php`
- `app/views/receptionist/shell.php`
- `public/assets/css/receptionist.css`

## M11.4E Accepted Cleanup Additions

After M11.4D's 87-file baseline, M11.4E adds the following manually accepted changes (see [M11.4E controlled closure](M11_4E_CONTROLLED_CLOSURE_REPORT.md)):

- **Package UI (Shared UI):** `app/components/layout/assets.php`, `app/components/layout/dashboard-layout.php`, `app/components/layout/sidebar.php`, `app/components/layout/topbar.php`, `app/components/ui/calendar.php`, `app/components/ui/chart-assets.php`. Must integrate before Package P and Package A.
- **Package P (Patient):** `app/views/patient/shell.php`, `public/assets/css/patient.css`.
- **Package A (Administrator):** `app/views/admin/shell.php`.
- **Package D (Doctor) & Package R (Receptionist):** Unchanged from M11.4D (`b6a3b05` and 9-file presentation boundary `d06df9d` vs `149e5770`).
- **Review-only test fixtures (excluded from production transfers):** `tests/m11-shared-foundation.php`, `tests/fixtures/patient-profile-regression.cjs`.
