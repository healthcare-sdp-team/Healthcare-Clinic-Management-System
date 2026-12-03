# 02 — Ten-Page Hosted Visual Acceptance (`PAT006`, `127.0.0.1:9224`)

Verified on `http://localhost:8000` against `npraiavmlofapoxbvzof` as `PAT006` (`Patient Test Account`) across all 7 viewports (`1920`, `1440`, `1280`, `1024`, `768`, `390`, `320`):

| Page | Route | `h1` | 7-Width Overflow | Broken Images | JS Errors | HTTP >=400 | Status |
| --- | --- | --- | --- | --- | --- | --- | --- |
| 1. Dashboard | `/patient/index.php` | `Patient Dashboard` | `false` | `0` | `0` | `0` | **PASS** |
| 2. Find Doctors | `/patient/doctors.php` | `Find Doctors` | `false` | `0` | `0` | `0` | **PASS** |
| 3. Doctor Profile | `/patient/doctor-profile.php?doctor=DOC007` | `Doctor Profile` | `false` | `0` | `0` | `0` | **PASS** |
| 4. Book Appointment | `/patient/book-appointment.php?doctor=DOC007` | `Book Appointment` | `false` | `0` | `0` | `0` | **PASS** |
| 5. My Appointments | `/patient/appointments.php` | `My Appointments` | `false` | `0` | `0` | `0` | **PASS** |
| 6. Appointment Details | `/patient/appointment-details.php?ref=APT008` | `Appointment Details` | `false` | `0` | `0` | `0` | **PASS** |
| 7. Notifications | `/patient/notifications.php` | `Notifications` | `false` | `0` | `0` | `0` | **PASS** |
| 8. Consultations | `/patient/consultations.php` | `Consultations` | `false` | `0` | `0` | `0` | **PASS** |
| 9. Consultation Details | `/patient/consultation-details.php?id=...` | `Consultation Details` | `false` | `0` | `0` | `0` | **PASS** |
| 10. My Profile | `/patient/profile.php` | `My Profile` | `false` | `0` | `0` | `0` | **PASS** |

- **Visual Defect Fixed During Inspection:** `.dashboard-brand` text on `#0F172A` navy sidebar was dark in the initial dashboard screenshot; fixed in `public/assets/css/patient.css` (`.patient-shell .dashboard-brand, .patient-shell .dashboard-brand * { color: #FFFFFF; }`), verified `rgb(255, 255, 255)` on `rgb(15, 23, 42)` and visually confirmed in `01-dashboard-1440.png` and `10-profile-1440.png`.
- **Sanitized Screenshots Saved:** `scratch/screenshots/m16-final/01-dashboard-1440.png` .. `10-profile-390.png` (20 screenshots).
