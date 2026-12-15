# M11.4F Manual Acceptance Checklist

M11.4D and M11.4E acceptance do not automatically approve M11.4F changes. Inspect the isolated M11.4F review runtime at `http://127.0.0.1:18166/__navy-review.php`:

1. **Patient Role:** Sign in as Patient, navigate across Dashboard, Support Centre, and My Profile, open the topbar profile menu, click Log out -> Sign Out modal -> Cancel/Escape (verify no PHP session warnings or broken redirects).
2. **Administrator Role:** Sign in as System Administrator, open Appointment Monitoring (`/admin/index.php?view=appointments`) and Notifications (`/admin/notifications.php`) at desktop (`1440px`) and mobile (`390px` / `360px`), verify zero document overflow, single Log out confirmation/cancel, and valid PDF export.
3. **Doctor Role:** Sign in as Doctor, verify Profile (`/doctor/profile.php`) and Public Preview (`/doctor/profile-public-preview.php`) load cleanly without JS errors.
4. **Receptionist Role:** Sign in as Receptionist, verify dashboard, clinic-scoped views, and report PDF export preserve the accepted Navy design and functionality.
5. **Explicit Decision:** Reply with explicit acceptance of M11.4F before staging/committing M11.4F source changes.
