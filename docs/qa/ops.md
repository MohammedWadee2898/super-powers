# QA report: ops (performance, scale, operations, deploy)

Branch `claude/qa-ops` (from `main` at `519ac34`). Evidence, scripts and raw timings are in `docs/qa/ops/`.
No application code was changed (a throw-away request profiler was wired in locally and removed; its source is `docs/qa/ops/QaProfiler.php`).

**Environment:** sandbox, 4 vCPU / 16 GB RAM, Ubuntu 24.04, PHP 8.3.6, **MySQL 8.0.46** (apt; CI uses 8.4, not available), `APP_ENV=production`,
config/routes cached, opcache on, JIT off, PHP's built-in server with one worker for the single-user timings (a 4-worker server for `tests/Load`).
Single-user timings are the median of 3 warm requests. Everything ran on one box that also ran MySQL, so absolute numbers are indicative; the ratios and the query counts are what matter.

## Summary

| Severity | Count |
|---|---:|
| Critical | 0 |
| High | 5 |
| Medium | 5 |
| Low | 8 |

Top findings (details below):

1. **H1** `/reports` for a 3-month period on a 10,000-subscriber company: **85 s, 654 queries, 332 MB**; with PHP's default `memory_limit=128M` it returns **HTTP 500** (reproduced).
2. **H2** `/reports/lines.csv` for the same period: **90 s and ~1,000 queries** for 73k lines (offset paging with `lazy(500)`); any 60 s proxy/worker timeout cuts it off.
3. **H3** `/receivables` (web and `GET /api/v2/receivables`): **12 s, 82 MB** with 10,000 debtors; every debtor is loaded into PHP and paginated in memory.
4. **H4** `/branch-performance` (web and API v2): **13-14 s, 80-136 MB**; `/branch-performance/1` 3 s.
5. **H5** `backup:restore` cannot restore a company whose database no longer exists (the main disaster case): `Unknown database`, even with `--without-safety-backup`. Works only after a manual `CREATE DATABASE`.
6. **M1** `/ledger` 5.5 s (10 aggregate queries of ~480 ms each, 220k-row table); API v2 `/ledger` 2.8 s.
7. **M2** API v2 sync under load: 50 simultaneous readers uploading 50 readings each: p50 **21 s**, p95 38 s (10 readers: 1.5 s); login p95 8 s.
8. **M3** `/health` 503 for a failed backup is cleared only by the *scheduler* run, never by a successful manual `backup:run` (up to ~24 h of 503).
9. **M4** `platform:daily-digest` claims the day *before* mailing: if every mail fails the run is `SUCCESS`, heartbeat OK, and the owners never get that day's digest (reproduced).
10. **M5** `/dashboard` 1.0 s and API v2 `/dashboard/latest-payments` 1.1 s (the mobile home screen), full scans of the 30-day window; `/subscriptions` 0.8 s on every page.

What I could not test is listed at the end.

## 1. Fresh deploy dry run (docs/saas/DEPLOY-LARAVEL-CLOUD.md)

Empty MySQL, steps in the document's order. Everything worked; the doc corrections are listed in "Doc corrections" below.

| Step | Command | Result | Time |
|---|---|---|---|
| Build | `composer install --no-dev --optimize-autoloader` | OK | ~1 min (network) |
| Build | `npm ci && npm run build` | OK | 16 s + 3 s |
| Build | `(cd apps/mobile && npm ci && npm run build:web)` | OK, `resources/web-app` created, 509 KB gz first load | 28 s + 38 s |
| Build | `php artisan optimize` | OK | <1 s |
| Deploy | `php artisan migrate --force && php artisan tenants:migrate-all` | OK ("0 companies migrated" on the empty platform) | 1 s |
| First owner | `php artisan platform:admin owner@example.test "..." --role=owner` | OK, password shown once | <1 s |
| Companies | `tenants:create <code> "<name>"` x5 (`big`, `small1`..`small4`) | OK, DBs `tenant_<code>` | 8.8-9.5 s each |
| Migrate | `tenants:migrate-all` | OK, "5 companies migrated", one row per company | <1 s |
| Panel flow | log in at `/panel/login`, `POST /panel/companies`, then `queue:work --stop-when-empty --tries=3 --timeout=840` | `ProvisionCompany` DONE in 8 s; status `pending` -> `ready`; `tenant_viapanel` exists | 12 s |
| Scheduler | `schedule:list` | 9 duties: backup:run 02:30, closings:process every minute, readings:prepare-distributions hourly, tenants:prune 03:30, platform:expire-companies 00:20, platform:archive-companies 03:00, platform:send-reminders 09:10, platform:daily-digest 07:40, queue:monitor every 5 min | |
| Duties | each scheduled command run once by hand | all exit 0 (0.2 s; `backup:run` 3.6 s on empty companies) | |
| Scheduler run | `schedule:run` | runs `closings:process`, records the scheduler heartbeat | |
| Health | `GET /up` 200; `GET /health` 200 `{"status":"ok"}`; with `X-Health-Token`: database, queue, failed_jobs, scheduler, backup | OK. `scheduler` and `backup` are `warn` ("never recorded") until those duties have run **through the scheduler** | |

## 2. Scale

**Data** (seeder `docs/qa/ops/seed.php`, bulk inserts, fake Arabic names and `059xxxxxxx` numbers):

| Company | Subscribers | Branches | Cycles | Readings | Payments | Transactions total |
|---|---:|---:|---:|---:|---:|---:|
| `big` | 10,000 | 3 | 12 per branch | 120,000 | 100,000 (70% cash, 30% bank transfer) | 220,000 |
| `small1`..`small4` | 150 each | 3 | 12 per branch | 1,800 | 1,500 | 3,300 |

The last two cycles of every subscriber are unpaid, so all 10,000 subscribers are debtors (the worst case for the receivable pages). `tenant_big` is 223 MB.
Seeding takes ~40 s for the big company.

### 2.1 Page timings, query counts, memory (10,000 subscribers)

Raw data: `docs/qa/ops/pages-big.json`, `pages-export3.json`, `api-v2-big.json`; script `docs/qa/ops/crawl.py`.
Same pages on a 150-subscriber company (`pages-small1.json`): dashboard 68 ms, subscriptions 137 ms, ledger 137 ms, payments 64 ms, receivables 210 ms, branch-performance 233 ms, reports 83 ms; so the slow pages below are scale effects, not fixed costs.
Pages that answered 302 because they need extra parameters or another entry point (`/payments/entries`, `/meter-boxes/options`, `/meter-boxes/subscriptions-print`, `/subscriptions/statement-print` without its form) are not listed.

### Company pages (10,000 subscribers)

| Page | HTTP | median ms | queries | DB ms | peak MB | KB |
|---|---|---:|---:|---:|---:|---:|
| `/dashboard` | 200 | 1028 | 40 | 870.2 | 26 | 24.8 |
| `/subscriptions` | 200 | 788 | 48 | 650.5 | 10 | 337.3 |
| `/subscriptions?page=2` | 200 | 754 | 48 | 649.6 | 10 | 337.4 |
| `/subscriptions?page=500` | 200 | 770 | 48 | 672.8 | 10 | 337.8 |
| `/subscriptions?search=%D9%85%D8%AD%D9%85%D8%AF` | 200 | 797 | 48 | 692 | 10 | 337.6 |
| `/subscriptions?search=10500` | 200 | 776 | 48 | 756.8 | 8 | 295.1 |
| `/subscriptions/5000/statement` | 200 | 81 | 46 | 19.4 | 4 | 81.2 |
| `/subscriptions/bulk-changes` | 200 | 32 | 18 | 8.8 | 4 | 16.7 |
| `/subscriptions/create` | 200 | 32 | 22 | 7.6 | 4 | 17.2 |
| `/subscriptions/statement-print?subscription=5000` | 200 | 76 | 46 | 18.9 | 4 | 81.3 |
| `/ledger` | 200 | 5560 | 41 | 4952.4 | 32 | 45.2 |
| `/meter-readings` | 200 | 344 | 46 | 254.5 | 12 | 316.7 |
| `/meter-boxes` | 200 | 125 | 31 | 61.7 | 8 | 296.8 |
| `/payments` | 200 | 97 | 32 | 36.3 | 8 | 300.3 |
| `/payments/summary` | 200 | 57 | 25 | 31.7 | 4 | 17.5 |
| `/payments/search?q=REF` | 200 | 19 | 10 | 5 | 2 | 0.0 |
| `/payments/cash-boxes` | 200 | 46 | 29 | 16 | 4 | 17.5 |
| `/payments/cash-boxes/report` | 200 | 30 | 18 | 7.8 | 4 | 16.3 |
| `/payments/money-flow` | 200 | 26 | 28 | 9.1 | 2 | 0.3 |
| `/receivables` | 200 | 11463 | 65 | 3148.7 | 82 | 30.3 |
| `/reading-cycles` | 200 | 42 | 25 | 12.1 | 12 | 16.4 |
| `/reading-cycles/print` | 200 | 67 | 21 | 28.3 | 4 | 41.2 |
| `/reading-cycles/1` | 200 | 114 | 29 | 48.1 | 6 | 217.1 |
| `/reading-cycles/12` | 200 | 109 | 29 | 52.9 | 6 | 217.2 |
| `/reading-cycles/12/submissions` | 200 | 35 | 20 | 9 | 4 | 17.2 |
| `/reports` | 200 | 358 | 48 | 312.3 | 14 | 23.0 |
| `/reports/lines.json` | 200 | 24 | 13 | 7.8 | 2 | 0.0 |
| `/reports/lines.csv` | 200 | 26 | 14 | 7.2 | 4 | 0.3 |
| `/branch-performance` | 200 | 13024 | 61 | 4641.9 | 80 | 17.5 |
| `/branch-performance/1` | 200 | 2985 | 35 | 2490.9 | 22 | 23.0 |
| `/branch-access` | 200 | 38 | 18 | 9 | 6 | 16.0 |
| `/transaction-audit` | 200 | 39 | 23 | 11.7 | 4 | 17.7 |
| `/users` | 200 | 43 | 25 | 13.2 | 4 | 18.5 |
| `/disconnection-lists` | 200 | 46 | 29 | 13.1 | 4 | 17.7 |
| `/messages` | 200 | 36 | 21 | 10.8 | 4 | 17.7 |
| `/messages/recipients` | 200 | 23 | 11 | 5.6 | 2 | 0.0 |
| `/messages/create` | 200 | 372 | 27 | 16.7 | 16 | 566.8 |
| `/paper-sheets` | 200 | 33 | 18 | 7.8 | 4 | 18.3 |
| `/tariffs` | 200 | 125 | 21 | 89.8 | 4 | 16.3 |
| `/branches` | 200 | 37 | 24 | 10 | 4 | 18.2 |
| `/settings/billing` | 200 | 34 | 19 | 7.8 | 4 | 16.0 |
| `/settings/sms` | 200 | 36 | 23 | 11 | 4 | 16.4 |
| `/settings/permissions` | 200 | 42 | 29 | 10.8 | 4 | 40.9 |

### Period pages (3-month range 2026-09-18..2026-12-17) and prints

| Page | HTTP | median ms | queries | DB ms | peak MB | KB |
|---|---|---:|---:|---:|---:|---:|
| `/reports?from=2026-09-18&to=2026-12-17` | 200 | 82525 | 654 | 61305.2 | 332 | 78.1 |
| `/reports/lines.json?from=2026-09-18&to=2026-12-17` | 200 | 234 | 19 | 36.1 | 48 | 384.6 |
| `/reading-cycles/print?branch=1` | 200 | 75 | 23 | 30.1 | 6 | 41.3 |
| `/payments/summary?from=2026-09-18&to=2026-12-17` | 200 | 74 | 26 | 48.7 | 4 | 17.8 |
| `/payments/money-flow?from=2026-09-18&to=2026-12-17` | 200 | 53 | 29 | 19 | 2 | 0.3 |
| `/transaction-audit?from=2026-09-18&to=2026-12-17` | 200 | 51 | 24 | 17.2 | 4 | 18.0 |

### API v2 on the big company (single user, warm)

| Page | HTTP | median ms | queries | DB ms | peak MB | KB |
|---|---|---:|---:|---:|---:|---:|
| `/api/v2/me` | 200 | 28 | 17 | 7.8 | 2 | 10.7 |
| `/api/v2/dashboard` | 200 | 50 | 29 | 16.1 | 24 | 3.1 |
| `/api/v2/dashboard/debts` | 200 | 35 | 19 | 8.8 | 12 | 1.1 |
| `/api/v2/dashboard/latest-payments` | 200 | 1110 | 22 | 947.1 | 4 | 3.9 |
| `/api/v2/subscriptions` | 200 | 382 | 16 | 353.5 | 4 | 6.6 |
| `/api/v2/subscriptions?search=10500` | 200 | 131 | 16 | 116.1 | 2 | 0.3 |
| `/api/v2/subscriptions/5000` | 200 | 39 | 25 | 10.5 | 4 | 7.6 |
| `/api/v2/subscriptions/5000/statement` | 200 | 73 | 43 | 22.2 | 4 | 21.0 |
| `/api/v2/subscriptions/5000/transactions` | 200 | 39 | 20 | 13.1 | 4 | 10.2 |
| `/api/v2/receivables` | 200 | 12211 | 62 | 3489.2 | 82 | 12.5 |
| `/api/v2/ledger` | 200 | 2806 | 25 | 2758.9 | 12 | 23.3 |
| `/api/v2/reports/summary` | 200 | 128 | 33 | 90.6 | 14 | 1.9 |
| `/api/v2/branch-performance` | 200 | 13603 | 61 | 5336 | 80 | 1.6 |
| `/api/v2/collections/today` | 200 | 64 | 15 | 11 | 10 | 0.1 |
| `/api/v2/collections/summary` | 403 | 32 | 13 | 7.2 | 2 | 0.2 |
| `/api/v2/reading-assignments` | 200 | 38 | 17 | 9.4 | 2 | 0.1 |
| `/api/v2/reading-cycles/current` | 200 | 27 | 13 | 6 | 2 | 0.0 |
| `/api/v2/meter-readings` | 200 | 166 | 19 | 132.2 | 2 | 0.2 |
| `/api/v2/meter-boxes/options` | 200 | 51 | 15 | 18.7 | 2 | 4.0 |
| `/api/v2/transaction-audit` | 200 | 52 | 17 | 11.5 | 2 | 0.6 |
| `/api/v2/messages/subscribers` | 200 | 48 | 16 | 20 | 2 | 3.9 |
| `/api/v2/notifications` | 200 | 33 | 15 | 9.3 | 2 | 0.1 |
| `/api/v2/cash-boxes/mine` | 403 | 35 | 13 | 15.7 | 2 | 0.2 |

Notes on the pages above: every page that is not listed as slow is under ~130 ms and under 50 queries (no N+1 found; query counts are constant between page 1 and page 500 of `/subscriptions`).
The `/reports` row with the 3-month period is the maximum the page accepts ("the period must not exceed three months", `FinancialReportFiltersRequest`).

### 2.2 API v2 under concurrency (`tests/Load/run.mjs`, MySQL, 4 PHP workers on the same 4 vCPUs)

`node tests/Load/run.mjs --mysql=... --users=10 --rounds=20` and `--users=50 --rounds=10` (logs: `load-10.log`, `load-50.log`, JSON reports beside them).
Every "user" is a reader uploading 50 readings and a collector posting payments, all users at once. 0 errors in both runs.
The 10-user run overlapped with my seeding of the small companies (slightly pessimistic); the 50-user run needed a one-line fixture fix (finding L1, `load-fixture-fix.patch`).

| Path | n (10 / 50 users) | err | p50 ms (10 / 50) | p95 ms (10 / 50) | max ms (10 / 50) |
|---|---|---|---:|---:|---:|
| `POST /auth/login` | 200 / 500 | 0 / 0 | 855 / 2855 | 1135 / 8209 | 2359 / 18034 |
| `GET /me` | 200 / 500 | 0 / 0 | 96 / 454 | 136 / 561 | 208 / 1251 |
| `POST /subscriptions/{id}/payments` | 200 / 500 | 0 / 0 | 187 / 804 | 229 / 864 | 499 / 1611 |
| `GET /reading-assignments` | 10 / 50 | 0 / 0 | 154 / 542 | 284 / 1569 | 284 / 1722 |
| `POST /reading-assignments/sync (50, first)` | 10 / 50 | 0 / 0 | 1472 / 21314 | 2948 / 37888 | 2948 / 39391 |
| `POST /reading-assignments/sync (50, retry)` | 10 / 50 | 0 / 0 | 1131 / 2346 | 2857 / 4734 | 2857 / 5435 |

`sync` of 50 readings costs ~30 ms per reading when alone and queues badly at 50 concurrent readers (p50 21 s, p95 38 s). The login p95 of 8 s at 50 users is bcrypt on shared CPUs.
On a real host with more workers than cores and a separate MySQL, this will be better, but 50 readers syncing on the reading day is the product's central use, so it deserves a repeat on the real target (finding M2).

### 2.3 Reports and exports: memory and time (10,000 subscribers, 3-month period)

| Operation | Time | Queries | Peak memory | Notes |
|---|---:|---:|---:|---|
| `GET /reports?from=2026-09-18&to=2026-12-17` | **82-85 s** | 654 | **332 MB** (1 GB limit); **HTTP 500 at `memory_limit=128M`** | `Allowed memory size of 134217728 bytes exhausted` |
| `GET /reports/lines.csv` (same period, 73,264 lines, 16 MB) | **90 s** | 986 | 16 MB (streamed, good) | |
| `GET /reports/lines.csv` for 2026-12-01..17 (~8.7 MB) | 36 s | 554 | 14 MB | |
| `GET /reports/lines.json` | 0.23 s | 19 | 48 MB | fine, but returns a 385 KB capped slice |
| `/payments/summary`, `/payments/money-flow`, `/transaction-audit` | 50-90 ms | 24-29 | 2-4 MB | fine |
| `/reading-cycles/print?branch=1` | 75-85 ms | 23 | 6 MB | fine |

### 2.4 Slow queries (EXPLAIN against `tenant_big`; raw output `explain-big.json`, `explain-api.json`)

`subscription_transactions` has 220,000 rows; the cost is dominated by scans of its 30-day window and by per-subscriber correlated sub-selects.

| # | Where | Time | Query shape | EXPLAIN | Suggested fix |
|---|---|---:|---|---|---|
| 1 | `/branch-performance` | 2.7-2.9 s (one statement) | `BranchPerformancePage::withFigures` (`app/Support/Reports/BranchPerformancePage.php:115`): ~8 correlated sub-selects per branch (counts over `subscriptions`, `users`, `meter_readings`, two sums over `subscription_transactions` joined to `subscriptions`) | `DEPENDENT SUBQUERY`; `meter_readings` `ref` on `branch_id, week_start` reading 59,508 rows per branch; `subscription_transactions` `ref` on `reverses_id` (NULL, ~all rows) + `eq_ref subscriptions` | Pre-aggregate with grouped joins (one pass per table), or keep per-branch figures in a rollup table updated by the ledger writer |
| 2 | `/receivables`, `/branch-performance`, `/api/v2/receivables` | 0.65-0.75 s per statement, run 2-3 times | `select subscriptions.*, (select sum(amount) ... where subscription_id = subscriptions.id) as balance ... where (same sub-select) > 0.004` (`app/Support/Reports/DebtAging.php:65-72`) | `subscriptions` `ALL` (9,940 rows) + two `DEPENDENT SUBQUERY` on `subscription_transactions_history_order_index` (21 rows each) | One grouped query `select subscription_id, sum(amount) ... group by ... having > 0.004` joined once; or a stored `balance` column (the table already has `balance_after`) |
| 3 | `/ledger`, `/dashboard`, `/receivables`, `/branch-performance/1`, API `/dashboard/latest-payments` | 450-500 ms **each**, 5-10 per page | `select sum/count(abs(amount)) from subscription_transactions where cancelled_at is null and reverses_id is null and type not in (...) and created_at >= ? and exists (select ... from subscriptions ...)` | optimizer picks `subscription_transactions_reverses_id_foreign` with `reverses_id IS NULL` (const NULL, ~109k-217k rows), then `eq_ref` to `subscriptions`; no index covers `created_at` + filters | **Verified in the sandbox:** a covering index `(created_at, type, reverses_id, cancelled_at, subscription_id, amount)` took the "payments in the last 30 days" count from **470 ms to 75 ms** (forced with `FORCE INDEX`; the optimizer did not choose a `(type, created_at)` index on its own, which stayed at 440 ms). Needs the query rewritten to a shape the optimizer will take, or a rollup (daily totals per branch and type) |
| 4 | `/dashboard` | 5 x ~320 ms | the same "last transactions of the period" select (`id, type, amount, payment_method, ... (select branch_id from subscriptions ...)`), `type = ?`, `reverses_id is null`, `created_at >= ?` | `ALL` on `subscription_transactions` (217,668 rows, 50% filtered) in the tested variant | Same covering index / rollup; load the list once and derive the widgets from it |
| 5 | `/subscriptions` (every page, incl. page 2) | 2 x ~350 ms | summary: `select COUNT(*), SUM(CASE WHEN balance > 0 ...) from (select ..., (select COALESCE(SUM(amount),0) from subscription_transactions where subscription_id = subscriptions.id) as balance from subscriptions where archived_at is null) listed` and the same grouped by `status` | `subscriptions` `ALL` + `DEPENDENT SUBQUERY` | Same: grouped sum or stored balance; cache the summary |
| 6 | `/api/v2/subscriptions` (mobile list) | 350 ms; `?search=10500` 130 ms | balance sub-select + `order by` | `subscriptions` `ALL`, `Using temporary; Using filesort` | Same |
| 7 | `/api/v2/dashboard/latest-payments` | 1.1 s | three statements (list, count, sum) over the 30-day window | `ref` on `reverses_id` (109,100 rows) | Same covering index |
| 8 | `/subscriptions?search=<text>` | ~800 ms (vs 780 ms without a search) | `like '%text%'` on names, `ArabicSearch` | the search term does not change the cost; the page cost is the summary (row 5). Leading-wildcard `LIKE` cannot use an index | Fine at 10k; revisit with a FULLTEXT/ngram index above ~50k subscribers |
| 9 | `/reports/lines.csv` | 100-700 ms per chunk, 120-200 chunks | `lines()->orderBy(created_at, id)->lazy(500)` = `limit 500 offset N`; 14 ms at offset 0, ~600 ms from offset 30,000 (measured with the same filter) | filesort/scan of the skipped rows each time | `lazyById()` / keyset on `(created_at, id)` / `cursor()` |

**Missing or ineffective indexes:** none is *missing* in the sense of an unindexed foreign key (every FK and the ledger history order `(subscription_id, created_at, id)` are indexed); what is missing is **a covering index for the period aggregates** (row 3), and the two existing indexes the optimizer prefers (`reverses_id`, which is NULL for nearly every row) are useless. The `(type,status,created_at)` index is never used by these queries because they filter on `type` + `reverses_id` + `cancelled_at`, not `status`.
Other tables are fine: `meter_readings` (`subscription_id, week_start` unique, `branch_id, week_start`) and `subscriptions` (`branch_id, status`) are used correctly. Caveat: my data has no reversals/cancellations, so the optimizer's NULL-heavy statistics are close to the real worst case but not identical; re-check with production-shaped data.
Other costs seen: the dashboard issues 12-18 `select * from cache where key in (?)` per request (`CACHE_STORE=database`); Redis is the documented alternative.

## 3. Backup and restore drill (company `big`: 10,000 subscribers, 223 MB)

Evidence: `docs/qa/ops/backup-drill/` (per-table `CHECKSUM TABLE` + row counts before/after for all 5 companies, restore outputs).

| Step | Result | Time |
|---|---|---|
| `backup:run` (all companies + central) | OK; `big` database dump 6.8 MB gz, "checked"; files/public-files tars "checked" | ~7 s for `big`, ~10 s for everything |
| Placed `tenantbig/archive/marker.txt` and `tenantbig/documents/proof.txt` before the backup | | |
| `DROP DATABASE tenant_big` + delete `documents/proof.txt`, then `backup:restore big --force` | **FAILS**: "The company could not be backed up as it is now, so nothing was restored" (the safety backup cannot dump a missing DB) | 1 s |
| Same with `--without-safety-backup` | **FAILS**: `The restore failed: SQLSTATE[HY000] [1049] Unknown database 'tenant_big'` (`RestoreCompanyBackup.php:291`, `Schema::dropAllTables()` on a connection to the missing schema) | 1 s |
| Manual `CREATE DATABASE tenant_big ... utf8mb4_unicode_ci`, then `backup:restore big --force --without-safety-backup` | OK: Database, Files, Public files restored; `documents/proof.txt` is back; `archive/marker.txt` untouched | **25 s** |
| Data verification | `CHECKSUM TABLE` + `count(*)` of all 77 tables identical to before, **except `cache`** (runtime) | |
| Other companies | `small1`, `small2`, `small4`: identical (0 tables differ); `small3` was restored later (below) | |
| Damage instead of destroy: deleted 20,000 payments, `backup:restore big --force` (with the default safety backup) | OK: "Backed up as it was 20261217-125145", then restored; `subscription_transactions` back to 220,000; `--list` shows the safety backup labelled `safety (before restoring ...)` and the latest is still the nightly one | **33 s** |
| Company status after restore | `active`, login page answers 200 | |
| Second missing-DB case on a 150-subscriber company (`small3`) | same: needs the manual `CREATE DATABASE`; restore itself 2 s | 2 s |

Verdict: restore is correct, fast (25-33 s for 10k subscribers), isolated and keeps `archive/`, **but the disaster case (database gone) needs a manual `CREATE DATABASE`** (finding H5; on a host whose app user cannot `CREATE DATABASE` this means a support ticket mid-incident).
Observation (L5): the nightly `files.tar.gz` of a company with an `archive/` folder includes `archive/` (the tar listing showed `archive/marker.txt`); archive folders hold final database dumps, so they get re-packed into every nightly file backup.

## 4. Scheduler and commands

| Test | Result |
|---|---|
| Idempotent re-runs: `platform:send-reminders`, `platform:expire-companies`, `platform:archive-companies` run twice with a company due for each (trial ending in 3 days with a contact email; trial ended 10 days ago, past the 7-day grace; suspended 61 days ago) | Run 1: "1 reminders sent", "small2 suspended (ended 2026-12-07)", "small4 archived" (final backup in `tenantsmall4/archive/`); run 2: 0 / 0 / 0. Reminder claim is `insertOrIgnore` on a unique key and is **released if the mail fails** (retry next run), good |
| `platform:daily-digest` twice | Run 2: "was already sent". OK |
| `platform:daily-digest` with every mail failing (`MAIL_MAILER=smtp`, closed port) | **exit 0**, "kept and emailed to 0 owners"; the next run says "already sent" -> **never retried** (finding M4) |
| `closings:process`, `readings:prepare-distributions`, `tenants:prune`, `queue:monitor` re-run | all exit 0 and no-op |
| Overlap: 3 `schedule:run` processes started at the same second | exactly one executed `closings:process` (`onOneServer` + `withoutOverlapping` lock in the database cache) |
| Overlap: 2 concurrent `backup:run` | no lock inside the command: both ran and, in the same second, wrote **the same stamp and file names** for the same company (both reported "checked", the file passed `gzip -t`, but two writers on one path is a race) (L2) |
| One company's database missing (dropped `tenant_small3`) | `closings:process`, `tenants:migrate-all`, `backup:run` each handled the other 5 companies, reported `Failed for: small3`, exit 1. Good isolation. The company's own site answers **500** (L4) |
| `BACKUP_DISK=public` | refused (exit 1, "is public") but only **after** every company has been dumped locally (L3) |
| Failure alert through the real scheduler hook (`schedule:test --name=backup:run` with `BACKUP_DISK=public`) | `/health` with the token: **503**, `backup: fail` "فشلت آخر نسخة احتياطية: راجع سجل الخادم" |
| Recovery | a successful **manual** `backup:run` leaves `/health` at **503**; a successful **scheduled** run (`schedule:test`) returns it to 200 (finding M3) |
| `/health` without token | `{"status":"ok"}` / `{"status":"fail"}` only, no detail |

## 5. Mobile release workflow (`.github/workflows/mobile-release.yml`)

- **actionlint 1.7.7 (with shellcheck): 0 findings** for all three workflows.
- The `plan` job's `Decide` script was extracted and run with a stubbed `gh`:

| Case | Output |
|---|---|
| `workflow_dispatch` | `release=true` (goes on to build, whose own checks fail loudly without secrets) |
| tag push `mobile-v*` | `release=true` |
| push to main, `mobile-v2.0.0` already tagged | notice "already released", `release=false` |
| push to main, new version, **no secrets** | notice "signing secrets are not all set ...", `release=false`, run stays green |
| push to main, 3 of 4 secrets | same notice, `release=false` |
| push to main, new version, all 4 secrets | `release=true` |

- The release job's pre-build gate also works as documented: the app's `typecheck`, `lint` and `npm test` pass here (16 suites / 173 tests), and `npx expo prebuild --platform android --clean --no-install` generates the project.
- Not run (no Android SDK / signing key in the sandbox): Gradle `assembleRelease`, `apksigner`/`aapt2` verification, `gh release create`. The Verify and Publish jobs were only read.
- Notes: (a) a `workflow_dispatch` run from any branch tags and releases that branch's `GITHUB_SHA` (`--target "$GITHUB_SHA"`), not necessarily `main` (L6); (b) in `Decide`, any `gh api` failure (network, rate limit) is read as "tag does not exist" (`2>/dev/null`), so an API outage with secrets set proceeds to a build that then fails at the tag check, which is safe but noisy.

## Findings

Each finding was reproduced in this sandbox unless it says "unverified".

### High

**H1. `/reports` for a 3-month period takes 85 s and 332 MB; 500 at the default `memory_limit`.**
- Where: `app/Http/Controllers/ReportController.php:43` (`index`) with `app/Support/Reports/FinancialReportPage.php` and `BranchReport` (the whole period's lines are built as PHP arrays/collections, and the detail tables are built from them).
- Reproduce: company with 10,000 subscribers / 220,000 transactions over 12 weeks, `GET /reports?from=2026-09-18&to=2026-12-17` (the maximum allowed period). Result: 82-85 s, 654 queries (62 s of DB time), 332 MB peak. Started with `php -d memory_limit=128M`: HTTP 500, log `Allowed memory size of 134217728 bytes exhausted (tried to allocate 2097152 bytes)`.
- Impact: the financial report is unusable for a big company at the page's own maximum range, and kills the worker/PHP process; a 60 s gateway timeout hits first on most hosts. (Laravel Cloud's `memory_limit` is not known to me: unverified; 128M is PHP's default.)
- Fix: aggregate in SQL (group by day/branch/type), paginate and defer the detail tables, build rows from a `cursor()`/keyset query, cap or stream; add the covering index of section 2.4.

**H2. `reports/lines.csv` takes 90 s for 73k lines (986 queries) because of offset paging.**
- Where: `app/Http/Controllers/ReportController.php:174` (`$lines->lazy(500)`), query from `FinancialReportPage::exportedLines` (`app/Support/Reports/FinancialReportPage.php:231-240`, ordered by `created_at, id`). Same pattern: `app/Support/Ledger/LedgerPage.php:419`.
- Reproduce: `GET /reports/lines.csv?from=2026-09-18&to=2026-12-17` -> 90 s, 16 MB; 17 days -> 36 s / 554 queries. The memory is flat (16 MB), the time is not: `lazy()` is `limit 500 offset N` (14 ms at offset 0, ~600 ms from offset 30,000, measured), plus ~4-5 eager-load queries per chunk.
- Impact: exports time out for large periods (a download that dies at 60 s is an empty/partial file with no error); DB load for the duration.
- Fix: `lazyById()`/keyset on `(created_at, id)` or `cursor()` with the relations preloaded by id lists; run big exports on the queue and notify.

**H3. `/receivables` and `GET /api/v2/receivables` take 12 s and 82 MB with 10,000 debtors.**
- Where: `app/Support/Reports/DebtAging.php:65-72` loads every debtor (`->get()`) with a correlated balance sub-select used twice, then ages them in 500-row chunks (20 extra queries); `app/Http/Controllers/ReceivableController.php:38-52` sorts and paginates the full collection in PHP (`forPage`).
- Reproduce: seed as above, open `/receivables`: 12 s wall, 3.1-4 s DB, 65 queries, 82 MB; 150-subscriber company: 210 ms.
- Impact: page unusable beyond a few thousand debtors, and a per-request 80 MB x concurrent users.
- Fix: SQL-side balance (grouped sum / stored balance), filter and sort and paginate in SQL, age only the page's rows; cache the totals.

**H4. `/branch-performance` takes 13-14 s (web) and API v2 `/branch-performance` 13.6 s; the branch page 3 s.**
- Where: `app/Support/Reports/BranchPerformancePage.php:32,115` (`withFigures`: ~8 correlated sub-selects per branch; one statement takes 2.7-2.9 s) plus the same debtor load as H3 (`:96-144`); the branch page runs four 480-650 ms aggregates.
- Reproduce: `GET /branch-performance` -> 13 s, 61 queries, 80 MB (136 MB peak seen at `memory_limit=128M`, i.e. on the edge of failing).
- Impact: the owner's overview page is the slowest page of the product at the scale the product targets; the mobile app calls the same code.
- Fix: as H3 plus pre-aggregated per-branch figures.

**H5. `backup:restore` cannot restore a company whose database is gone.**
- Where: `app/Console/Commands/RestoreCompanyBackup.php:235-291` (`Schema::dropAllTables()` on the company connection) and the safety-backup step before it.
- Reproduce: `DROP DATABASE tenant_big`; `php artisan backup:restore big --force` -> "The company could not be backed up as it is now, so nothing was restored"; with `--without-safety-backup` -> `SQLSTATE[HY000] [1049] Unknown database 'tenant_big'`. After `CREATE DATABASE tenant_big CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci` the same command restores everything in 25 s with matching checksums.
- Impact: the restore the document promises ("restores one company from the local or off-server copy") fails in exactly the "database lost/dropped" scenario; where the app's MySQL user cannot `CREATE DATABASE` (the document's own **(verify)** in step 2) the operator is blocked mid-incident.
- Fix: in `restoreDatabase`, create the schema first when it is missing (same code as `TenantProvisioner`, honouring `--existing-database`), skip the safety backup automatically when the database does not exist, and add the "drop database" case to the tests. Document the manual workaround until then.

### Medium

**M1. `/ledger` takes 5.5 s (API v2 `/ledger` 2.8 s).** `app/Http/Controllers/LedgerController.php` / `app/Support/Ledger/LedgerPage.php`: 41 queries, 5.0 s DB, ten aggregates of ~450-490 ms each over the 30-day window (EXPLAIN row 3). Fix: one grouped query for count/sum/max, covering index or rollup.

**M2. API v2 reading sync collapses at 50 simultaneous readers.** `POST /api/v2/reading-assignments/sync` (50 readings): p50 1.5 s at 10 users, **21 s** (p95 38 s, max 39 s) at 50; `POST /auth/login` p95 8.2 s; payments p50 0.8 s. 0 errors. (4 vCPU shared with MySQL, 4 PHP workers: indicative only; repeat on the target.) Fix: batch inserts per sync, check lock waits on `meter_readings`/`subscription_transactions`, size the worker count to the cores, queue the heavy part.

**M3. `/health` failure from a failed backup is cleared only by the scheduler.** `routes/console.php:38-45` records the heartbeat only in `onSuccess/onFailure` hooks. After a failed scheduled `backup:run`, fixing the cause and running `php artisan backup:run` by hand (rc 0) leaves `/health` at **503**; only the next scheduled run (02:30) clears it. An uptime monitor sees the whole site as down for up to ~24 h. Fix: record the heartbeat inside the commands (or have `backup:run` itself call `Heartbeat::record`), and consider returning 200 with a `warn` for non-critical checks.

**M4. `platform:daily-digest` never retries a day whose mails all failed.** `app/Console/Commands/SendPlatformDigest.php:27` claims the day with `insertOrIgnore` first; the mail loop swallows exceptions (`report()`), prints "emailed to 0 owners" and returns `SUCCESS`. Reproduced with `MAIL_MAILER=smtp MAIL_HOST=127.0.0.1 MAIL_PORT=1`: run 1 exit 0 "emailed to 0 owners", run 2 "already sent". Compare `SendRenewalReminders`, which releases the claim on failure and returns `FAILURE`. Fix: do the same (or record `emailed` and retry while it is 0); the heartbeat then shows the failure.

**M5. Dashboard and subscriber list do full 30-day scans on every load.** `/dashboard` 1.0 s (5 repeats of a 320 ms select, 12-18 `cache` table reads per request), API v2 `/dashboard/latest-payments` 1.1 s (the mobile home screen), `/subscriptions` 0.8 s on every page because its summary (two ~350 ms balance aggregates) is recomputed per request, API v2 `/subscriptions` 380 ms. Also the `/subscriptions` payload carries 220 KB of `filterOptions` (all 2,000 meter-box names) on every full visit (337 KB HTML). Fix: cache/roll up the summaries, search-as-you-type for meter boxes, Redis cache.

### Low

- **L1. `tests/Load` cannot run above 10 users, and needs dev dependencies.** `tests/Load/fixture.php:48` creates the collectors' subscriptions without `'circuit_breaker_id' => null`, and `database/factories/CircuitBreakerFactory.php:14` uses `fake()->unique()->randomElement([2, ..., 63])` (10 values): `--users=50` dies with `OverflowException: Maximum retries of 10000 reached`. Patch in `docs/qa/ops/load-fixture-fix.patch`. Also `composer install --no-dev` (the deploy build) breaks it (`Call to undefined function Database\Factories\fake()`); the header comment of `run.mjs` should say it needs dev dependencies.
- **L2. `backup:run` has no lock of its own** (`app/Console/Commands/RunBackup.php:66`, stamp = `Ymd-His`): two concurrent runs (manual during the nightly one, or two servers where `onOneServer` is not honoured) write the same file names in the same second. Both validated here, but it is a race. Fix: `Cache::lock('backup:run')`.
- **L3. `BACKUP_DISK=public` is refused only after every company was dumped** (`RunBackup.php:85`): minutes of dumping, then the error. Fix: validate the disk at the start.
- **L4. A company whose database is missing answers 500** on its login page (other companies fine). A maintenance/503 page with "company unavailable" would be kinder and would show up as a company problem, not a platform one.
- **L5. Nightly `files.tar.gz` includes `archive/`** (the final dumps of an archived company are re-packed into every nightly file backup, growing with each archived/reactivated company). Exclude `archive/` and `backups/` from the file backup.
- **L6. Mobile release: `workflow_dispatch` from any branch** tags and releases that branch's commit (`--target "$GITHUB_SHA"`); restrict the publish job with `if: github.ref == 'refs/heads/main' || startsWith(github.ref, 'refs/tags/mobile-v')` or require the dispatch to be on `main`. `gh api` errors are read as "tag not released" (`plan` job).
- **L7. `.env.example` has `TENANCY_DATABASE_PREFIX=tenant`** while the deploy document says `tenant_` (databases `tenantbig` vs `tenant_big`). Someone copying `.env.example` to production gets different database names than the document describes. Files are `tenant<id>/` either way (`config/tenancy.php` `suffix_base`).
- **L8. `/subscriptions?search=` uses `like '%text%'`** (not indexable, see slow-query row 8): fine at 10k, plan FULLTEXT before ~50k.

## Doc corrections (docs/saas/DEPLOY-LARAVEL-CLOUD.md and the Arabic twin)

1. **Step 6 / scheduler:** the list of duties is incomplete: `tenants:prune` (03:30) and `queue:monitor database:default --max=100` (every 5 minutes) are not mentioned. The wording "Every scheduled duty runs `onOneServer`" is right (verified with 3 concurrent `schedule:run`).
2. **Backups and restore:** add that the target database must exist before `backup:restore` (and that the safety backup must be skipped with `--without-safety-backup` when it is missing), until H5 is fixed; add the measured time (25-33 s for 10k subscribers / 223 MB) and that `archive/` is kept.
3. **Step 4 / environment:** `TENANCY_DATABASE_PREFIX=tenant_` conflicts with `.env.example` (`tenant`); say which one production uses and that changing it later orphans the databases.
4. **Monitoring:** `/health` shows `warn` for `scheduler` and `backup` until the first run **through the scheduler**; a manual `backup:run` does not clear a failed backup check (M3). A failed backup is a 503 for the whole site.
5. **Step 5, build:** works as written (`composer install --no-dev ...` through `optimize`; about 2.5 minutes here, mostly Composer and the Expo export); mention that `npm run build:web` tries to reach `cdp.expo.dev` (blocked here, harmless) and needs Node 20+ (Node 22 used).
6. **Step 2 (verify):** `tenants:create` and the panel's provisioning need `CREATE DATABASE` and so does the restore drill (H5); the restore also needs `mysqldump`/`mysql` on the host ("**(verify)** `mysqldump`" is confirmed necessary: `backup:run` shells out to it).
7. **Mobile release section:** "The workflow cannot run without the secrets, so it has not been run" is still true for build/publish, but its plan logic and pre-build checks were dry-run here (this report, section 5) and actionlint is clean.
8. **Load test:** `tests/Load/run.mjs` is not mentioned in the deploy documentation; if it is meant to be run before releases, state that it needs `composer install` with dev dependencies and works up to 10 users until L1 is fixed.

## What I could not test

- **Laravel Cloud itself** (its `memory_limit`, request timeout, user privileges, managed MySQL/queue behaviour, S3 `backups` disk, wildcard domains/certificates): all marked "(verify)" in the document remain unverified.
- **MySQL 8.4** (CI's version): the sandbox could only install 8.0.46.
- **`tenants:create --existing-database`**, `tenants:adopt`, a company with its own domain, the multi-server `onOneServer` path with a real Redis lock (only the database cache lock was exercised).
- **Real SMS / mail delivery** (`MAIL_MAILER=log` and a dead SMTP port only); the digest/reminder mails' content was not checked.
- The **mobile APK build**, signing, `apksigner`/`aapt2` and `gh release create` (no Android SDK or secrets).
- **Maintenance mode during restore** (the 503 for web/API and the scheduler skipping the company): the restore completed and reopened the company, but I did not probe it mid-restore.
- Page timing used PHP's built-in server with one worker and the app and MySQL on the same 4 vCPUs; **concurrent web load** (not API) was not measured. `tests/Load` covers API v2 only.
- Excel exports: they are generated client-side (no server route found), so no server memory figure exists; `Excel templates` (`/excel-templates/{kind}`) were not exercised.
- Some pages need parameters I did not discover (listed as 302 in section 2.1) and were skipped; `payments/cash-boxes*` with real open cash boxes/closings (the seed has no closings or cash boxes).
- Seeded data has no reversals, cancellations, discounts or split payments, which changes selectivity for some indexes (stated in section 2.4).

## Reproducing

```
# sandbox only: install MySQL (apt), create a user, set .env (see section 1), then
php artisan tenants:create big "..." ; SEED_SUBS=10000 SEED_PAYS=10 SEED_CYCLES=12 \
  php artisan tinker --execute 'tenancy()->initialize("big"); require "docs/qa/ops/seed.php";'
# profiler: copy docs/qa/ops/QaProfiler.php to app/Providers (namespace App\Providers), register it in
# bootstrap/providers.php, `php artisan optimize:clear`, then run docs/qa/ops/crawl.py and explain.py
# (QA_PASSWORD, QA_DB_USER, QA_DB_PASSWORD from the environment). Revert both edits afterwards.
```
