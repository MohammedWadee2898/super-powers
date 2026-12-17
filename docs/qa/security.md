# Security audit — Super Powers SaaS

Status: **in progress** (see "Progress / not yet checked" at the end). Audit only: no application code was changed.

## How it was tested

- Commit: `519ac34` (main), in a sandbox: `php artisan serve` (8 workers), MySQL 8.0 (CI uses 8.4), `APP_ENV=production`, `APP_DEBUG=false`, HTTP only.
- Central domain `superpowers.test`; companies `alpha`, `beta`, `gamma` (each its own database) made with `tenants:create`; `alpha` and `beta` seeded with `TeamTestingSeeder` plus an accountant and a financial auditor.
- Company users of every role (super admin, branch admin, collector, data entry, accountant, financial auditor); platform admins of every role (owner, support, finance).
- Live probes with curl against the running app, plus reading the code. Scripts and raw output are under `docs/qa/security/`.
- Everything below was reproduced or is pointed to in code. Anything else is marked **unverified**.

## Findings

Severity counts so far: Critical 0, High 0, Medium 2, Low 6.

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

## Checked and found sound

Tenant isolation
- A company session cookie is refused on another company (302 to its sign-in), with `Host` swapped on the same address, and on the central panel. A panel session is refused on a company.
- `X-Forwarded-Host` does not change the company (not trusted).
- A company's remember-me cookie does not sign in to another company.
- An API token of `alpha` answers 401 on `beta` (v1 and v2) and 404 on the central domain. Tokens are stored hashed (`mobile_access_tokens.token_hash`).
- A v2 password change ticket of `gamma` is refused on `beta` (the ticket carries the company).
- Unknown hosts answer 404; nothing is served outside a known company or the central domains.
- Cache and rate-limit keys carry the company prefix (`app/Support/Tenancy/CacheTenancyBootstrapper.php`).

Authentication
- Sign-in throttle: the sixth wrong try in a minute is refused on the website, and the count is shared with API v1 and v2 and across upper/lower case.
- `X-Forwarded-For` does not reset the throttle (no proxy trusted outside Laravel Cloud unless `TRUSTED_PROXIES` is set).
- Forced temporary-password change: the website sends every page and write to the profile (a user and a governorate posted meanwhile were not created); API v1 refuses the sign-in; API v2 gives only a change ticket, which is not a bearer token, cannot be replayed after the change, and cannot keep the temporary password.
- Password change on the website signs out the other sessions and deletes the tokens; an admin's password reset or deactivation revokes all devices (`UserController::update`).
- A deactivated user's token and web session stop at the next request (401), even when only the flag is changed.
- A new sign-in on the same device replaces the old token.

Authorization
- Every company GET route was opened as each of the six roles (`docs/qa/security/authz/web-get-by-role.txt`), every write route was posted to as the four lower roles (`web-write-by-role.txt`), and the same for API v1 and v2 (`api-by-role.txt`). No role reached a page or write outside its role.
- Platform panel: every route as owner, support, finance and signed-out. Support and finance get 403 outside their areas; signed-out gets 401, or 419 on writes.

Input
- Raw SQL (92 uses): every interpolated part is an allow-listed direction, operator or column; values are bound.
- No `dangerouslySetInnerHTML` on user data; the one `document.write` (permission guide) escapes its text; Blade has no `{!! !!}`.
- CSV exports pass cells through `CsvCells::safe` (formula characters are quoted); `.xlsx` cells are written as typed text.

## Progress / not yet checked

Done: tenant isolation (sessions, tokens, cache, hosts), sign-in throttles, forced password change, token life cycle, role sweeps (company and platform), SQL/XSS/CSV sinks (static), dependency audits.

Still to do:
- Branch-to-branch access inside one company (IDOR by ID with real records of another branch).
- Write routes whose record `1` did not exist in the sweep (404 before the permission check).
- Money and quantity validation (negative, huge, decimals, strings), mass assignment.
- Stored XSS live check in prints, SMS templates and the panel; file uploads (logo, imports).
- CSRF, CORS, CSP, cookies, open redirects, host-header injection.
- Secrets and PII: logs, audit logs, error pages, `/health`, `public/`, source maps.
- Rate limits on resolve, signup requests, SMS, exports.
- GitHub workflows.
- The `/app` web cookie, queue jobs, storage paths, backups.
