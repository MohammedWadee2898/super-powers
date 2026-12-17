# QA: reports, prints and exports (numbers correctness)

Branch `claude/qa-reports`, based on `main` @ 519ac34. Session date 2026-12-17.

**Summary.** The headline figures are right: every `/reports` number I recomputed with independent SQL matched. That covers opening and closing balance, charges, credits, corrections, collections by method and collector, readings, the day series and debt aging (today and a past date), across 9 scope/period combinations including a DST change, a single day, an empty day and payments at 00:30/01:30 Gaza. All 60 subscriber statements, receivables, branch performance, the dashboard, the ledger and both CSV exports also matched SQL. The problems are in consistency **between** screens, what happens to closed history when a subscriber changes branch, an export-permission gap, and speed on a few thousand subscribers.

| Severity | Count |
|---|---|
| Critical | 0 |
| High | 2 |
| Medium | 4 |
| Low | 3 |

## Environment and data

- PHP 8.3, MySQL 8.0.46 (sandbox apt package; CI uses 8.4), `.env` APP_ENV=local, cache `database`. Two companies: `demo` (verification data) and `big` (performance data).
- All `demo` writes went through the app's own web routes, in process: `docs/qa/reports/scripts/boot.php` sends requests through the HTTP kernel like a feature test does, with `Carbon::setTestNow` to simulate the days.

| Script | What it does |
|---|---|
| `scripts/seed.php` | 2 branches (مكتب مخيم 2 = 1, مكتب البريج = 2), 8 QA users (3 collectors, 2 branch admins, accountant, financial auditor, data entry), 6 meter boxes, 60 subscribers (fake names, 0590xxxxxx), old debts on 2026-10-15, 3 weekly reading cycles (weeks 2026-11-20 / 11-27 / 12-04: 177 approved readings, one zero-consumption subscriber) |
| `scripts/pay.php` | 2026-11-29 … 12-17: 112 payments (cash by 3 collectors, bank transfers by the admin), decimals, a 999.99 overpayment, payments at 00:30 and 01:30 Gaza, a bank transfer refunded the next day, a discount, a clearing, a 987,654.32 payment, weekly box sealing |
| `scripts/pay2.php` | 2026-12-17: a payment deleted (refunded) the same day, a 2026-12-14 payment deleted on 12-17, a USD payment (20 USD at 3.6543 = 73.09 ₪), a reading bill cancelled |
| `scripts/verify_reports.php` | Recomputes `/reports` with plain SQL (PDO) and compares it field by field |
| `scripts/verify_statements.php` | Each subscriber's statement summary vs `SUM(amount)` and charged − paid − discounted − cleared |
| `scripts/perf.php` | Times every report on `big` (3,000 subscribers, 66,000 lines, 10 collectors, 5 branches; bulk SQL) and counts queries |

The app refuses these cases, so they could not be seeded: a meter rollover (99990 → 5) and a lower reading after a meter change. Both are rejected with "current reading cannot be below the previous". A meter change goes through the reading-baseline form instead, which I did not use.

## 1. Inventory: reports, prints and exports

| # | Screen / output | Route | Filters | Formats | Access |
|---|---|---|---|---|---|
| 1 | Financial reports: overview, collections, movements | `GET /reports` (`ReportController@index`) | branch (one/all), from–to (≤ 92 days, ≤ today), presets, kind (all/payments/charges/discounts/corrections), page | screen; print (`print=1`, `print_view=summary|lines`); Excel (client, ExcelJS) | `reports.view` (+ `reports.view_all` for all branches) |
| 2 | Reports: boxes section | `GET /reports?section=boxes` | branch, period, search, filter status/type/collector/currency, sort | screen, print, Excel (`detailExport`) | same |
| 3 | Reports: debts (aging) section | `GET /reports?section=debts` | branch, as-of date (`to`), age, branch name, search, sort | screen, print, Excel | same |
| 4 | Reports: account statement section | `GET /reports?section=statement&subscription=` | subscription, period, side, type, search | screen, print, Excel | same + `view` on the subscription |
| 5 | Reports lines CSV | `GET /reports/lines.csv` | branch, from, to, kind | CSV (BOM, header with scope and period) | `reports.export` |
| 6 | Reports lines JSON (paged export) | `GET /reports/lines.json` | same, cursor | JSON | `reports.export` |
| 7 | Ledger | `GET /ledger` | period (today … all, custom), date basis, branch (auditors), type, recorded by, side, search, sort | screen; CSV `?format=csv` | `viewAny` transactions |
| 8 | Receivables | `GET /receivables` | branch, age bucket, status, search, sort | screen, print | receivables permission |
| 9 | Transaction audit | `GET /transaction-audit` | period, kind, branch, search | screen | financial audit |
| 10 | Branch performance | `GET /branch-performance`, `/{branch}` | sort | screen | super admin (ranking); branch (detail) |
| 11 | Dashboard | `GET /dashboard` | days 7/30/90, branch, governorate, method, search | screen | auth |
| 12 | Collector summary | `GET /payments/summary` | — | screen | `viewOwnCashBoxes` |
| 13 | Cash boxes, box page, entries | `GET /payments/cash-boxes`, `/payments/cash-boxes/{box}`, `/payments/cash-boxes/entries`, `/payments/entries` | branch, person, status, type | screen; box CSV `?format=csv`; print | closing access |
| 14 | Cash box report | `GET /payments/cash-boxes/report` | box, filter active/mismatched/returned/all | screen, print, Excel | closing access |
| 15 | Money flow strip | `GET /payments/money-flow` | branch_id | JSON | closing access |
| 16 | Subscriber statement | `GET /subscriptions/{id}/statement` | in-page filters | screen; print; Excel (client) | `view` subscription |
| 17 | Statement print preview | `GET /subscriptions/statement-print` | subscription, view, filter.*, history | print | `view` subscription |
| 18 | Payment receipt | `GET /subscriptions/{s}/payments/{t}/receipt` | — | print | `view` |
| 19 | Reading cycle print / paper sheets | `GET /reading-cycles/print`, `/paper-sheets` | cycle, boxes | print | readings |
| 20 | Meter box subscriber list print | `GET /meter-boxes/subscriptions-print` | box | print | meter boxes |
| 21 | Meter readings / reading history | `/meter-readings`, reading history modal | week, status | screen, print, Excel | readings |
| 22 | Company forms / documents | `/company-forms/*`, `/company-documents/*` | — | print | forms |
| 23 | API v2 | `/api/v2/ledger`, `/receivables`, `/reports/summary`, `/branch-performance{/id}`, `/transaction-audit`, `/dashboard`, `/collections/summary`, `/subscriptions/{id}/statement`, `.../receipt` | as the web pages | JSON | v2 token + plan features `advanced_reports`, `financial_audit`, `dashboard` |

Excel files are built in the browser (`resources/js/lib/excelWorkbook.js`, ExcelJS). Text is written as plain strings, never as formulas, so they are safe from formula injection. Totals are `SUBTOTAL` formulas.

## 2. Verification tables (expected = independent SQL, shown = page)

### 2.1 `/reports` overview

| Scope | Period | Figures checked | Result |
|---|---|---|---|
| Branch 1 | 2026-11-29 … 12-17 | opening 57,602.00 · charges 109,080.00 · credits 990,370.14 · corrections −3,084.65 (3) · closing −826,772.79 · collections 76 / 990,357.64 (cash 989,757.64, non-cash 600.00) · 3 collectors · readings 57 / 1,259 kWh / billed 109,080.00 · last-day balance · Σ days.payments | all match |
| Branch 2 | same | opening 59,188.00 · closing 173,907.26 · collections 44 / 2,385.74 | all match |
| All | same | opening 116,790.00 · charges 226,140.00 · credits 992,785.88 · corrections −3,009.65 (4) · closing −652,865.53 · collections 120 / 992,743.38 · 4 collectors | all match |
| All | 2026-12-09 (payments at 00:30, 01:30 Gaza) | collections 8 / 179.15 | all match |
| All | 2026-12-16 (987,654.32 payment) | collections 987,843.02 | all match |
| All | 2026-10-15 (DST, UTC+3) | charges 1,220.00 | all match |
| All | 2026-10-20 … 12-17 (crosses the 2026-10-24 DST change) | opening 1,220.00 · charges 341,710.00 · collections 992,743.38 | all match |
| Branch 1 | 2026-11-01 (empty day) | zeros, opening 562.00 | all match |
| Branch 2 | 2026-12-17 (today) | collections 2 / 31.00 | all match |

### 2.2 Other reports

| Report | Expected (SQL) | Shown | Result |
|---|---|---|---|
| Boxes section, all, 11-29 … 12-17: 14 boxes | Σ entries of standing payments per box | same per box (amount and count) | match |
| Debts, as of 2026-12-17 | 58 debtors, 331,606.19; credit −984,471.72 (2) | same | match |
| Debts, as of 2026-12-01 | 59 debtors, 116,288.45; credit −17.35 | same | match |
| Receivables summary | 58 / 331,606.19 | same; buckets sum to the total | match |
| Subscriber statements (60) | `SUM(amount)` per subscriber | balance; charged − paid − discounted − cleared = balance | 60/60 match |
| Ledger, custom 11-29 … 12-17 | opening 116,790.00; opening + net = −652,865.53 = reports closing | same | match |
| Ledger CSV, same period | 244 lines; non-cancelled debit 223,020.00 / credit 992,675.53 = page | same | match |
| Reports CSV, all, 11-29 … 12-17 | 244 lines (= SQL count); debit − credit = −769,655.53 = closing − opening | same | match |
| Branch performance | branch 1 owed 157,698.93 (28), charges 163,562.00, paid 990,322.29; branch 2 owed 173,907.26 (30) | same | match |
| Dashboard 30 days | collections 992,743.38 (= reports); per-branch totals | same | match |
| Cash box report, box 1 | 18 entries, 501.60 | same | match |
| Reports "receipts" | adjusted 992,633.03 = confirmed + pending; = ledger "collected" | same | match |

### 2.3 Cross-report consistency

| Same figure | Where | Values | Verdict |
|---|---|---|---|
| Period collections | reports / dashboard / reports CSV | 992,743.38 / 992,743.38 / 992,743.38 (+40.00 same-day refunded line marked cancelled) | consistent |
| Period charges | reports 226,140.00 vs ledger 223,020.00 | difference 3,120.00 = the reading bill cancelled on a later day | different rules, see L3 |
| Collector, 2026-12-14 | reports 106.10 vs collector summary 70.75 | difference 35.35 = the payment refunded on 12-17 | **M1** |
| Confirmed cash | reports overview 1,964.20 "confirmed" vs boxes section "closed, not received" | same boxes | **M2** |
| Branch collections vs branch boxes after a subscriber moves | see H1 | | **H1** |

### 2.4 Permission scoping (URL tampering)

Users: branch admin (branch 1), collector (branch 1), accountant (branch 1). All rows were tested; each one was scoped correctly or refused. Scripts: `scripts/check_perm.php`, `scripts/check_tamper.php`.

| Request | Branch admin | Collector | Accountant |
|---|---|---|---|
| `/reports?branch=2` | falls back to own branch | 403 | own branch |
| `/reports?section=statement&subscription=<branch-2 id>` | 404 | 403 | 404 |
| `/reports?section=debts|boxes&branch=2`, `print=1&print_view=lines&branch=2` | own branch | 403 | own branch |
| `/ledger?branch_id=2`, `filter[branch_id]=2` | own branch | 403 | 403 |
| `/receivables?branch_id=2` | own branch | 403 | 403 |
| `/subscriptions/<branch-2>/statement` | 403 | 403 | 403 |
| `/branch-performance/2` | 403 | 403 | 403 |
| `/payments/cash-boxes/report?box=<branch-2 box>` | 404 | 404 | 404 |
| `/payments/cash-boxes/report?box=<other collector's box>` | allowed (own branch) | 404 | 404 |
| `/transaction-audit?filter[branch_id]=2` | own-branch figures | 403 | 403 |
| `/reports/lines.csv` without `reports.export` | — | — | 403 (correct); but see **M3** (`scripts/check_exp.php`) |

### 2.5 Exports

- Reports CSV: UTF-8 BOM, scope and period header, 17 columns, Arabic intact, amounts as plain decimals (`987654.32`), cancelled flag. Formula injection is neutralised (test values were set directly in the DB: subscriber 2's name, a bank reference `@SUM(1+1)`, a note `+cmd`): a subscriber named `=HYPERLINK("http://example.test","x")` comes out as `'=HYPERLINK(...)` (`CsvCells::safe`). Ledger and cash-box CSVs use the same helper.
- Excel (client): strings are written as text, not formulas.
- See L1/L2 for the small export issues.

### 2.6 Performance (`big`: 3,000 subscribers, 66,000 lines; warm cache flushed; after `ANALYZE TABLE`)

| Page | Time | Queries | SQL time |
|---|---|---|---|
| `/reports` all branches, 90 days | **16.7 s** | 247 | 8.1 s |
| `/reports` print lines, 90 days | **16.6 s** | 246 | 7.6 s |
| `/reports` one branch, today | 0.26 s | 37 | 0.12 s |
| `/reports?section=debts` all | **7.0 s** | 47 | 0.6 s (PHP-bound) |
| `/reports?section=boxes` | 0.05 s | 17 | 0.01 s |
| `/reports/lines.csv` 90 days (66,000 lines) | **54.3 s** | 799 | 28.7 s |
| `/dashboard?days=90` | **9.9 s** | 84 | 1.4 s |
| `/branch-performance` | 5.0 s | 26 | 3.4 s |
| `/receivables` | 4.1 s | 30 | 2.2 s |
| `/ledger?period=all` | 1.8 s | 30 | 1.4 s |
| `/transaction-audit` | 0.05 s | 13 | 0.01 s |

On the first run, straight after the bulk insert and before table statistics were refreshed, `/receivables` took 118 s and `/branch-performance` 133 s, almost all of it in SQL. This is **unverified** as a production risk: after `ANALYZE TABLE` they fell to 4–5 s.

## 3. Findings

### High

**H1. Moving a subscriber to another branch rewrites closed past periods for both branches, and takes its entries out of the old branch's sealed boxes in the reports.**
- Code: report lines and the opening balance follow the subscriber's **current** branch (`app/Support/Reports/BranchReport.php:74-78`, `:321-334`). `app/Providers/AppServiceProvider.php:117-122` says so on purpose ("A subscription moved to another branch takes its past lines with it"). But `cash_boxes.branch_id` stays put. The branch-view global scope (`app/Support/Branches/BranchDomainScope.php:67-90` (line 81), the `SubscriptionTransaction → Subscription` parent rule) then hides the moved subscriber's transactions when a branch is viewed, so `ReportDetails::boxes()` (`app/Support/Reports/ReportDetails.php:101-108`) drops their entries. Every transaction already stores the branch it was recorded in (`subscription_transactions.branch_id`, set in `SubscriptionTransaction::booted`), but the reports do not use it.
- Reproduce (`demo`): `/reports?branch=1&from=2026-11-29&to=2026-12-05` gives closing 112,527.97, collections 1,114.03 and boxes Σ 1,040.70, with box 1 at 501.60/18 and box 6 at 25.50/1. Move subscriber 1 to branch 2 (`branch_id` 1 → 2). Branch 1 then shows closing 107,809.32, collections 932.68, boxes Σ 859.35, box 1 at **491.25/17**, and box 6 gone. Branch 2 collections rise to 1,528.54 while its boxes stay at 347.20. The cash box report for box 1 (`/payments/cash-boxes/report?box=1`) still says 501.60. Script: `docs/qa/reports/scripts/check_move.php` and `check_move2.php` (they move the subscriber back afterwards).
- Impact: a sealed, handed-over week no longer adds up. The branch's collections, its boxes and the box report give three different numbers, and the figures already printed for a closed week change. That contradicts the page's own promise that "a past day's figures never change".
- Fix: attribute lines to `subscription_transactions.branch_id`, the branch at recording time, in `BranchReport::lines/openingBalance`, the debts and the ledger. At minimum, do not let the branch-view scope remove box entries of a box that belongs to the viewed branch; scope `CashBoxPayment` by its box only.

**H2. The reports CSV takes about 54 s for 66,000 lines (90 days, 3,000 subscribers) and slows down as it goes; it will hit typical 30–60 s proxy limits.**
- Code: `app/Http/Controllers/ReportController.php:174` `$lines->lazy(500)` (the ledger CSV does the same at `app/Support/Ledger/LedgerPage.php:419`) is offset paging (`LIMIT 500 OFFSET n`) over a query ordered by `created_at, id` with a correlated `EXISTS (subscription…branch)` filter. Each chunk rescans the earlier rows. Seven eager loads per chunk make 799 queries.
- Reproduce: `QA_TENANT=big QA_HOST=big.localhost php docs/qa/reports/scripts/perf.php` (data: `scripts/big.sql`) → `/reports/lines.csv (90 days, all) 200 54291 ms 799 queries 28710 ms in SQL`.
- Impact: on hosting with a request timeout (Laravel Cloud and nginx default to about 60 s) a quarter's export for a mid-size company fails or comes back truncated. The paged `lines.json` uses `cursorPaginate` and is the better path.
- Fix: keyset iteration (`lazyById` on `id`, or a cursor on `(created_at, id)`), and join `subscriptions` once instead of `whereHas`.

### Medium

**M1. A collector's "recent days" and "today" drop a payment from its day once it is refunded later; the reports keep it there.**
- Code: `app/Support/Ledger/PaymentPage.php:241-262` (`recentDays`) and `:270-284` (`todaysPayments`) use `whereNull('cancelled_at')`. `BranchReport::isCorrection` (`app/Support/Reports/BranchReport.php:341-347`) counts a line on its own day unless it was cancelled before that day ended.
- Reproduce: payment #282 (35.35, محصل أحمد, 2026-12-14 09:15) was deleted (refunded) on 2026-12-17. As `qa_col1a`, `/payments/summary` shows `recentDays[2026-12-14].cash = 70.75`. `/reports?branch=1&from=2026-12-14&to=2026-12-14` shows that collector at **106.10**.
- Impact: the collector's own history for a closed day changes after the fact and no longer matches the reports, the box or what they handed over.
- Fix: use the same rule as `BranchReport` (count the payment on its day unless it was cancelled before that day ended; show the refund on its own day).

**M2. One report page calls the auto-sealed boxes "confirmed" in the overview and "closed, not received" in the boxes section.**
- Code: `BranchReport::receipts()` (`app/Support/Reports/BranchReport.php:220`) treats cash as confirmed when `box.status === 'received'`. `ReportDetails::boxes()` (`app/Support/Reports/ReportDetails.php:110-112`) decides from `received_at`. Weekly sealing (`BranchClosingWorkflow`, "seal expired periods without attributing receipt") sets `status=received` and leaves `received_at` null.
- Reproduce: after sealing, boxes 1–9 are `received` with `received_at` NULL. On `/reports?branch=all&from=2026-11-29&to=2026-12-17` the overview's "المقبوضات النقدية المؤكدة" is 1,964.20 (boxes 1, 2, 3, 5, 6, 7). With `section=boxes` the same boxes are "مغلق" and "مستلم" shows 0 boxes / 0.00.
- Impact: the manager reads 1,964.20 as confirmed cash on one tab and "no box received" on the next.
- Fix: decide "received" one way in both places, and label the auto-sealed state if it is not a receipt by a person.

**M3. The `reports.export` permission is enforced only on the CSV/JSON routes. The Excel data (`detailExport`) and the full-row print are served to anyone with `reports.view`.**
- Code: `app/Http/Controllers/ReportController.php:129` returns `'detailExport' => Inertia::optional(fn () => $detailTable['rows'])` with no `FinancialReportAccess::export` check. `print=1` (`:79-111`) builds every row too. Only `FinancialReportFiltersRequest` (CSV/JSON) checks export.
- Reproduce: remove `reports.export` from `qa_acc` (it keeps `reports.view`). `/reports/lines.csv` → 403 (correct). A partial Inertia reload of `/reports?section=debts&branch=1&from=2026-12-17&to=2026-12-17` with `X-Inertia-Partial-Data: detailExport` returns all 28 debtor rows (name, account, balance, buckets), and `canExport` is `false` on the same page. `print=1&print_view=lines&per_page=100` returns 100 lines.
- Impact: a role the company deliberately kept from exporting can still pull the complete data set. Data stays within the user's own branch.
- Fix: return `detailExport` only when `FinancialReportAccess::export()`; decide whether printing counts as exporting and gate it the same way.

**M4. The main report, debts and dashboard are slow at a few thousand subscribers.**
- Numbers in 2.6: `/reports` 90 days all branches 16.7 s (247 queries), the same with `print=1` 16.6 s, debts 7.0 s (PHP), dashboard 90 days 9.9 s.
- Code: `BranchReport::receipts()` (`app/Support/Reports/BranchReport.php:211-213`) walks every payment in the period with `lazyById(500)` and three eager relations (`boxEntry.box`, `boxEntry.audit`, `linkedReversals`), and the comparison runs the period's lines again. `ReportDetails::debts()` (`:38-73`) loads every line of every debtor to age it in PHP.
- Impact: managers wait 10–17 s for a quarter, and the request is close to server timeouts as data grows.
- Fix: aggregate receipts in SQL (join box and audit, `SUM` grouped by status), and age debts in SQL or cache per as-of date.

### Low

**L1. Voucher numbers lose their leading zeros when the CSV is opened in Excel.** `000057` is written unquoted (`ReportController.php:177`, `LedgerPage.php:421`), so Excel shows `57`, which no longer matches the printed receipt. Fix: write it as text (`="000057"` is blocked by the injection guard, so use a leading apostrophe or keep the Excel export path for these).

**L2. The ledger CSV has no scope or period header.** Unlike the reports CSV, a shared file does not say which branch, period or filters it covers (`app/Support/Ledger/LedgerPage.php:414-417`). The filename only has the download date.

**L3. The ledger and the reports show different totals for the same period without saying why.** The ledger drops any line cancelled at any time, together with its reversal (`SubscriptionTransaction::counted`). The reports keep the line on its own day and show the reversal as a correction. For 11-29 … 12-17 the ledger says charges 223,020.00 / credits 992,675.53, and the reports say 226,140.00 / 992,785.88. Both reconcile to the same closing balance, but nothing on either screen explains the difference. Fix: a one-line note on each, or the same basis.

### Notes (not findings)

- Cash in a foreign currency goes into the box as its shekel value (`CashBoxEntries::amount`, documented). A 20 USD payment shows as 73.09 ILS in the boxes section, while the drawer actually holds dollars.
- **Unverified:** reports use each branch's **stored** cut-off (`ClosingPeriods::dayEnd`), but the closing workflow always uses `ClosingSetting::DEFAULT_CUTOFF` (00:00). A legacy branch with a stored non-midnight cut-off would see report days and box weeks disagree. No screen can set it today, and a stored `02:00` makes day *D* run from *D−1* 02:00 to *D* 02:00.
- `?branch=abc` falls back to the user's work branch rather than "all"; harmless.

## 4. Not tested

- API v2 report endpoints with a real token. They call the same `BranchReport`, `LedgerPage` and `ReceivablesPage` code as the web pages (read, not run).
- PDF output (printing is the browser's print of the print pages; no server PDF), and visual print layout in light/dark/phone.
- Bank-transfer audits (short/over) and the `shortage`/`excess` receipt lines: no audit was posted in the data.
- Split payments, cheque and e-wallet methods, branch-domain addresses (`BRANCH_DOMAINS_ENABLED`), and a financial auditor with audit scopes (the auditor role has no `reports.view` by default).
- The 1,000,000 cap per payment allows a single 987,654.32 cash payment (it was accepted with `confirm_overpayment`). That is a payments-area question, not a report error.
