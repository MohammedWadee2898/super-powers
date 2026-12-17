# Security audit — Super Powers SaaS

Status: **complete for this pass** (see "Not tested" at the end). Audit only: no application code was changed.

## How it was tested

- Commit: `519ac34` (main), in a sandbox: `php artisan serve` (8 workers), MySQL 8.0 (CI uses 8.4), `APP_ENV=production`, `APP_DEBUG=false`, HTTP only.
- Central domain `superpowers.test`; companies `alpha`, `beta`, `gamma` (each its own database) made with `tenants:create`; `alpha` and `beta` seeded with `TeamTestingSeeder` plus an accountant and a financial auditor.
- Company users of every role (super admin, branch admin, collector, data entry, accountant, financial auditor); platform admins of every role (owner, support, finance).
- Live probes with curl against the running app, plus reading the code. Scripts and raw output are under `docs/qa/security/` (`misc/probes.md` lists every probe and its answer).
- The `security-review` and `ponytail-audit` skills were not run: the session was told to stop using subagents and save usage, so their checks were done by hand. `security-review` reviews a diff, and this branch has none.
- Everything below was reproduced or is pointed to in code. Anything else is marked **unverified**.

## Findings

Severity counts: Critical 0, High 1, Medium 3, Low 12.

### High

#### H1. SSRF: a company's Super Admin makes the server call any internal URL and reads the answer

- Where: `app/Http/Requests/UpdateSmsSettingRequest.php` (`'url' => ['nullable', 'required_if:enabled,true', 'url:http,https', 'max:500']`), `app/Support/Messaging/HttpSmsGateway.php:52-61` (the request, redirects followed) and `:72-76` (the first 150 characters of the answer go into the error), `app/Http/Controllers/SmsSettingController.php:88-111` (`POST /settings/sms/test`, the error is flashed back to the page and logged).
- Reproduction (done, `docs/qa/security/ssrf/`): a listener on `127.0.0.1:9911` serving `secret.txt`. Signed in as company `alpha`'s Super Admin, `POST /settings/sms/test` with `url=http://127.0.0.1:9911/secret.txt`, `method=get`, `success_match=NEVER-MATCHES`. The listener logs the server's request, and the next page carries `flash.smsTestResult.error = "رفضت بوابة الرسائل الإرسال (200): INTERNAL-ONLY-SECRET db_password=not-a-real-secret-qa"`.
- Impact: every company (a customer, including one on trial) can reach whatever the application server can: loopback services, the private network, the cloud metadata address (`169.254.169.254`), other companies' internal endpoints. It reads 150 characters per request, maps open ports from the error text ("could not reach" against a status code), and can send GET or form POST with fields it chooses (`extra_params`, a bearer `token`). Saving the same URL makes every queued message a request too. Six tests a minute per session.
- Fix: before any request, resolve the host and refuse loopback, private, link-local and reserved ranges (IPv4 and IPv6), refuse redirects (`Http::withoutRedirecting()`), allow only ports 80/443 unless the platform owner allows another, and never show the provider's raw answer to the company (log it for the platform instead, or show only the status code). Better still: let the platform owner approve provider hosts in the panel.

### Medium

#### M1. A new company's Super Admin can replace the temporary password with `password`

- Where: `app/Providers/AppServiceProvider.php:132` (`Password::defaults(fn () => Password::min(8))`), used by `app/Http/Controllers/Auth/PasswordController.php:26`, `app/Http/Requests/Api/V2/ChangeTemporaryPasswordRequest.php:30` and the user forms.
- Reproduction: company `gamma`, first admin with its temporary password. `POST /api/v2/auth/login` returns a `change_ticket`; `POST /api/v2/password` with `password=password` answers 200 and a token.
- Impact: the only rule is 8 characters. The default first username is `admin`. The sign-in limits allow 20 guesses per username every 15 minutes from rotating addresses, enough for the most common passwords. The account is the company's Super Admin over its money data.
- Fix: `Password::min(10)->letters()->numbers()->uncompromised()` in production (or at least a deny-list of the common ones and the username), for company users and platform admins alike.

#### M2. Vulnerable Symfony and Guzzle versions are locked

- Where: `composer.lock`: `symfony/http-foundation`, `http-kernel`, `mime`, `mailer`, `routing`, `error-handler` at v7.4.26 (fixed in 7.4.27); `guzzlehttp/guzzle` 8.7.0 (fixed in 8.8.1). Raw output: `docs/qa/security/deps-ci/composer-audit.json`.
- Reachable here:
  - `CVE-2026-149603` (high): crafted multipart requests and `FileBag`. Every upload route takes multipart.
  - `CVE-2026-149622` and `CVE-2026-149602` (medium): trusted forwarded headers. Production runs behind Laravel Cloud's proxy, and the sign-in limits are keyed by `$request->ip()`.
  - `CVE-2026-149628` and `CVE-2026-151222` (high/medium): parameter names and query strings PHP reads differently.
  - `symfony/mime` header parsing (high, denial of service): the platform mails renewal reminders to a contact address typed in the panel.
- Not reachable (unverified beyond reading the config): the `HttpCache`/ESI, PostgreSQL session, Sodium session and S/MIME advisories; the app uses none of them. The Guzzle advisory concerns CLI servers reading a `Proxy` header.
- Fix: `composer update "symfony/*" guzzlehttp/guzzle` and re-run `composer audit`.

#### M3. `main` is unprotected and deploys on push; Dependabot merges without waiting for checks

- Where: repository settings (`docs/qa/security/deps-ci/github-repo-settings.txt`: `"protected":false`, no rulesets), `docs/saas/DEPLOY-LARAVEL-CLOUD.md` ("Push to deploy" on `main`), `.github/workflows/dependabot-auto-merge.yml` (calls `laravel/.github` at a pinned commit, which runs `gh pr merge --squash` straight away for minor and patch `github-actions` updates, with `contents: write`).
- Impact: nothing requires the `Tests` workflow or a review before code reaches production: one leaked token or one mistaken push goes live. An updated action is merged before its own test run finishes, and the next `Mobile release` run hands the Android signing key to it (Dependabot's five-day cooldown and SHA pins lower this, they do not remove it).
- Fix: protect `main` (require the `Tests` checks and a pull request), switch the auto-merge to `gh pr merge --auto --squash` so it waits for the checks, and put the signing secrets in a GitHub environment with a required reviewer.

### Low

#### L1. A company "remember me" cookie sent to the central domain answers 500

- Where: the central routes use the database session handler, which asks the default `web` guard for the user id (`Illuminate\Session\DatabaseSessionHandler::userId`); the `web` guard reads `users`, which the central database does not have.
- Reproduction: sign in to `alpha` with `remember=1`, then send its `remember_web_*` cookie to `http://superpowers.test:8000/panel`: 500, and the log shows `Table 'sp_central.users' doesn't exist`.
- Impact: none with host-only cookies (the default). If `SESSION_DOMAIN` is ever set to the parent domain, every company user who ticked "remember me" gets a 500 on the landing page and the panel.
- Fix: on central routes set the default guard to `platform` (`Auth::shouldUse('platform')` in the `central` middleware group) or give the session handler no user id there.

#### L2. A successful sign-in lowers the per-address counter

- Where: `app/Support/SignInThrottle.php` (`succeeded()` calls `RateLimiter::decrement` on `sign-in-address|<ip>`).
- Impact: anyone holding one valid account can alternate their own good sign-in with guesses at other usernames and never reach the 30-a-minute address limit. The per-username limits (5 a minute per address, 20 per 15 minutes) still hold, so this only widens password spraying across many usernames.
- Fix: do not decrement the address counter on success; clear only the username's own keys.

#### L3. Any visitor can lock a known username out for 15 minutes at a time

- Where: `app/Support/SignInThrottle.php` (`PER_USERNAME = 20` per 900 s, not tied to an address).
- Reproduction (code): 20 wrong passwords for `admin` from any addresses block that username's sign-in everywhere until the window ends; repeating it keeps the company's Super Admin out.
- Impact: targeted denial of sign-in. It is the price of the brute-force cap; note it, and consider alerting the Super Admin or letting an already signed-in device stay usable (it does: only new sign-ins are blocked).
- Fix: optional. Longer, stronger passwords (M1) allow a looser per-username cap.

#### L4. Sign-in answers faster for unknown usernames

- Where: `app/Http/Controllers/Api/V2/SessionController.php` (`! $user || ! $user->is_active || ! Hash::check(...)`), the same shape in the web and v1 sign-in.
- Impact: no password hash is computed for an unknown or stopped username, so response time tells which usernames exist (**unverified** by timing; read in code). The limits slow enumeration to 30 tries a minute per address.
- Fix: run `Hash::check` against a fixed dummy hash when the user is missing.

#### L5. The company-code resolver names any company and its status

- Where: `GET /api/v2/tenants/resolve?code=<code>` on the central domain (`app/Http/Controllers/Api/V2/TenantResolveController.php`), 20 a minute per address.
- Reproduction: `curl 'http://superpowers.test:8000/api/v2/tenants/resolve?code=alpha'` returns the company's name, status and address; an unknown code answers 404.
- Impact: the customer list can be enumerated by guessing short codes. Needed by the app; noted as accepted risk.
- Fix: optional: drop `status` from the answer, keep codes non-obvious.

#### L6. Dev-only and build-only npm advisories

- Root `package.json`: `vite` 8.3.5 (critical, dev server only: remote code execution when the dev server is exposed to a network); `exceljs` 4.4.0 pulls `unzipper`, `archiver`, `glob`, `uuid` advisories (Node-side code paths; the browser only writes workbooks). Raw: `docs/qa/security/deps-ci/npm-audit-root.json`.
- `apps/mobile`: 26 moderate, all in the Jest/Expo toolchain or `css-what` under `react-native-svg`. Raw: `docs/qa/security/deps-ci/npm-audit-mobile.json`.
- Fix: `npm update vite`; never run `npm run dev` with `--host` on a shared network; follow Expo's updates.

#### L7. API routes answer any origin (`Access-Control-Allow-Origin: *`)

- Where: no `config/cors.php`, so the framework default applies to `api/*`. Reproduction: `curl -X OPTIONS -H 'Origin: https://evil.test' -H 'Access-Control-Request-Method: POST' http://alpha.superpowers.test:8000/api/v2/auth/login` answers `Access-Control-Allow-Origin: *`.
- Impact: no data leak by itself (tokens are bearer headers; the web app's cookie is `SameSite=Strict` and the wildcard never allows credentials). But any website can drive sign-in guesses through its visitors' browsers, each from a different address, which weakens the per-address limits. The native app needs no CORS and the web app is same-origin.
- Fix: publish `config/cors.php` with `allowed_origins => []` (or only the company's own origin).

#### L8. No request limit on exports, heavy reports and message retries (website)

- Where: `routes/web.php:136` (`/reports/lines.csv`), the ledger and cash-box CSV, the print pages, and `routes/web.php:224` (`POST /messages/{batch}/retry`, which re-sends SMS) carry no `throttle`. API v2 has limits on all of them.
- Impact: a signed-in user (or a stolen session) can loop exports to load the database, or re-queue a failed batch repeatedly. Signed-in only.
- Fix: `throttle:20,1` on exports and prints, `throttle:6,1` on retry.

#### L9. The platform panel has no second factor, and an account's password cannot be changed or revoked

- Where: `routes/central.php` (no password, profile or admin-management route under `/panel`), `app/Models/PlatformAdmin.php` (no active flag), `app/Console/Commands/CreatePlatformAdmin.php` (the only way to make an account; the email is unique, so it cannot be re-run for the same person).
- Impact: an owner account can create, suspend, archive and delete every company. Its password is 20 random characters (good), but if one leaks, or a support employee leaves, the only remedy is editing the database by hand.
- Fix: a `platform:admin --reset` / `--disable` option at least; a TOTP second factor for the owner role.

#### L10. Dependabot watches only GitHub Actions; secret scanning and security updates are off

- Where: `.github/dependabot.yml` (one ecosystem: `github-actions`), repository settings (`secret_scanning`, `secret_scanning_push_protection`, `dependabot_security_updates`: disabled).
- Impact: the Composer and npm advisories in M2 and L6 raise no alert or pull request; a secret pushed to this public repository is not caught.
- Fix: add `composer` and `npm` (root and `apps/mobile`) to `dependabot.yml`; turn on secret scanning with push protection (free for public repositories) and add `composer audit` to the `Tests` workflow.

#### L11. Backups are compressed, not encrypted

- Where: `app/Console/Commands/RunBackup.php` (gzipped `mysqldump` and tar archives written to the `local` disk and `BACKUP_DISK`).
- Impact: whoever can read the backup bucket reads every company's subscribers, phones and money. Each company's files do stay under its own `tenant<id>/` prefix.
- Fix: encrypt each archive with a key kept outside the bucket, or enforce server-side encryption and a private bucket policy and say so in the deploy guide.

#### L12. The first row of the reports CSV is not neutralised

- Where: `app/Http/Controllers/ReportController.php:169` writes `"{$scope} — التقارير المالية"` (the branch name first) without `CsvCells::safe`, unlike the data rows.
- Impact: a branch named with a leading `=`, `+`, `-` or `@` starts that cell with a formula character. Only a Super Admin names branches. **Unverified** in a spreadsheet program.
- Fix: pass that row through `CsvCells::safe` too.

## Checked and found sound

Tenant isolation
- A company session cookie is refused on another company (302 to its sign-in), with `Host` swapped on the same address, and on the central panel. A panel session is refused on a company.
- `X-Forwarded-Host` does not change the company (not trusted).
- A company's remember-me cookie does not sign in to another company.
- Branch to branch inside one company: a branch-2 admin, collector and accountant asked for branch-1 records by ID on all 34 GET and 79 write routes that take an ID: 403 or 404 every time (`docs/qa/security/authz/branch-idor.txt`).
- An API token of `alpha` answers 401 on `beta` (v1 and v2) and 404 on the central domain. Tokens are stored hashed (`mobile_access_tokens.token_hash`).
- A v2 password change ticket of `gamma` is refused on `beta` (the ticket carries the company).
- Unknown hosts answer 404; nothing is served outside a known company or the central domains.
- Cache and rate-limit keys carry the company prefix (`app/Support/Tenancy/CacheTenancyBootstrapper.php`).

Authentication
- Sign-in throttle: the sixth wrong try in a minute is refused on the website, and the count is shared with API v1 and v2 and across upper/lower case.
- `X-Forwarded-For` does not reset the throttle (no proxy trusted outside Laravel Cloud unless `TRUSTED_PROXIES` is set).
- Forced temporary-password change: the website sends every page and write to the profile (a user and a governorate posted meanwhile were not created); API v1 refuses the sign-in; API v2 gives only a change ticket, which is not a bearer token, cannot be replayed after the change, and cannot keep the temporary password.
- Password change on the website signs out the other sessions and deletes the tokens; an admin's password reset or deactivation revokes all devices (`UserController::update`).
- A suspended company: its API answers 423 and its pages and sign-in 403 at once.
- Platform panel sign-in: limited after five wrong tries per email and address; an unknown email gets the same message as a wrong password.
- A deactivated user's token and web session stop at the next request (401), even when only the flag is changed.
- A new sign-in on the same device replaces the old token.

Authorization
- Every company GET route was opened as each of the six roles (`docs/qa/security/authz/web-get-by-role.txt`), every write route was posted to as the four lower roles (`web-write-by-role.txt`), and the same for API v1 and v2 (`api-by-role.txt`). No role reached a page or write outside its role.
- Privilege escalation tries, all refused: a collector sending `role`, `branch_id`, `max_devices` to `PATCH /profile`; a branch admin sending `company_wide`/`role` on user create and update, editing the Super Admin (403), and granting all 95 permissions to themselves, the Super Admin, another branch's admin and a collector (nothing changed).
- A real payment's edit, cancel, permanent delete and details routes answer 403 for the collector, data entry, accountant, auditor and another branch's admin; under another subscription's URL it is 404.
- API writes are made once per `operation_id`, tied to the user, the route and a fingerprint of the data (`OperationLedger`); another user's id is refused.
- Platform panel: every route as owner, support, finance and signed-out. Support and finance get 403 outside their areas; signed-out gets 401, or 419 on writes.

Input
- Raw SQL (92 uses): every interpolated part is an allow-listed direction, operator or column; values are bound.
- No `dangerouslySetInnerHTML` on user data; the one `document.write` (permission guide) escapes its text; Blade has no `{!! !!}`.
- Payment amount: negative, zero, `1e3`, three decimals, over the maximum, text, arrays, Arabic digits, hex, null and booleans are all refused (422); extra fields (`balance_after`, `branch_id`, `voucher_number`, `created_at`, `status`) are ignored or prohibited.
- Mass assignment: no model is unguarded, 72 of 74 declare their fillable fields, and no controller passes `$request->all()` to a model.
- Uploads: logo is `File::image()` PNG/JPG/WebP only (no SVG) with size and dimension limits; company forms and documents are `mimes:pdf,png,jpg,jpeg,webp`, 10 MB, stored under a random name on the private disk and served with `nosniff`.
- Path traversal on `/app/{path}` (five encodings): 404. `/.env`, `/.git/config`, `/storage/logs/laravel.log`, `/composer.json`: 404.
- CSV exports pass cells through `CsvCells::safe` (formula characters are quoted); `.xlsx` cells are written as typed text.

Browser and transport
- CSRF: a signed-in POST without a token, with a wrong token, or from another origin answers 419; `GET /logout` is 405.
- Web app cookie `sp_app_session`: `HttpOnly`, `Secure`, `SameSite=Strict`, path `/api/v2`. Sign-in with `client=web` is refused without the company's own HTTPS `Origin`; a write with the cookie is refused without `Origin`, from another origin, or from another port; the cookie does not work on API v1 or on another company; the token never appears in the body.
- Headers on every answer (pages, API, errors): CSP with a per-request script nonce, `frame-ancestors 'self'`, `X-Frame-Options`, `nosniff`, `Referrer-Policy`, `Permissions-Policy`; HSTS when the request is HTTPS. Session cookie `HttpOnly`, `SameSite=Lax`, host-only.
- No source maps in `public/build` or `resources/web-app`.
- `/health` shows only `{"status":"ok"}` without the token; the token is read from a header and compared with `hash_equals`.

Secrets and personal data
- Git history (326 commits): no private keys, cloud keys, GitHub tokens, `APP_KEY`, database or SMS passwords; no keystore or `.env` file tracked.
- Seed data (`database/seeders/data/subscriptions.csv`): made-up names and sequential `0599000xxx` numbers.
- Stored encrypted: a company's database password (`Tenant`), the first admin's temporary password until shown once (`CompanyProvisioning`), the SMS provider's password and token (`SmsSetting`, never sent back to the page). API tokens are stored as SHA-256 hashes. Platform passwords are hashed.
- Logs: the SMS log driver writes only the last three digits and the length in production; backups pass the database password in a 0600 option file, never on the command line.
- Error pages with `APP_DEBUG=false`: no query, path or trace; debug tool addresses answer 404.
- Mobile app: the token is in `expo-secure-store` on phones and in the HttpOnly cookie on the web; `allowBackup` is off.

GitHub workflows
- Every action is pinned to a commit; default permissions are `contents: read`; `Tests` runs on `pull_request` (not `pull_request_target`) with no secrets and `persist-credentials: false`; no `${{ github.event.* }}` text reaches a shell; the signing secrets are passed as environment variables, written to temporary files and removed by a trap; the APK's certificate, package and version are checked before release.

Other
- Open redirects: sign-in keeps `url.intended` only for the same host; `X-Return-To` accepts only `/dashboard`; the central sign-in builds the address from the company's stored domain.
- Per-company files: the `local` and `public` disks resolve under `tenant<id>/`.

Rate limits
- Landing request form: limited per address (the ninth post in a row was refused). Company-code resolver: 20 a minute (requests 21-25 answered 429). SMS test: 6 a minute. Message sending and disconnection warnings: 20 a minute.

## Not tested

- Behind Laravel Cloud's proxy: real HTTPS (HSTS, `Secure` cookies), how `X-Forwarded-For` and `X-Forwarded-Host` arrive, wildcard subdomains. The sandbox was plain HTTP with no proxy.
- Stored XSS in a real browser. Names and notes were checked by reading the code (React escaping, no raw HTML sinks, CSP with nonces); no page, print or panel screen was rendered with payloads.
- Queue jobs running in the right company (read in config only: `QueueTenancyBootstrapper`; the repository has `TenantIsolationTest`).
- Write routes for meter readings, cash-box audits, disconnection lists, message batches, split payments, print/Excel templates and company forms with real records: the sweep had no such records (404 before the permission check); their requests' `authorize()` were not all read.
- Backup restore, the import command, `tenants:adopt`, the scheduler commands.
- The native Android build and the service worker's offline store.
- Response-time username enumeration (L4) and the CSV title row in Excel (L12).
- Load and denial of service beyond the rate-limit probes.
- GitHub environments and Actions settings (the API refused those paths).
