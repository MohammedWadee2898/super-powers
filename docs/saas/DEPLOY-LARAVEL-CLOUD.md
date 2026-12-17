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
2. **Laravel MySQL**: the central database. **(verify)** Can the app's user `CREATE DATABASE`? Three things need it: `tenants:create`, the panel's provisioning, and `backup:restore` of a company whose database is gone (it makes the database again before filling it).
   - If not, pre-create each company's database (`utf8mb4`, `utf8mb4_unicode_ci`) and give its name in the panel's "database name" field (or `tenants:create --existing-database`); for a restore, create the lost database the same way first.
3. **Object storage.** The environment filesystem is ephemeral, so attach buckets:
   - a private bucket as disk `local`, the default;
   - a public bucket as disk `public`;
   - optionally a private one as `backups`, with `BACKUP_DISK=backups`.

   The framework maps them by name (`CloudBootstrapper`, `LARAVEL_CLOUD_DISK_CONFIG`). stancl's filesystem bootstrapper prefixes each company. `league/flysystem-aws-s3-v3` is installed. `backup:run` and `backup:restore` use the Storage API only, so they work on buckets.
4. **Environment variables:**
   - app: `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://<central>`;
   - tenancy: `TENANCY_CENTRAL_DOMAINS=<central>`, `TENANCY_SUBDOMAIN_BASE=<central>`, `TENANCY_DATABASE_PREFIX=tenant_` (as in `.env.example`; the code's default without the variable is `tenant`). It names new companies' databases only: each company keeps the name it was given (a migration wrote it down for companies made before), so changing the prefix later does not move them. Company files are under `tenant<id>/` whatever the prefix;
   - queue, cache and sessions: `QUEUE_CONNECTION=database`, `DB_QUEUE_RETRY_AFTER=900`, `CACHE_STORE=database` (or `redis`: it must support atomic locks, which `onOneServer` uses across servers; `file` and `array` do not work there), `SESSION_DRIVER=database`, `SESSION_DOMAIN` empty, `SESSION_SECURE_COOKIE=true`;
   - landing and mail: `LANDING_WHATSAPP_NUMBER`, `MAIL_*`;
   - backups and health: `BACKUP_DISK`, `BACKUP_KEEP_DAYS=14`, `HEALTH_TOKEN`;
   - the companies' lifecycle (`config/platform.php`): `PLATFORM_TRIAL_DAYS=14`, `PLATFORM_REMINDER_DAYS=7,3,1`, `PLATFORM_GRACE_DAYS=7`, `PLATFORM_ARCHIVE_AFTER_DAYS=60`, `PLATFORM_PAYMENT_UNDO_HOURS=24`, `PLATFORM_CURRENCY=ILS` (a payment's currency when its plan names none);
   - `LOG_LEVEL=warning`.

   Never commit secrets: the repository is public.
   In production with an https `APP_URL` every generated URL is https (`URL::forceScheme`). Laravel Cloud's proxy is trusted by the framework; elsewhere set `TRUSTED_PROXIES`.
5. **Build command:** `composer install --no-dev --optimize-autoloader && npm ci && npm run build && (cd apps/mobile && npm ci && npm run build:web) && php artisan optimize`. **Deploy command:** `php artisan migrate --force && php artisan tenants:migrate-all` (still all that is needed: phase 7 adds central tables and one company-database column, and scheduled commands only).
   - `npm run build:web` exports the field app for phone browsers into `resources/web-app` (git-ignored), built fresh on every deploy so it always matches the API. See "Web app" below. It needs Node 20+, and tries to reach `cdp.expo.dev` (harmless when blocked).
   - The whole build took about 2.5 minutes in the dry run (mostly Composer and the Expo export), well inside the 15-minute limit.
6. **Scheduler** on (`routes/console.php`, `php artisan schedule:list` shows them all):
   - every minute `closings:process`; hourly `readings:prepare-distributions`; every 5 minutes `queue:monitor database:default --max=100`;
   - daily `backup:run` 02:30, `tenants:prune` 03:30 (old API v2 operation records);
   - the lifecycle (`LIFECYCLE.ar.md`): `platform:expire-companies` 00:20 (after the grace), `platform:archive-companies` 03:00 (final backup first), `platform:send-reminders` 09:10, and `platform:daily-digest` hourly at :40 from 07:40: it makes the day's digest once (the panel shows it at once) and mails it once; while no owner could be emailed (`emailed_at` empty) each later hour tries again.

   Each is `withoutOverlapping`, safe to run twice, and runs `onOneServer` (checked with three `schedule:run` at once: one ran). `backup:run` also holds its own lock, so a manual run during the nightly one is refused.
   **Queue:** a background process running `php artisan queue:work --tries=3 --timeout=840` (timeout below `DB_QUEUE_RETRY_AFTER`). Cloud's managed queues need `aws/aws-sdk-php` and default to a 60-second visibility timeout, below the provisioning job's 840 s: keep the database queue unless both are changed together.
7. **Domains:** the central domain, plus `*.<central>` **(verify wildcard support and certificates)**, or each company's subdomain. Add a company's own domain in Cloud and in the company's record. Check `/up`.
8. **First owner:** `php artisan platform:admin owner@example.com "Name" --role=owner`. The password is shown once.
9. **First company** from `/panel` → Companies → New. Provisioning runs on the queue.

## PHP memory and request time

- Laravel Cloud sets PHP's `memory_limit` from a share of the instance's memory; an application can raise it in `public/index.php` and `artisan` (`ini_set('memory_limit', '512M')`). Never `-1`. **(verify)** the value an instance gets and the web request timeout of the environment.
- At 10,000 subscribers the heaviest pages (`/reports` over three months, `/receivables`, `/branch-performance`) used 80-330 MB and 12-85 s in the ops QA (`docs/qa/ops.md` on the `claude/qa-ops` branch): PHP's default 128 MB fails them. Until those pages are reworked, give web instances at least 512 MB for PHP and a request timeout of 60 s or more, and keep big companies' long exports for quiet hours.
- Commands (`backup:run`, `backup:restore`, `tenants:migrate-all`) run from the CLI without a request timeout; a restore of a 10,000-subscriber company (223 MB) took 25-33 s.
- Size PHP workers to the cores: sign-in is bcrypt (`BCRYPT_ROUNDS=12`, about a quarter second of CPU each), so many sign-ins at once queue on CPU, not on the database.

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
- The publish job runs only for `main` or a `mobile-v*` tag: a manual run from another branch builds but releases nothing. The plan job treats only GitHub's "404" as "not released yet"; any other error stops the run.
- The workflow cannot build or publish without the secrets, so that part has not been run; its plan logic and pre-build checks were dry-run in the ops QA and actionlint is clean.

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
- On a new platform `scheduler` and `backup` show `warn` ("never recorded") until the scheduler has run a duty and a backup has run.
- A failed backup turns `/health` into 503 for the whole site. Any successful full `backup:run`, scheduled or by hand, clears it (a company's own run, such as a restore's safety backup, does not).
- Failing checks show to platform owners at the top of the panel.
- Failed jobs are logged. Log lines carry `tenant` (Laravel Context).

## Backups and restore

- `backup:run`, daily at 02:30, backs up each active company (database, private and public files) and the central DB, then sends them to `BACKUP_DISK` and prunes by `BACKUP_KEEP_DAYS`. A suspended company is skipped (its data does not change), and its last backups are kept, not pruned. The file backups leave out `backups/` and `archive/` (an archived company's final backups). **(verify)** `mysqldump` and `mysql` must exist in the runtime image: `backup:run` and `backup:restore` shell out to them (confirmed).
- A full run runs once at a time (its lock frees itself after 6 hours if a run is cut off). With a public `BACKUP_DISK` the copy on this server is still made, nothing is sent off the server, and the run fails (logged, and `/health` shows it).
- `backup:restore <code> [--list] [--stamp=] [--only=database|files] [--force] [--without-safety-backup]`:
  - restores one company from the local or off-server copy;
  - closes the company for maintenance while it works (web and API answer 503, its jobs are released for later, the scheduler skips it), and reopens it on success or failure;
  - takes a safety backup first, labelled `safety` in `--list` and never picked as the latest; on failure it prints the exact command to put it back;
  - when the company's database is gone (dropped, lost), creates it again with the tenancy database manager (same charset and collation as a new company's) and restores into it. The safety backup then holds the company's files alone (`backup:run --files-only`), so files uploaded after the restored backup can be put back with `--only=files`. `--only=files` alone is refused while the database is missing. Where the app's user cannot `CREATE DATABASE`, create it on the hosting panel first;
  - keeps the company's `archive/` folder as it is;
  - verifies the dump before dropping anything: it must be complete and free of GTID or binary-log statements (dumps use `--set-gtid-purged=OFF` with MySQL's mysqldump);
  - migrates the restored DB;
  - leaves other companies untouched.
- `BACKUP_DISK` must be private: a public disk is refused.
- Restore the central DB by hand: `gunzip -c … | mysql …`.
- Drill (ops QA, 10,000 subscribers, 223 MB): `backup:run` about 7 s for that company; `backup:restore` 25 s into a missing database (after creating it by hand, before this fix) and 33 s with the safety backup; per-table checksums identical afterwards. Repeat the drill on the target after the first real backups: `backup:restore <test company> --force`.

## Load test

- `node tests/Load/run.mjs --mysql=mysql://user:password@host:3306 --users=10` (or 50) times API v2's sign-in, `/me`, payments and the readers' 50-reading upload on a throwaway platform. It needs the PHP dev dependencies (`composer install` without `--no-dev`), so run it on a development or CI machine, not from the deploy build. Results go to `storage/logs/load-tests/`.

## VPS / Forge differences

- Local disks are persistent: run `storage:link`, and keep `BACKUP_DISK` off-server.
- Cron runs `schedule:run`. Supervisor or a Forge daemon runs `queue:work`, with `queue:restart` on deploy.
- nginx: `server_name <central> *.<central>`, with a wildcard certificate through a DNS challenge.
- The MySQL user needs `CREATE`. Install `mysql-client` for backups.
- Behind a load balancer or CDN, set `TRUSTED_PROXIES` (`config/trustedproxy.php`). Use `*` only when the origin is reachable through the proxy alone; otherwise anyone can spoof `X-Forwarded-For` past the sign-in limits.
