# Deploying Super Powers on Laravel Cloud (short)

The owner's step-by-step guide, in Arabic, is `DEPLOY-LARAVEL-CLOUD.ar.md`; this is its technical summary. Items marked **(verify)** could not be confirmed from Laravel Cloud's documentation when this was written.

## Shape

- One central MySQL database: tenants, domains, plans, platform admins, queue, cache.
- One MySQL database per company.
- Disks `local` (private) and `public`, each company under `tenant<id>/`.
- A queue worker, and the scheduler every minute.
- The central domain (landing page, `/panel`) plus `<code>.<TENANCY_SUBDOMAIN_BASE>` or a company's own domain.

## Steps

1. **Application** from the GitHub repo, branch `main`, PHP 8.3+, environment `production`, with **Push to deploy** on: every merge to `main` builds and runs the deploy command. That is the owner's setting in Laravel Cloud, not a GitHub workflow.
2. **Laravel MySQL**: the central database. **(verify)** Can the app's user `CREATE DATABASE`?
   - If not, pre-create each company's database and give its name in the panel's "database name" field (or `tenants:create --existing-database`).
3. **Object storage.** The environment filesystem is ephemeral, so attach buckets:
   - a private bucket as disk `local`, the default;
   - a public bucket as disk `public`;
   - optionally a private one as `backups`, with `BACKUP_DISK=backups`.

   The framework maps them by name (`CloudBootstrapper`, `LARAVEL_CLOUD_DISK_CONFIG`). stancl's filesystem bootstrapper prefixes each company. `league/flysystem-aws-s3-v3` is installed. `backup:run` and `backup:restore` use the Storage API only, so they work on buckets.
4. **Environment variables:**
   - app: `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://<central>`;
   - tenancy: `TENANCY_CENTRAL_DOMAINS=<central>`, `TENANCY_SUBDOMAIN_BASE=<central>`, `TENANCY_DATABASE_PREFIX=tenant_`;
   - queue, cache and sessions: `QUEUE_CONNECTION=database`, `DB_QUEUE_RETRY_AFTER=900`, `CACHE_STORE=database` (or `redis`: it must support atomic locks, which `onOneServer` uses across servers; `file` and `array` do not work there), `SESSION_DRIVER=database`, `SESSION_DOMAIN` empty, `SESSION_SECURE_COOKIE=true`;
   - landing and mail: `LANDING_WHATSAPP_NUMBER`, `MAIL_*`;
   - backups and health: `BACKUP_DISK`, `BACKUP_KEEP_DAYS=14`, `HEALTH_TOKEN`;
   - the companies' lifecycle (`config/platform.php`): `PLATFORM_TRIAL_DAYS=14`, `PLATFORM_REMINDER_DAYS=7,3,1`, `PLATFORM_GRACE_DAYS=7`, `PLATFORM_ARCHIVE_AFTER_DAYS=60`, `PLATFORM_PAYMENT_UNDO_HOURS=24`;
   - `LOG_LEVEL=warning`.

   Never commit secrets: the repository is public.
   In production with an https `APP_URL` every generated URL is https (`URL::forceScheme`). Laravel Cloud's proxy is trusted by the framework; elsewhere set `TRUSTED_PROXIES`.
5. **Build command:** `composer install --no-dev --optimize-autoloader && npm ci && npm run build && (cd apps/mobile && npm ci && npm run build:web) && php artisan optimize`. **Deploy command:** `php artisan migrate --force && php artisan tenants:migrate-all` (still all that is needed: phase 7 adds central tables and one company-database column, and scheduled commands only).
   - `npm run build:web` exports the field app for phone browsers into `resources/web-app` (git-ignored), built fresh on every deploy so it always matches the API. See "Web app" below.
6. **Scheduler** on. Besides the closings, readings and backups it runs the lifecycle (`LIFECYCLE.ar.md`): `platform:expire-companies` 00:20 (after the grace), `platform:archive-companies` 03:00 (final backup first), `platform:daily-digest` 07:40, `platform:send-reminders` 09:10, each `withoutOverlapping` and safe to run twice. **Queue:** a managed queue or a background process running `php artisan queue:work --tries=3 --timeout=840` (timeout below `DB_QUEUE_RETRY_AFTER`). Every scheduled duty runs `onOneServer`.
7. **Domains:** the central domain, plus `*.<central>` **(verify wildcard support and certificates)**, or each company's subdomain. Add a company's own domain in Cloud and in the company's record. Check `/up`.
8. **First owner:** `php artisan platform:admin owner@example.com "Name" --role=owner`. The password is shown once.
9. **First company** from `/panel` → Companies → New. Provisioning runs on the queue.

## Mobile release

- Workflow: `.github/workflows/mobile-release.yml`. Triggers: a push to `main` that changes `apps/mobile/src/config/build.json` (the release job then creates the `mobile-v<version>` tag), a `mobile-v<version>` tag matching it, or `workflow_dispatch`.
- On `main` a `plan` job releases only a version not tagged yet and only when all four signing secrets are set; otherwise it ends green with a `::notice::`, so `main` never fails for it.
- The GitHub release carries the APK, `release.json`, and notes generated from the merged pull requests (`--generate-notes`).
- Secrets: `ANDROID_KEYSTORE_BASE64`, `ANDROID_KEYSTORE_PASSWORD`, `ANDROID_KEY_ALIAS`, `ANDROID_KEY_PASSWORD`. Use the Flutter app's key, so the new app installs as an update.
- Optional variables: `EXPO_PUBLIC_PLATFORM_API_URL` (default `https://superpowers.laravel.cloud/api/v2`) and `ANDROID_CERT_SHA256`.
- Steps:
  1. `expo prebuild`;
  2. `gradlew assembleRelease` with the injected signing properties;
  3. verify with `apksigner` (not the debug key, the given certificate) and `aapt2` (package `com.abuzayed.powercollect`, versionCode = `build` ≥ 10);
  4. publish `powercollect.apk` and `release.json`.
- To offer the release on the site, commit its `release.json` as `resources/mobile/release.json`. `MobileAppDownloadController` accepts `mobile-v*` tags only; until the first one is committed the site offers no download.
- The workflow cannot run without the secrets, so it has not been run.

## Web app (`/app`)

- The field app also runs in phone browsers at `https://<company address>/app`: the main way for iPhone users (Safari, «إضافة إلى الشاشة الرئيسية»); Android users install the APK. On the central domain `/app` asks for the company code and sends the visitor to the company's `/app`.
- Laravel serves it (`WebAppController`, `routes/app.php`) from `WEB_APP_DIRECTORY` (default `resources/web-app`): hashed files under `_expo/static/` and `assets/` with a year's cache, the page, manifest and service worker revalidated, any other path falls back to the page. Same origin as the API, so no CORS and no company-code step.
- The page sets its own CSP and cross-origin isolation (COOP/COEP; the on-phone SQLite worker needs `SharedArrayBuffer`).
- Sign-in uses an HttpOnly, Secure, SameSite=Strict cookie on `/api/v2` (`WebAppSession`), never a token in the page. It needs HTTPS in production (`APP_URL` https; the cookie is host-only, no `SESSION_DOMAIN` involved).
- The build needs Node 20+ and adds a few minutes (the mobile app's `npm ci` and the Expo export). Without a build, `/app` answers 404 and the rest of the site works.
- The app's address is `/app/` (the service worker's scope); `/app` redirects there with a 301. The web server must not strip that slash: the repository's `public/.htaccess` exempts `/app/` from its trailing-slash rule, and a VPS nginx needs no rule for it.
- Before the first release, check `https://<company>/app/` on an iPhone: sign in, add to the home screen, reopen offline.

## Monitoring

- `/health`, on any host, answers 200 or 503. With the `X-Health-Token` header (header only, never the query string), it also lists the checks:
  - the central DB;
  - queue size against `HEALTH_QUEUE_BACKLOG`;
  - failed jobs in the last 24 hours;
  - the scheduler heartbeat (some scheduled duty finished within 10 minutes);
  - the backup heartbeat (succeeded within 26 hours).
- Failing checks show to platform owners at the top of the panel.
- Failed jobs are logged. Log lines carry `tenant` (Laravel Context).

## Backups and restore

- `backup:run`, daily at 02:30, backs up each active company (database, private and public files) and the central DB, then sends them to `BACKUP_DISK` and prunes by `BACKUP_KEEP_DAYS`. A suspended company is skipped (its data does not change), and its last backups are kept, not pruned. **(verify)** `mysqldump` must exist in the runtime image.
- `backup:restore <code> [--list] [--stamp=] [--only=database|files] [--force] [--without-safety-backup]`:
  - restores one company from the local or off-server copy;
  - closes the company for maintenance while it works (web and API answer 503, its jobs are released for later, the scheduler skips it), and reopens it on success or failure;
  - takes a safety backup first, labelled `safety` in `--list` and never picked as the latest; on failure it prints the exact command to put it back;
  - verifies the dump before dropping anything: it must be complete and free of GTID or binary-log statements (dumps use `--set-gtid-purged=OFF` with MySQL's mysqldump);
  - migrates the restored DB;
  - leaves other companies untouched.
- `BACKUP_DISK` must be private: a public disk is refused.
- Restore the central DB by hand: `gunzip -c … | mysql …`.

## VPS / Forge differences

- Local disks are persistent: run `storage:link`, and keep `BACKUP_DISK` off-server.
- Cron runs `schedule:run`. Supervisor or a Forge daemon runs `queue:work`, with `queue:restart` on deploy.
- nginx: `server_name <central> *.<central>`, with a wildcard certificate through a DNS challenge.
- The MySQL user needs `CREATE`. Install `mysql-client` for backups.
- Behind a load balancer or CDN, set `TRUSTED_PROXIES` (`config/trustedproxy.php`). Use `*` only when the origin is reachable through the proxy alone; otherwise anyone can spoof `X-Forwarded-For` past the sign-in limits.
