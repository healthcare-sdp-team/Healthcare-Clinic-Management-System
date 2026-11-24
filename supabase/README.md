# Supabase setup

## Configure PHP and the development project

1. Use PHP 8.2 or later with the cURL extension enabled. Check with `php -v` and `php --ri curl`. Composer is optional for the rest of the project and unnecessary for this setup.
2. Create or select a development project in the [Supabase Dashboard](https://supabase.com/dashboard). Copy its project API URL and publishable key from **Connect**. For a legacy project, find the **anon** key under **Settings → API Keys**. See the [Supabase API key guide](https://supabase.com/docs/guides/getting-started/api-keys).
3. Copy `.env.example` to `.env` in the repository root if `.env` does not exist. Use plain, unquoted `NAME=value` lines. Keep unrelated settings already in the file. You can also inject these variables into the PHP process. Process variables take precedence over the file, including empty values.

| Variable | Value |
| --- | --- |
| `SUPABASE_URL` | Project API origin such as `https://your-project.supabase.co`. A local Supabase instance can use loopback HTTP such as `http://127.0.0.1:54321`. |
| `SUPABASE_PUBLISHABLE_KEY` | Project publishable key. |
| `SUPABASE_ANON_KEY` | Legacy anon JWT. Leave the publishable field empty when using this fallback. |
| `SUPABASE_CONNECT_TIMEOUT_SECONDS` | Positive integer. Defaults to 5. |
| `SUPABASE_TIMEOUT_SECONDS` | Total request timeout in seconds. Defaults to 15 and must be at least the connection timeout. |
| `CLINIC_PASSWORD_CHANGE_SECRET` | Dedicated backend Supabase secret key for the first-login completion RPC. Optional for Common Login and Logout. |

Keep `SUPABASE_SECRET_KEY` empty for the application. If a separate administrative process needs privileged credentials later, inject them only into that process. Use different projects and process credentials for development and production.

Serve only `public/` as the document root, without aliases to the repository root or private directories. For PHP's local server, run `php -S 127.0.0.1:8000 -t public` from the repository root. For Apache/XAMPP, set the site's `DocumentRoot` to the absolute path of `public/`. The root `.htaccess` also denies environment files when Apache honors overrides. Check that requests to `/.env`, `/.env.example` and `/app/config/supabase.php` return 403 or 404 on the configured server.

## Check the connection

Run from the repository root:

```sh
php tests/supabase-connection.php --config-only
php tests/supabase-connection.php
```

The first command checks URL, key format, timeout settings and cURL locally. The second makes a read-only request to the project's API settings using the configured API key. It checks reachability and the expected JSON response. User sign-in, authenticated Data API CRUD, and RLS policy behavior require separate tests once schema and application policies exist. On XAMPP, use the full path to `php.exe` if PHP is missing from PATH.

Future PHP callers can require `app/services/supabase-client.php` and call `SupabaseClient::fromEnvironment()`. Use `request()` with the intended API path, optional JSON body, and the signed-in user's access token for protected operations. The client sends the public API key separately from the user token. Supabase verifies the token and enforces database and Storage policies. Use application-defined paths and URL-encode query parameters. The client supports JSON endpoints for REST, Auth and Storage. Binary file transfers can be added when needed. Catch `SupabaseException` for request failures. HTTP failures carry the response status as the exception code.

## Maintain migrations and seeds

When the team starts local schema development, install the Supabase CLI and Docker. Run `supabase init` once from the repository root to generate `supabase/config.toml`, then review and track that configuration. Run `supabase start` to start the local stack. Generate each change with `supabase migration new descriptive_name` and keep the generated `YYYYMMDDHHMMSS_descriptive_name.sql` in `supabase/migrations/`. Apply pending changes locally with `supabase migration up --local`. Coordinate hosted deployment with the team, verify the linked project and inspect `supabase db push --dry-run` before an approved migration push. [Supabase migration guide](https://supabase.com/docs/guides/local-development/database-migrations)

`supabase/seed.sql` is the default seed entry. As tables become available, add synthetic, feature-specific SQL files under `supabase/seeds/` and list them under `[db.seed].sql_paths` in `supabase/config.toml`. Paths are relative to `supabase/` and run in list order after migrations. Keep `./seed.sql` in the list, then put referenced records before dependent records. For example, put the relevant doctor, patient and clinic seeds before the appointment seed. Use stable synthetic IDs or unique keys with `INSERT ... ON CONFLICT` so repeated runs avoid duplicates. [Supabase seed guide](https://supabase.com/docs/guides/local-development/seeding-your-database)

The CLI applies seeds on initial local startup or on `supabase db reset --local`. A reset recreates the local database. Use it only for a disposable local database. Seeds are for local development by default. Any seed run against an explicitly approved hosted development database requires confirming its identity and obtaining team approval first. Keep synthetic seeds out of production and omit `--include-seed` from production migration pushes.

## Common authentication

Serve the application at the origin root with `public/` as the document root. Open
`/auth/login.php`. Email/password verification and identity verification use
Supabase Auth. PHP reads the matching `public.user_accounts` record using the
signed-in user's access token. The UUID primary key doubles as the lookup index
and references `auth.users(id)` with cascade deletion. The account stores a
constrained role, constrained status, first-login flag, nullable replacement-session
cutoff and creation/update timestamps.
Email and password credentials remain in Supabase Auth.

| Role | Temporary destination |
| --- | --- |
| admin | /admin/index.php |
| doctor | /doctor/index.php |
| patient | /patient/index.php |
| receptionist | /receptionist/index.php |

All routes check fresh account state. Use `requireAccount('doctor')` or the
appropriate role in future protected PHP controllers. For endpoints use
`requireAccount('doctor', api: true)` for HTTP 401/403 responses. An Admin, Doctor
or Receptionist must complete security setup at `/auth/password-required.php`
while the flag is set. Patients cannot have this flag enabled. A restricted
session can open security setup and sign out. A missing account, inactive account or invalid role fails
closed. Showcase files contain public sample UI. Navigation stays empty until
business pages exist.

PHP rotates the session ID on sign-in, keeps tokens server-side and uses
HttpOnly, SameSite=Lax cookies with Secure under HTTPS. Configure Apache or the
trusted proxy to set the actual HTTPS server variable. Serve plain HTTP only on
loopback during local development. Disable PHP display_errors in deployment and
keep the session save path private. Protected responses use no-store. Inactivity
expires at 30 minutes. Access tokens refresh near expiry and protected requests
recheck Supabase identity and application account state. Logout requires POST
and CSRF and attempts to revoke the current Supabase session. An already issued
Supabase JWT can remain valid until its expiry.

The rate limiter locks a normalized email bucket for 15 minutes on the fifth
failure within 15 minutes. Use a private, writable filesystem directory outside
the web root via `CLINIC_LOGIN_LIMIT_DIR` or the default `var/login-limit`. This
file-based mechanism assumes one host, or shared storage with reliable locking.
Use a shared limiter for distributed deployments, arrange operational disk
maintenance, and retain Supabase Auth rate limits. A targeted email can be
temporarily throttled by another requester.

Authenticated users can read only their own account verification fields.
Application roles have no write privileges. The Auth bootstrap read remains
available to restricted users so PHP can render security setup. Future business
table and Storage policies must require `(select public.has_application_access())`
alongside the relevant role and ownership checks. Apply the same authorization
in business RPCs and protected PHP endpoints. The predicate denies missing,
inactive, flagged, stale or revoked sessions where the cutoff applies.

The login and first-login pages share the authentication split layout, clinic
branding and local doctor portrait. They use the button component and global
[Inter typography tokens](../docs/typography.md). The password checklist and
visibility toggles work without changing server-side validation.

### Apply the migration in development

Confirm the project uses the Data API with the public schema exposed, Email
Auth enabled, and public sign-ups disabled for this stage. Keep application
configuration on the publishable or legacy anon key.

```powershell
# For a running local Supabase stack
supabase migration up --local

# For the hosted development project, after explicit approval
supabase link --project-ref <development-project-ref>
supabase db push --remote --dry-run
supabase db push --remote
```

Run `supabase init` first if the checkout has no local CLI configuration.
Apply both versioned migrations in order. The foundation migration is
`20261124000000_create_authentication_foundation.sql`. The incremental migration
`20261124000001_enable_staff_first_login_password_change.sql` expands the
constraint, adds the completion RPC, and introduces a nullable session cutoff
for accounts that complete password setup. Existing account flags and identities
keep their current values. Review hosted history before deployment. If the
first-login version is already applied from an older checkout, deploy changes
through a new migration so the CLI applies them.

### Seed synthetic development accounts

The seeder reads the four account definitions from `supabase/seeds/authentication-fixtures.json`.
It stores the username as the display name in Supabase Auth `user_metadata.name`.
`user_accounts` stores the role, active status and first-login flag.

1. If needed, copy `supabase/seeds/authentication-seed.local.example.json` to
   `supabase/seeds/.env.authentication-seed.json`. Fill in your development
   provisioning key and the four fixture passwords once. Keep the file ignored
   by Git, outside `public/` and accessible only to the developer account.
2. Check that the local config and the application `SUPABASE_URL` point to
   `healthcare-development` (`xkpikqcytpfjezzgaxgf`). Local loopback is also
   supported for local development. Use PHP with cURL and mbstring.
3. Run this from the repository root:

```powershell
& 'C:/xampp/php/php.exe' supabase/seeds/authentication-seed.php --confirm-development
```

The Auth Admin API confirms the emails on creation. Admin, Doctor and
Receptionist start restricted. Patient starts unrestricted. Reruns preserve
existing passwords and completed setup flags. The seed config is read only
by the CLI seeder. Keep the provisioning key separate from the application
runtime key. A fresh database receives four identities and four account rows.

### Complete first-login security setup

Use a dedicated Supabase secret key for the same project as `SUPABASE_URL`.
Keep the runtime key out of client assets, Git, logs and seed configuration.
The ordinary Auth and Data API requests still
use the publishable or anon key with the user's token. The runtime secret has
Supabase service-role authority. Application code uses it only for the fixed
`complete_first_login_password_change` RPC, which can clear only the flag for
the specified active account with the expected staff role. The SQL migration
grants RPC execution only to `service_role`. Normal users keep their existing
read-only bootstrap access.

For local development, set `CLINIC_PASSWORD_CHANGE_SECRET` once in the ignored
project-root `.env`. Edit the existing line or add it if missing. Use the
development runtime key as an unquoted value and restrict file access to your
local account and the PHP service identity as needed. Keep the file outside
`public/`. Put provisioning credentials in a separate CLI process environment.

```powershell
& 'C:\xampp\php\php.exe' -S 127.0.0.1:8000 -t public
```

For production, inject `CLINIC_PASSWORD_CHANGE_SECRET` through the deployment
secret manager or protected PHP service configuration and restart the workers
when the key changes. Keep the local development `.env` out of the deployment.
An explicit PHP environment value overrides the file. An explicitly empty
value disables the runtime key even when a local value exists. If first-login
setup reports a missing or malformed key, check the PHP service environment
and the project URL before trying again.

The POST verifies CSRF and takes a per-account lock using the existing private
rate limiter directory. The password setup bucket is separate from login.
Five rejected password attempts within fifteen minutes impose a fifteen-minute
restriction. Use one PHP host or a shared filesystem with reliable locking.
PHP checks fresh account state and makes a no-op RPC call with null inputs to
verify the route and service credential before any password operation. The
development seed performs the same check before provisioning identities.
PHP verifies the current password through a fresh
Supabase password sign-in, then uses the recent user session to update the
password through Supabase Auth. The new password must be valid UTF-8, at least
12 characters, at most 72 bytes, different from the current password, and an
exact match for the confirmation. Supabase applies the project's configured
password policy. The UI strength meter provides guidance.

After a confirmed password update, PHP signs in using the new password,
revalidates the account, rotates the PHP session ID, calls the completion RPC,
then reloads the account before granting access. Other PHP sessions that
observed a restricted account must sign in again when they see the flag cleared.
The Supabase password change and flag clearance are separate operations.
If the flag remains set after the password changed, sign in or retry using
the updated password as the current password and choose a different new one.
If a network timeout leaves completion uncertain, try the most recently
submitted password first. Supabase's own rate limits and access-token lifetime
still apply. For accounts that complete setup, the RPC records the verified
replacement session's creation time. PHP and RLS business checks require a
matching live Auth session created at or after that cutoff. An older JWT can
remain valid for Supabase endpoints that use only JWT verification. Policies
for future business tables and Storage must call `has_application_access()`
to inherit the cutoff. Keep the `session_id` claim in any custom JWT hook.

### Verify authentication

```powershell
& C:/xampp/php/php.exe tests/authentication-test.php
& C:/xampp/php/php.exe tests/supabase-connection.php --config-only
& C:/xampp/php/php.exe -S 127.0.0.1:8000 -t public
```

If the XAMPP session directory is unwritable, point PHP's `session.save_path`
at a private writable directory outside `public/` before running the server.

After approved migration and seeding, use fresh browser sessions as needed to run
this integration checklist. Keep test access tokens out of browser code and logs.
Run the entire `tests/authentication-rls.sql` file in the migrated development
SQL Editor as postgres. It creates passwordless synthetic rows inside a
transaction and rolls them back. It can run before the persistent seed.

1. Sign in as each active unflagged role. Verify the mapped destination and HTTP
   403 when opening a different role's destination. Sign out through the form
   and verify that direct navigation returns to sign-in.
2. On fresh disposable fixtures, sign in as the temporary Admin, Doctor and
   Receptionist. Verify the setup form, direct dashboard denial and logout.
   Test empty, short, reused, mismatched and incorrect-current passwords.
   Complete setup and check the success notice, the mapped destination, and
   subsequent logins with the new password. Verify a Patient cannot open setup.
3. Try the inactive and missing-account fixtures and a wrong password. Compare
   the generic feedback and verify that no protected page is accessible.
4. From a private CLI using user JWTs, verify anonymous reads fail, own-account
   reads work, other-account reads return no rows, and user writes are denied.
   Invoke `has_application_access` through RPC with ordinary, restricted,
   inactive and missing-account JWTs and verify true, false, false, false.
5. In the test project, change an active account's status after login and verify
   the next protected request returns to sign-in. Test token refresh across
   access token expiry while making requests within the 30-minute idle window,
   then verify expiration after leaving a session idle for 30 minutes.
6. Verify missing and mismatched CSRF tokens return 403. Verify GET logout
   returns 405. Make five unsuccessful attempts for a fresh fixture and retry
   in another browser within 15 minutes.

Hosted authentication, token lifecycle and RLS integration require a migrated
and seeded development project. Verify flag clearance with the dedicated runtime
credential and verify that the regular and restricted user JWTs cannot call
the completion RPC. On approved disposable accounts, retain a second session
from before completion and verify that its token and refreshed token, if the
provider still refreshes it, both fail the business-access RPC afterward.
Verify the replacement session succeeds, then verify that its revoked token
fails the same check. Rehearse recovery on disposable fixtures by simulating a
flag-write failure after the password update. Normal password change, recovery,
registration, staff creation and dashboards are pending.

### Verified hosted deployment

On 24 November 2026 the migration dry run listed only
`20261124000001_enable_staff_first_login_password_change.sql`. That migration
was applied to the approved `healthcare-development` project
(`xkpikqcytpfjezzgaxgf`). The CLI labels this linked target `production`.
The fingerprint of all seven pre-existing account rows matched before and
after deployment. The staff-only constraint, own-account RLS policy,
session cutoff and security-definer RPCs were verified. Only `service_role`
can execute the completion RPC. Live anonymous requests returned HTTP 401.

The hosted Auth settings check and rollback-only RLS suite passed. The RLS
suite verified Patient access, inactive and restricted staff denial,
anonymous and user RPC denial, cross-account session rejection, old and
revoked session rejection, and replacement session acceptance. A read-only
follow-up confirmed zero persisted RLS identities or sessions and an
unchanged account fingerprint.

PHP and JavaScript syntax, authentication unit tests, mock HTTP login and
logout, and mock partial-failure recovery passed. Headless Chrome verified
keyboard order and the shared login design at 360, 768, 1024 and 1440 pixels.
Sampled contrast was 5.17:1 for white text on primary blue and 4.76:1 for
secondary text on white.

#### Final verification on 25 November 2026

The team ran the live disposable runner against `healthcare-development`
(`xkpikqcytpfjezzgaxgf`). Its terminal reported a passing no-write runtime RPC
preflight and passing Admin, Doctor and Receptionist first-login and hosted
session security flows. The runner checks restriction before completion,
flag clearance, PHP session rotation, old password rejection, new password
login, role redirects, authenticated completion RPC denial, old token denial,
refresh, revocation and logout. The team also confirmed normal login for all
four roles and rejection of inactive and missing-account fixtures.

A follow-up read-only review independently confirmed one disposable account for
each staff role. All three were active with `must_change_password = false`
and a recorded `password_session_floor`. The nine shared identities and eight
shared account rows were present. Their flags and statuses matched the expected
fixture states. All three shared temporary staff flags remained set, the inactive
fixture remained inactive and the missing-account fixture still had no account
row. Both local migrations matched the recorded hosted SQL. Hosted RLS remained
enabled and completion RPC execution was denied to anonymous and authenticated
users and granted to `service_role`.

The final review reran PHP and JavaScript syntax checks, the authentication unit
suite, local Supabase configuration validation, the mock HTTP regression and
`git diff --check`. The mock exercised CSRF, throttling, login and logout,
session rotation, and partial-failure recovery. The earlier browser and hosted
rollback-only RLS results above remain part of the verification record.

The initial hosted submission failure stopped at RPC preflight before reaching
Supabase Auth. The old handler discarded the underlying reason. The fix classifies
preflight failures, distinguishes them from uncertain password updates, records a
sanitized correlation reference, and leaves the password attempt budget intact.
The successful live run verified the configured path. The failed server process
was unavailable for determining the specific local preflight cause.

### Resume credential-dependent verification

Configure the development runtime key as described above. Run this optional
no-write preflight before starting PHP or using disposable fixtures. Stop on
failure.

```powershell
@'
<?php
require 'app/services/supabase-client.php';
try {
    $config = require 'app/config/supabase.php';
    if (rtrim($config['SUPABASE_URL'], '/') !== 'https://xkpikqcytpfjezzgaxgf.supabase.co') {
        throw new RuntimeException('Unexpected project.');
    }
    SupabaseClient::fromEnvironment()->assertPasswordCompletionConfigured();
    echo "Password completion RPC preflight passed.\n";
} catch (Throwable) {
    file_put_contents('php://stderr', "Password completion RPC preflight failed. Check the development key and project.\n");
    exit(1);
}
'@ | & 'C:\xampp\php\php.exe'
if ($LASTEXITCODE -ne 0) { throw 'Runtime preflight failed' }
```

Use the same effective configuration for the preflight and PHP server.
If a server environment variable overrides the local file, verify that the
preflight uses the same override. The PHP error log reports a password setup reference, stage, safe
category and HTTP status. A `runtime_secret_missing` or
`runtime_secret_malformed` entry fails before any hosted password request.
An `rpc_http_error` entry carries the gateway status. A status of zero for
`rpc_transport_or_response` indicates that no usable HTTP response was
available. Diagnostic entries omit credentials and response bodies.

### Run the disposable staff integration tests

After approving hosted password changes on newly created disposable accounts,
stop the old local development listener on port 8000. From the repository
root, run this block in one PowerShell window. Configure the runtime key
first using the local file or the PHP environment. Enter the existing
development provisioning key at the masked prompt. The server starts before
the provisioning key is put into the shell environment.

```powershell
$seedInput = Read-Host 'Development provisioning key' -AsSecureString
$clinicPhp = 'C:\xampp\php\php.exe'
$clinicServer = $null
try {
    Remove-Item Env:CLINIC_DEV_SUPABASE_SECRET -ErrorAction SilentlyContinue
    $clinicServer = Start-Process -FilePath $clinicPhp -ArgumentList '-S','127.0.0.1:8000','-t','public' -NoNewWindow -PassThru
    Start-Sleep -Seconds 1
    if ($clinicServer.HasExited) { throw 'PHP server could not bind to 127.0.0.1:8000' }
    $env:CLINIC_DEV_SUPABASE_SECRET = [System.Net.NetworkCredential]::new('', $seedInput).Password
    & $clinicPhp tests/first-login-live.php --confirm-development
    if ($LASTEXITCODE -ne 0) { throw 'Live integration stopped. Review the reported stage and reference.' }
} finally {
    if ($clinicServer -and !$clinicServer.HasExited) { Stop-Process -Id $clinicServer.Id }
    Remove-Item Env:CLINIC_DEV_SUPABASE_SECRET -ErrorAction SilentlyContinue
    $seedInput.Dispose()
}
```

The runner checks its project, executes the no-write RPC preflight and uses
the loopback PHP server for login, password submission and logout. The
provisioning key is needed only by the runner. It creates one uniquely named
Admin, Doctor and Receptionist per successful run with random in-memory
passwords. It prints only disposable fixture emails, stages, statuses and
safe references. The fixtures remain in the project as identifiable test
records. Each rerun creates a separate set.
