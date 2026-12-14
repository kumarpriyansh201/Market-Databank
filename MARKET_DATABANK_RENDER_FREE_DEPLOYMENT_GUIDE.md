# Render Free Hosted Demo

> Prototype/demo only. Render Free has ephemeral storage, idle spin-down, no shell/one-off jobs or persistent disks, and is not suitable for production users or durable records.

## Render service settings

- Web Service → Docker; repository branch `main`, root `.`, Dockerfile `Dockerfile.render`.
- Build command: leave empty; Render builds the Dockerfile. Docker command: leave empty (Dockerfile entrypoint starts Nginx + PHP-FPM).
- Plan: Free; `PORT=10000`; health check path `/up`.
- The Nginx process binds `0.0.0.0:$PORT`; `/up` is Laravel's framework health route.
- The existing `Dockerfile`, `compose.yaml`, and local MariaDB setup are not used or replaced by this Render target.

## Environment setup

Use [.env.render.example](./.env.render.example) only as the list of variable names. Add values through Render's Environment dashboard. Replace `APP_URL` and Google callback with the actual `https://<service>.onrender.com` hostname. Generate a new `APP_KEY` once for this fresh deployment and never reuse the local key. Keep API, DB, OAuth, and mail credentials in Render secret fields, not this file.

Hosted demo switches must remain false: email, scheduling, uploads, external feeds, and AI. Blocked operations return HTTP 503 or command failure with a reason; do not configure a log/array mailer that would pretend mail was delivered.

## Fresh Supabase PostgreSQL database

1. Create a new Free Supabase PostgreSQL project in the nearest region. Do not import any local database or private records.
2. Supabase direct connections are IPv6-only on Free, while Render requires IPv4 for the connection path. In Supabase **Connect**, copy the **Shared Pooler → Session mode** connection string (IPv4, port 5432; use the pooler-specific username shown there). Do not use Transaction mode for Laravel migrations/session state.
3. After the disposable PostgreSQL workflow passes, configure the `supabase-provisioning` GitHub environment: variables `ALLOW_ROLE_PROVISIONING=I_APPROVE_RUNTIME_ROLE_PROVISIONING`, `SUPABASE_PROJECT_REF`, `SUPABASE_DATABASE_NAME=postgres`; secrets `SUPABASE_POOLER_HOST`, `SUPABASE_PROVISIONER_USERNAME`, `SUPABASE_PROVISIONER_PASSWORD`, `MARKET_DATABANK_RUNTIME_DB_PASSWORD`. Require a reviewer in environment settings where the repository plan/visibility supports it. Then manually run `Provision Supabase runtime role (manual)` on `main`, typing the exact project reference and database name. It requires an empty `public` schema and refuses to overwrite an existing runtime role. It creates only `market_databank_app` with DML and sequence permissions; it does not run migrations or modify records.
4. Set Render's runtime connection to `DB_CONNECTION=pgsql`, `DB_HOST`, `DB_PORT=5432`, `DB_DATABASE=postgres`, `DB_USERNAME=market_databank_app.<project-ref>`, `DB_PASSWORD` (the runtime-role secret), `DB_SSLMODE=require`, `DB_CHARSET=utf8`. Use the session-pooler host/username form shown by Supabase; store passwords only in protected secrets. The code's `pgsql` connection reads `DB_SSLMODE`.
5. **Do not deploy until PostgreSQL migration verification passes.** Local MariaDB/SQLite behavior is preserved; PostgreSQL's enum check is dropped before the existing migration changes the column type and any obsolete constraint is removed afterward, without changing rows. On this workstation Docker, PostgreSQL server tools, and PHP `pdo_pgsql` are unavailable; the complete migration sequence has not been executed against PostgreSQL here.
6. After CI verifies all migrations against disposable PostgreSQL, build the `Dockerfile.render` image on a trusted Docker host. Run one-off migrations against Supabase with a **separate private, untracked migration environment file** containing the privileged Supabase migration connection, never the Render runtime account:

   ```sh
   docker build -f Dockerfile.render -t market-databank-render .
   docker run --rm --env-file /secure/path/render-migrator.env market-databank-render artisan migrate --force
   docker run --rm --env-file /secure/path/render-migrator.env market-databank-render artisan migrate:status
   ```

   Run migrations as Supabase's `postgres.<project-ref>` connection identity so PostgreSQL's default privileges established for owner `postgres` grant the runtime role access to newly created tables and sequences. After verifying migration status, set Render to the restricted `market_databank_app.<project-ref>` account, not the migration credentials. The image includes `pdo_pgsql`; the entrypoint accepts one-off Artisan commands without starting web processes. Render Free has no shell or one-off job; do not run migrations automatically on every web start. Docker is unavailable on this workstation, so these commands have not been run here.

Supabase Free includes 500 MB, may pause after a week of low activity, and provides no automatic backups. Do not treat it as durable production storage. Render Free Postgres is not a substitute: it expires after 30 days.

## Synthetic-only demo data and administrator

Never run `DatabaseSeeder` in production. After migrations and before launch, an operator may run only `php artisan db:seed --class=HostedDemoSeeder` with `HOSTED_DEMO_MODE=true`. It creates deterministic synthetic market samples marked `DEMONSTRATION ONLY`, plus an inactive synthetic contributor with an inaccessible random password. It does not seed an administrator or use local data.

Provision the first administrator interactively from the same trusted runtime using `docker run --rm -it --env-file /secure/path/render-runtime.env market-databank-render artisan hosted-demo:provision-admin`. It prompts for email and a unique password without echoing the password; no shared/default admin credential is created. Render Free has no shell, so perform this from an approved workstation/runtime with PostgreSQL support. Never pass the password as a command-line argument.

## Free-plan limitations to accept

- Free web services sleep after 15 minutes idle and have 750 workspace hours/month; a cold start can take about a minute.
- Filesystem is ephemeral. Local uploads, avatars, imports, report files and logs are not durable; app upload routes are explicitly disabled. Add and verify external private object storage before enabling them.
- Free Render blocks SMTP egress on ports 25/465/587. Account email workflows and email alerts return explicit unavailable responses. An HTTPS mail API needs an implemented/tested transport before enabling email.
- A separate scheduler/worker is not free. `HOSTED_DEMO_SCHEDULING_ENABLED=false`; market sync does not run. Provider feeds stay disabled; no API prices are fabricated.
- AI is disabled. Database-only sessions/cache and queue `sync` are configured to avoid more services.
- Single image contains Nginx and PHP-FPM. `pm.max_children=2`, PHP `memory_limit=128M`, OPcache 64 MB are conservative initial caps only; load testing at 512 MB is still required. Render Free CPU is limited and heavy reports/charts may be slow or OOM.

Do not present this plan as a production service with availability, backups, persistent files, email, live market feeds, or scheduled freshness guarantees.
