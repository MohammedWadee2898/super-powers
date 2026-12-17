# QA: final regression on main

**Commit tested:** `134537d` (merge of #117). `origin/main` did not move during the run, so PR 119 ("Fix QA leftovers") was **not** part of it and the reruns of the default and `--reports` suites were not needed.
**Date:** 2026-12-17. **Environment:** Ubuntu 24.04 container, PHP 8.3.6, MySQL 8.0.46 (sandbox apt package; CI uses 8.4), Node 22, `composer install` + `npm ci` + `npm run build`. All data is fake (`example.test`, 059xxxxxxx).

## Verdict

No Critical or High finding. Every browser suite passed, the whole lifecycle ran on MySQL without a 5xx, and the report numbers match independent SQL (9/9 and 60/60, the same as the earlier result). One Medium gap remains: a company whose database is missing answers 500, not 503 (the fix is PR 119, not merged).

## Results

| Area | Result | Notes |
|---|---|---|
| Browser suite: default (`run.mjs`) | PASS | 142 s, 13 steps (sign-in, readings, approval, collector payments, box closing) on SQLite |
| `--a11y` | PASS | 55 s |
| `--print` | PASS | 15 s |
| `--statement-actions` | PASS | 10 s |
| `--reports` | PASS | 22 s |
| `--platform` | PASS | 77 s |
| `--branches` | PASS | 25 s |
| `--readings` | PASS | 44 s |
| `--access` | PASS | 9 s |
| `--landing` | PASS | 15 s |
| Lifecycle on MySQL: company creation | PASS | `tenants:create lifecycle` then `demo:seed lifecycle` (2 branches, 60 subscribers, approved week, mixed payments) |
| Lifecycle: Super Admin sign-in | PASS | First sign-in forces a password change; a password containing the username is refused as guessable (expected rule), a strong one works |
| Lifecycle: 21 pages as Super Admin at 1440 px | PASS | All 200, no JS errors, no horizontal overflow (dashboard, statement, payments, cash boxes and report, readings, receivables, ledger, branch performance, audit, users, settings, `/reports` + boxes/debts/statement sections) |
| Lifecycle: 5 pages at 390 px | PASS | No horizontal scroll |
| Lifecycle: branch collector | PASS | Signs in; dashboard, payment summary, cash boxes open. Cash payment 12.50 on a subscriber owing 149.50: balance 137.00 |
| Lifecycle: reading approval | PASS | Reading synced from the app (37 kWh at 1.50 = 55.50) approved by the branch manager (`approved_by` = manager) |
| Lifecycle: box closing | PASS | Manager receives the collector's cash box and the bank-transfer box; both become `received` and a new open cash box is created. The closing workflow was already started by the seeder (a second «start» is refused with 422, as it should be). The branch-closing completion screens were not walked by hand; the default suite covers that path |
| Lifecycle: reports, CSV, print | PASS | `/reports/lines.csv` (18 KB), `/reports/lines.json`, `/ledger?format=csv` (14 KB), `/reports` print summary and lines, statement print preview: all 200 with Arabic headers and period lines |
| Reports verification `verify_reports.php` | PASS 9/9 | The 9 scope/period combinations of `docs/qa/reports.md` (branch 1, branch 2, all, the 00:30/01:30 day, the 987,654.32 day, DST day, DST-crossing range, empty day, today) |
| Reports verification `verify_statements.php` | PASS 60/60 | "all 60 statements match" |
| API v2 smoke (mobile-style token) | PASS | `POST /auth/login` 200, `GET /brand` 200, `GET /reading-assignments` 200 (after the manager assigned and published a box), `POST /reading-assignments/sync` 200 `accepted` and an identical replay returns the same result, `GET /collections/today` 200 for the collector (403 `forbidden` for the reader, who has no collection permission), `POST /auth/logout` 204 and the token then gets 401 |
| API v2 suspended company | PASS | After suspending: `/me`, `/collections/today`, `/reading-assignments` and login answer **423**; `/brand` still 200; **logout still 204**; the web app answers 403. Reactivating restores normal service |
| API v2 missing company DB → 503 | NOT MERGED | PR 119 is not on main. Current behaviour on main: **500** (see F1) |

## Failures and open items

### F1 — Medium: missing company database answers 500
Expected 503 per PR 119; not merged, so this is the known gap, recorded for completeness.

Reproduce: `php artisan tenants:create ghost "Ghost Co"`, then `mysql -e "DROP DATABASE tenantghost"`, then `curl -H 'Accept: application/json' http://ghost.localhost:8000/api/v2/brand` → **500** `{"message":"حدث خطأ في الخادم…"}`; `GET http://ghost.localhost:8000/login` → 500. Log: `TenantDatabaseDoesNotExistException: Database tenantghost does not exist.` Other companies were unaffected.

### Not app failures (test-harness drift, for whoever reruns this)
These came from running `docs/qa/reports/scripts` on today's main, not from the app:
1. `seed.php` needs 2 branches, tariffs and circuit breakers to exist first (an earlier session created them by hand); I created them from the same model calls `demo:seed` uses. So the data differs from the earlier run (the earlier closing figures like 992,743.38 are not reproduced; each run's own SQL expectation was compared instead).
2. `seed.php` loads `$admin` before it clears `must_change_password`, so on a brand-new company its first run writes nothing (302 to `/profile`, counted as OK); a second run does the whole seed (177 approved readings).
3. `boot.php`: the first in-process request with `X-Inertia-Version` returns 409 because the version is only known after one request has gone through the kernel, so every report page came back `null` ("14 mismatches"). I added one warm-up request to my scratch copy; no repository file was changed.
4. `pay.php`/`pay2.php`: the 20 USD payment is refused (no USD rate set in the currencies page, which the earlier session set by hand); `cancel 153` is a CLI "headers already sent" error from the script's own `echo`; `cancel 305` (403) and `cancel 306` ("this action is not allowed for this transaction") were investigated afterwards: both are correct behaviour, see "Cancel 305 and 306" below. The 112 payments, deletions and boxes were created and all report figures still matched SQL.

### Cancel 305 and 306 (investigated): correct behaviour, the script is stale
Both lines are ordinary cash payments (305: 40.00 on subscriber 5, 306: 33.33 on subscriber 6, branch 1). `pay.php` asks the action route to `cancel` them; I reproduced each refusal against the demo data.

| Line | Actor | Refused by | Rule | Verdict |
|---|---|---|---|---|
| 305 | collector `qa_col1a`, same day | **403** from `ApplySubscriptionTransactionActionRequest::authorize()` | `can('view', subscription)` is false for this collector (no subscriber-account access), and `TransactionActions::actorMay` is false for every action (a collector holds none of `DeleteTransactions`, `ForceDeleteTransactions`, `RefundPayments`, `CorrectTransactions`, `AmendTransactionDetails`) | Correct: collectors cannot change ledger lines |
| 306 | Super Admin, 3 days later | **422** `This action is not allowed for this transaction` (`TransactionActions::applyAction`) | `availableActions` for it is `["edit_metadata","refund"]`: `businessAvailableActions` gives a payment only `delete` (when it is the last line of the account) or `refund` (when it is not), never `cancel`. `cancel` exists only for invoice-like lines (charges, reading bills). Subscriber 6 has later lines, so only refund is offered | Correct: a payment that is not the account's last line is refunded, not cancelled |

The same logic is in the code at 519ac34 (the commit the earlier reports QA ran on), so nothing changed; `pay.php`'s `cancel` on a payment should be `delete` (last line, same day) or `refund`. Neither refusal is a bug. Not checked: whether the earlier session's collectors had extra permissions granted by hand.

### Notes
- Collectors cannot open `/subscriptions` (403), but can pay through `/payments/search` and the payment form. I assumed this is the permission design; I did not check it against the spec.
- The container's Playwright expects a different Chromium build than the pre-installed one, so the browser suites were run with `PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH=/opt/pw-browsers/chromium`.

## How to repeat
```
mysqld_safe & ; mysql -e "CREATE USER sp IDENTIFIED BY 'sp'; GRANT ALL ON *.* TO sp"
cp .env.example .env && php artisan key:generate   # DB_USERNAME=sp DB_PASSWORD=sp TENANCY_CENTRAL_DOMAINS=localhost TENANCY_SUBDOMAIN_BASE=localhost TENANCY_DATABASE_PREFIX=tenant
composer install && npm ci && npm run build && php artisan migrate --force
export PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH=/opt/pw-browsers/chromium
node tests/Browser/run.mjs [--a11y|--print|--statement-actions|--reports|--platform|--branches|--readings|--access|--landing]
php artisan tenants:create lifecycle "Name" && php artisan demo:seed lifecycle && php artisan serve
```
