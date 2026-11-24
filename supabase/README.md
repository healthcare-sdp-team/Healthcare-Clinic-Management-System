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

Keep `SUPABASE_SECRET_KEY` empty for the application. If a separate administrative process needs privileged credentials later, inject them only into that process. Use different projects and process credentials for development and production.

Serve only `public/` as the document root, without aliases to the repository root or private directories. For PHP's local server, run `php -S 127.0.0.1:8000 -t public` from the repository root. For Apache/XAMPP, set the site's `DocumentRoot` to the absolute path of `public/`. The root `.htaccess` also denies environment files when Apache honors overrides. Check that requests to `/.env` and `/.env.example` return 403 or 404 on the configured server.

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
