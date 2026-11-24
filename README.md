# Healthcare-Clinic-Management-System

Healthcare Appointment and Clinic Management System – CI6125 Group Coursework

## Authentication

Admin, Doctor, Receptionist, and Patient use the same login and logout flows.
Active staff accounts provisioned with a temporary password complete first-login
security setup before opening a protected role destination. Patients follow
the normal login flow. The role destinations currently verify access and
display development placeholders.

For local password setup, add the development runtime key once to
`CLINIC_PASSWORD_CHANGE_SECRET` in your ignored project-root `.env`. Start PHP
from the repository root:

```powershell
& 'C:\xampp\php\php.exe' -S 127.0.0.1:8000 -t public
```

Open `http://127.0.0.1:8000/auth/login.php`. Use the PHP service environment
for production keys.

Start with the [Supabase and authentication guide](supabase/README.md) for local
setup, database security, seed execution, and the verified development results.
The [typography guide](docs/typography.md) describes the shared UI type system.
