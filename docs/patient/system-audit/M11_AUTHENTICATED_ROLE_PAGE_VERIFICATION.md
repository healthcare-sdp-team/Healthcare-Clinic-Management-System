# M11.4A authenticated role page verification

Authenticated page data and browser diagnostics are blocked by access to the authorized contexts. The following fresh signed-out results on the hosted-backed verification runtime describe the guard only.

| Patient route under /patient/ | HTTP without session | Authenticated result |
|---|---:|---|
| `index.php` | 303 | Blocked by browser access |
| `services.php` | 303 | Blocked by browser access |
| `doctors.php` | 303 | Blocked by browser access |
| `doctor-profile.php` | 303 | Blocked by browser access |
| `book-appointment.php` | 303 | Blocked by browser access |
| `appointments.php` | 303 | Blocked by browser access |
| `appointment-details.php` | 303 | Blocked by browser access |
| `reschedule-appointment.php` | 303 | Blocked by browser access |
| `notifications.php` | 303 | Blocked by browser access |
| `consultations.php` | 303 | Blocked by browser access |
| `consultation-details.php` | 303 | Blocked by zero hosted published versions and browser access |
| `profile.php` | 303 | Blocked by browser access |
| `support.php` | 303 | Blocked by browser access |
| `submit-support-request.php` | 303 | Blocked by browser access |
| `my-support-requests.php` | 303 | Blocked by browser access |
| `support-request-details.php` | 303 | Blocked by browser access |

Doctor and Administrator dashboard signed-out guards returned 303. Doctor dashboard, profile, settings, availability, appointment list/detail and consultation views remain blocked for authenticated verification. Administrator dashboard, user and role management, monitoring, System Support, reports and export remain blocked. Receptionist dashboard guard returned 303. Hosted Receptionist navigation and authenticated rendering await the owner runtime and profile.

All 16 Patient files linted. All 21 FAQ entries remain in source. Interactive FAQ, responsive, authenticated PHP and JavaScript diagnostics, network data, empty states and role-scoped navigation remain pending.
