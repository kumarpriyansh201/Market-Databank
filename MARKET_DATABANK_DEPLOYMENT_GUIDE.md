# Market Databank — Production Deployment Guide

**Status:** Deployment configuration prepared; not built or deployed. Docker and Docker Compose are unavailable in the current workstation, so image build, container health, TLS, persistence and production cutover are **BLOCKED / NOT VERIFIED**. This guide does not authorize deployment.

## Architecture and build

`Dockerfile` defines a multi-stage release build:

1. Node 22 builds the Vite assets using `npm ci` and `npm run build`.
2. Official PHP 8.4.28 FPM builds production Composer dependencies from `composer.lock`, compiles required extensions and runs `composer check-platform-reqs --no-dev` inside the target runtime.
3. The application runs as UID/GID 10001, without the Composer binary or development dependencies. PHP `expose_php` and error display are disabled.
4. `nginx/nginx-unprivileged:1.31.7-alpine3.24` serves only `/var/www/html/public` on 8080 and FastCGI to the private PHP-FPM service. Static listing is disabled and sensitive paths are denied.
5. `compose.yaml` runs one app service, one unprivileged web service and one scheduler service. FPM is not published to the host; app storage is a persistent named volume and read-only in Nginx. HTTP host port is configurable via `HTTP_PORT` (default 8080); place a TLS ingress in front.

PHP 8.4 satisfies `composer.json`'s `^8.2` requirement, and `composer prohibits php 8.4 --locked` found no locked package that conflicts with PHP 8.4.28. This is metadata compatibility only: the image build and test suite on PHP 8.4 remain unverified because Docker is not installed. Official PHP lifecycle information places PHP 8.4 security support through 2028-12-31; pin images by digest for a release and rebuild regularly for security updates. See [PHP supported versions](https://www.php.net/supported-versions.php), [PHP 8.4 official image tags](https://hub.docker.com/_/php/tags?name=8.4-fpm), and [unprivileged NGINX image project](https://github.com/nginx/docker-nginx-unprivileged).

## Prepare environment and secrets

1. Copy `.env.production.example` to `.env.production` on the deployment host. The filled file is ignored by Git and Docker build context; never commit it or include it in an image.
2. Inject all values from a deployment secret manager. Supply a valid `APP_KEY`. For a genuinely new database, generate it once and store it securely before first start. **For an existing encrypted database, do not generate or rotate the key**; use the already-authorized compatible key from the secret manager after reviewing encryption and signed-URL compatibility.
3. Set `APP_URL` and `GOOGLE_REDIRECT_URI` to the actual HTTPS hostname. Update the Google OAuth console callback to exactly `https://<approved-host>/auth/google/callback`. No live hostname is assumed here.
4. Set production SMTP endpoint, TLS port, username/password and verified sender. Keep provider/API credentials blank unless approved. Keep `AI_ENABLED=false`, `MARKETS_ALLOW_AUTH_EVALUATION=false`, `MARKETS_COMMERCIAL_LICENSES_VERIFIED=false`, and `MARKETS_ALLOW_COINGECKO_NONCOMMERCIAL=false` until the actual service use and legal rights are approved.
5. Set `DB_HOST`, `DB_DATABASE`, `DB_USERNAME` and `DB_PASSWORD` for a private MariaDB/MySQL service; the normal account must not be root. If DB TLS is supported, mount the CA certificate read-only and set `MYSQL_ATTR_SSL_CA` to its in-container path. The Laravel MySQL config verifies the server certificate when a CA is configured. A missing CA means PDO TLS is not enforced by this application configuration; prefer a private provider connection or configure the CA.
6. Leave `TRUSTED_PROXIES` empty until the real ingress CIDR is known. Add only verified proxy addresses/CIDRs. Nginx forwards only the normalized remote address and forwarded scheme/port; the edge proxy must overwrite forwarded headers and must not allow an untrusted direct path to bypass TLS/host validation. Set the Nginx `real_ip` directives only for verified ingress CIDRs. The example Nginx config is an HTTP backend, not a TLS terminator.
7. `compose.yaml` forces `APP_ENV=production`, `APP_DEBUG=false`, secure/encrypted sessions, database session/cache, local persistent private storage and `QUEUE_CONNECTION=sync`. `container-entrypoint.sh` refuses a missing key, non-HTTPS URL, or debug-enabled process, then builds the per-container config cache. It never runs migrations or seeds automatically.

`TRUSTED_PROXIES=*` is not used. Avoid wildcard trust. With the Nginx FastCGI bridge, ensure the `REMOTE_ADDR` value delivered to Laravel is the original ingress peer before configuring its CIDR, and verify `Request::isSecure()` and secure-cookie behavior over the real HTTPS route before enabling HSTS. Direct access to the app/FPM port is not published.

## Database account and migration procedure

Use a separate database administrator to provision the schema and roles. Example privilege intent (replace placeholders through the DBA/secret-management workflow; do not run against the local database):

- **Runtime user:** `SELECT, INSERT, UPDATE, DELETE` on `market_databank.*` and only additional privileges demonstrated necessary by the application. Require TLS for remote DB accounts where supported. Never use root for the web or scheduler services.
- **Migration user:** only during approved deployment, grant schema migration permissions (`CREATE, ALTER, INDEX, DROP, REFERENCES` plus `SELECT, INSERT, UPDATE, DELETE` as required by Laravel migrations) on the target schema. Revoke or disable it after the migration. Do not grant global privileges.
- Both users receive separate unique secrets. Keep DB network access restricted to the app host/cluster.

Release sequence (requires founder/operator approval and a verified backup):

```sh
# Confirm deployment values are available without printing them; then validate the compose model.
docker compose --env-file .env.production config --quiet
docker compose --env-file .env.production build --pull
docker compose --env-file .env.production run --rm app php artisan migrate:status
# Back up the target DB and confirm the restore procedure before applying schema changes.
# Inject the one-time migration username/password from the secret manager into this command's environment.
docker compose --env-file .env.production run --rm -e DB_USERNAME -e DB_PASSWORD app php artisan migrate --force
docker compose --env-file .env.production up -d --scale scheduler=1
```

The `-e` names above take values from the deployment environment; never put literal credentials in the command, CI logs, shell history, or this repository. Use exactly one scheduler replica and disable any duplicate host cron/scheduler integration. Do not run `migrate:fresh`, `db:wipe`, or `db:seed` in production. The development `DatabaseSeeder` now throws in production because it creates fixed demo accounts. Provision the first admin through an approved, one-time secure process; do not ship shared credentials.

After migration: verify all migration statuses, FK constraints, `utf8mb4` charset/collation, expected row counts, indexes and application smoke tests before releasing traffic. Migrations are additive/non-destructive in this work; rollback means a tested forward repair or a full database restore under an incident-approved change, not blind `migrate:rollback` against live user data.

## Backup, import and restore

No database backup files are included in the repository or container build. Before a production schema change, create and verify a restricted destination-specific backup outside the web root; never add backup contents to Git.

For production, create encrypted backups outside the web root on a private persistent volume/object store. Restrict file mode/ACL to the backup principal and keep encryption keys separate from the dump. Example command (password is prompted from the DB client, not embedded):

```sh
umask 077
mkdir -p /secure-backups/market-databank
mysqldump --single-transaction --routines --triggers --events --hex-blob --default-character-set=utf8mb4 --host="$DB_HOST" --user="$DB_BACKUP_USER" --password "$DB_DATABASE" > /secure-backups/market-databank/market-databank-$(date -u +%Y%m%dT%H%M%SZ).sql
```

Encrypt and verify the resulting backup before moving it; never put it in the Git checkout or container context. A restore drill must use a newly provisioned, isolated verification schema/account, never overwrite production, and compare table/row counts and application behavior. Restore into production only under an approved incident plan with a current backup and a deliberate recovery point. Do not import personal user rows, password hashes, reports, sessions, AI conversations or private uploads into a public demo. Build a separate demo environment from curated synthetic/demo rows, with no production/local user table export, and create its initial admin independently.

## Persistent storage and runtime

- `app_storage` persists `storage/app/private` imports/reports, `storage/app/public` avatars, Laravel logs and writable runtime folders. The Nginx service mounts it read-only and can serve only the public storage symlink.
- The deployment platform must persist Docker named volumes (or replace them with private/public durable mounts). Many serverless/free container platforms erase local disk on restart/redeploy; do not use one unless it provides durable storage with correct permissions and backup.
- Database sessions/cache and all application records live in MariaDB/MySQL. Scheduler overlap locks use the shared database cache. Database persistence/backups are separate from the Docker volume.
- `bootstrap/cache` is image-local and re-created by the entrypoint on each app/scheduler container start. Container stdout/stderr should be retained by a bounded host log driver and/or log collector; Laravel daily logs live in the persistent storage volume.
- Nginx allows a 12 MiB request body, PHP caps each file at 10 MiB and post bodies at 12 MiB. Reconcile these limits with upstream proxy limits and actual app validation before deployment.

For a single-host starting point, plan at least **2 vCPU, 4 GiB RAM, 30–40 GiB durable application storage**, plus a separate or managed MariaDB/MySQL allocation (initially at least 2 vCPU / 2–4 GiB RAM, durable storage sized for uploads/indices/backups, and regular monitoring). This is a conservative planning estimate, not a benchmark or free-tier guarantee. Eight PHP workers may use up to 2 GiB at the configured PHP memory ceiling; review real peak RSS and reduce `pm.max_children` if needed. Add outbound HTTPS (443) to approved AI/market/news providers and SMTP TLS (typically 587); no public DB port. Require container support, health checks, TLS/custom domain, secret injection, scheduler process support, persistent storage, encrypted database backups, and outbound network support. A free plan is unsuitable if it lacks any of these.

## TLS, HTTP and security checks

- Terminate TLS at the approved edge proxy or configure Nginx TLS with managed certificates. Redirect HTTP to HTTPS and restrict direct backend access. The Compose Nginx listener itself is HTTP-only.
- The Laravel middleware sets HSTS only when `APP_ENV=production` and Laravel recognizes the request as secure. Only after validating all subdomains and proxy settings, enable/retain the chosen HSTS max age (current default one year with `includeSubDomains`). Do not preload unless the domain owner deliberately opts in.
- PHP image sets `expose_php=Off`, display errors off, logs errors to stderr and limits upload size. Verify actual response headers in the real ingress; upstream PHP/web-server overrides can re-add disclosure.
- CSP now allows local script/style/font assets and per-response nonce scripts; inline style attributes remain allowed for existing styles. The CSP and local assets need browser validation on the production image.
- Nginx denies `.env*`, `.git`, vendor/cache/private/log paths and backup-like file extensions; `autoindex off`; PHP execution is restricted to `/index.php`. Verify the effective ingress/WAF and server error page do not expose paths, traces or configuration.
- `APP_DEBUG=false`, secure/encrypted cookies, trusted-proxy CIDRs and secure host redirects are deployment requirements, not claims already verified on production.

## Scheduler and queue

`routes/console.php` registers `markets:sync` every five minutes and `markets:sync-news` every fifteen minutes. Both use `withoutOverlapping(10)`; command/service locks add provider-level overlap protection. Quotes synchronization enforces provider refresh intervals and pacing (including Alpha Vantage delay and daily quota reservation), evaluates price alerts after an authorized quote update, and records sanitized failure state. Scheduled command failures return nonzero and Laravel `onFailure` callbacks log a failure. The news service records sanitized failure counters. `schedule:work` is run by exactly one Compose scheduler service; no second system cron should run for this deployment.

`php artisan schedule:list` is configuration inspection only; it does not prove a continuous worker is running. Queue inspection found no `ShouldQueue` classes or async `dispatch()` call sites, so a queue worker is not currently required; transactional email and market alert notifications execute synchronously. If async jobs are introduced, separately configure queue storage, retry/failure monitoring and a worker; do not change `QUEUE_CONNECTION` without that work.

## Public-demo data handling

Create a fresh, separate demo database; never clone this workstation database wholesale. Do not run `DatabaseSeeder` in production. Curate synthetic/demo market rows, keep provenance labels, exclude account records and private uploads, create an admin identity from secure provisioning, and confirm market provider rights before public display/export/AI. `DatabaseSeeder` now fails closed under production, and there are no shared sample credentials documented here.

## Release verification / hosting handoff

Before traffic is enabled, complete [the final release verification](./MARKET_DATABANK_FINAL_RELEASE_VERIFICATION.md), [GitHub checklist](./MARKET_DATABANK_GITHUB_RELEASE_CHECKLIST.md), and the manual founder browser checklist in [Sprint C report](./MARKET_DATABANK_FINAL_REMEDIATION_SPRINT_C_REPORT.md). Do not deploy until Docker build/health, authenticated browser workflows, TLS/HSTS/proxy/cookies, rights gates, backup/restore, persistent storage, scheduler logs and admin provisioning are confirmed. External provider licensing remains a hard gate; no purchase was made.