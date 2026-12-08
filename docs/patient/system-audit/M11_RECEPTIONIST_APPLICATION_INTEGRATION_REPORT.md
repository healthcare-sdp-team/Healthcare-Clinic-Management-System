# M11.3H Receptionist application integration

The authenticated hosted follow-up verified the Patient → Receptionist guard returns 403. Hosted Receptionist rendering, clinic ownership and check-in presentation remain pending an owner-approved application release and an existing authorized Receptionist profile.

The exact approved patch applied cleanly to pinned Receptionist commit `a706ff806dff3a0b4fff9454d7ffa211065a98d0` in the separate `review/m11-receptionist-integration` worktree. Local integration commit is `149e5770ab1413ea6fbaad9adf360893d83d89d9`. GitHub Receptionist HEAD was independently verified at the pin. The patch changes only `app/services/receptionist-service.php` and the `appointment.php`, `inquiries.php` and `inquiry.php` views in `app/views/receptionist`. The four changed PHP files linted and Git whitespace checks passed.

All 13 routes were preserved. The recorded authenticated disposable run reached dashboard, appointment list and detail, rescheduling, doctors and doctor form, clinic profile, schedules, time off, inquiry list and detail, reports and PDF export. It verified real Auth and PostgREST access, timing states, occurrence messaging, clinic scope and responsive inquiries at 375, 768 and 1440 px. Fresh isolated SQL verification covered all check-in race orderings. The full route browser run was retained from M11.3G.

Hosted database release is complete. Application runtime release and authenticated hosted Receptionist acceptance are pending. The owner needs to adopt the local review commit into a specified owner branch and identify an approved release target and existing authorized Receptionist profile. The review branch has no remote push.
