# QA: code quality and correctness review (AREA = code)

Branch `claude/qa-code`, from main at `519ac34` (2026-12-17).

Scope: `app/`, `routes/`, `database/`, `resources/js/`, `apps/mobile/src`. Load assumed: many companies (one MySQL database each), each with several branches, thousands of subscribers, a few collectors writing at once, and the scheduler running every minute across every company.

Method: read the money, readings, closing, platform-billing, provisioning and scheduled-command paths end to end, and the API v2 idempotency layer; ran the whole PHP suite on MySQL 8.0 locally with pcov coverage; wrote small reproduction tests for the findings (kept under `docs/qa/code/`, **not** added to `tests/`). Only reproduced or code-certain findings are listed; the "case" line of each says which.

## Summary

| Severity | Count | Findings |
|---|---|---|
| Critical | 0 | — |
| High | 1 | H1 trial's first payment makes the plan never expire (reproduced) |
| Medium | 2 | M1 one broken branch stops `closings:process` for the company's other branches (reproduced); M2 rejected box entries announced to every branch's closing managers (reproduced) |
| Low | 4 | L1 reading sync home-branch vs work-branch mismatch; L2 opposite lock order reading/branch (deadlock risk); L3 assignments GET takes the branch write lock; L4 failed provisioning into a pre-made database leaves it half-migrated |

Overall: the money core (decimal `Money`, `BranchLock` around every ledger write, voucher claims, idempotent web and API operations, lazy loading blocked outside production, streamed exports, per-company cache/files/backups) is in good shape; no money-rounding, double-payment or N+1 problem was found in the paths read. The bugs found sit at the edges: platform billing, the per-minute scheduler loop, and code that asks `workBranchId()` of a user who is not the request's actor.

Not covered: the Concurrency suite, the mobile Jest suite, browser suites, deep review of every report page and of `resources/js` components (only money totals and API types were checked).

## High

### H1. A trial company's first payment makes its plan open-ended (it never expires)
- `app/Support/Platform/PlatformBilling.php:56` (`$openEnded = $current !== null && $current->ends_at === null`) and `:60`.
- `app/Support/Platform/NewCompany.php:57` creates a trial with `ends_at = null` unless the optional `months` is filled (`StoreCompanyRequest.php:48`, `months` is `nullable`).
- Reproduction: create a company with status `trial`, `trial_days = 14`, no months → `tenant_plans.ends_at = NULL`, `trial_ends_at = today+14`. Record a payment of 3 months on the same plan. `$openEnded` is true, so `$newEnd = null`; the plan is saved with `ends_at = NULL, trial_ends_at = NULL` and status Active. `TenantPlan::endsOn()` returns null, so `platform:expire-companies` never suspends it and no renewal reminder is sent. The payment row shows `period_ends_on = NULL`.
- Impact: every trial converted to paid through the normal flow gets the service free forever after the first payment; lost revenue and wrong receipts.
- **Reproduced**: `docs/qa/code/TrialPaymentRepro.php` (copy into `tests/Feature/Platform/` and run) fails with "The payment covers no end date" on current main; output in `docs/qa/code/h1-repro-output.txt`.
- Why tests miss it: `TenantPaymentTest` only builds trials that already have `ends_at` (`:40`, `:57`).
- Fix: treat a plan as open-ended only when it is not a trial: `$openEnded = $current !== null && $current->ends_at === null && $current->trial_ends_at === null` (or check the tenant status), and add a test for a trial with `ends_at = null`.

## Medium

### M2. A rejected/missing box entry is announced to the closing managers of every branch, not only its own
- `app/Support/Closing/CashBoxReceiving.php:140` loops over **all** active users and keeps those for which `BranchClosingAccess::manage($user, $box->branch_id)` is true. `manage()` (`app/Support/Closing/BranchClosingAccess.php:18`) compares `$user->workBranchId()`, and `User::workBranchId()` (`app/Models/User.php:147`) returns the **current request's** branch-domain or branch-view branch before the user's own `branch_id`. So while the reviewer is a Super Admin viewing branch A (or anyone working on A's branch address), every user in the company with "Manage Branch Closings" passes the filter.
- **Reproduced**: `docs/qa/code/ClosingNotificationScopeRepro.php` (copy into `tests/Feature/`): a Super Admin viewing branch A marks one of A's clearings rejected; branch B's head receives the `BranchClosingNotification` (box number and entry id of A). Output: `docs/qa/code/m2-repro-output.txt`.
- Impact: branch heads see other branches' box numbers and rejected entries in their bell (a cross-branch leak, and noise that hides their own alerts). It also loads every active user and their permissions inside the branch lock, so the whole company's user list is read while payments in that branch wait.
- Fix: query the managers directly by their own branch: `User::query()->where('is_active', true)->where(fn ($q) => $q->where('role', UserRole::SuperAdmin)->orWhere(fn ($q) => $q->where('branch_id', $box->branch_id)->whereHas('permissions', fn ($p) => $p->where('key', PermissionKey::ManageBranchClosings->value))))` (the shape `MeterReading::approvers()` already uses), and send after the lock. Never call `workBranchId()` on a user other than the request's actor.

### M1. One failing branch stops automatic closings for every later branch of the company, every minute
- `app/Console/Commands/ProcessBranchClosings.php` `handle()` loops `$workflow->refresh(...)` over every branch with no per-branch `try`.
- `BranchClosingWorkflow::refresh()` (`app/Support/Closing/BranchClosingWorkflow.php:109`) calls `firstOrFail()` on the branch's latest workflow period, and `closeExpiredBoxes()` another `firstOrFail()`; any exception (or a lock wait timeout on a busy branch) leaves `handle()`.
- Reproduction (code path): company with branches 1, 2, 3 in the workflow; branch 1 has `workflow_started_at` set but no `closings` row with `workflow_settings` (e.g. deleted by hand or a half-finished start) → `ModelNotFoundException` → branches 2 and 3 are never refreshed; their weekly boxes do not close and missed payments are not attached, every run, until someone fixes branch 1. `RunsInEveryTenant` reports one failure for the whole company, so the alert does not name the branch.
- **Reproduced**: `docs/qa/code/ClosingsProcessIsolationRepro.php` (copy into `tests/Feature/`): with branch A's periods missing, `closings:process` throws `No query results for model [App\Models\Closing]` and branch B keeps 1 period instead of rolling to its next week. Output: `docs/qa/code/m1-repro-output.txt`.
- Same shape: `app/Console/Commands/PrepareReadingDistributions.php` (`eachById` with no per-branch catch).
- Fix: wrap each branch in `try { ... } catch (Throwable $e) { report($e); $failed = true; }`, carry on, and return FAILURE at the end.

## Low

### L1. Field reading sync checks the reader's home branch, while the list it syncs uses their work branch
- `app/Support/Readings/FieldReadingSync.php:86`: `$assignment->branch_id !== $reader->branch_id` → the submission is refused as `not_your_assignment`.
- The list the app downloads uses `ReadingAssignment::forMobileReader()` (`app/Models/ReadingAssignment.php:32`) and `MobileReadingAssignmentController::index` (`:57`), both on `$reader->workBranchId()`, which in API v2 is the token's `view_branch_id` set by `PUT /api/v2/me/work-branch` (`Api/V2/MeController.php:26`).
- Case (code-certain, not run end to end): only a Super Admin can switch branch (`BranchViewContext::available`, `app/Support/Branches/BranchViewContext.php:13`), so this hits a Super Admin who is given a mobile reading assignment: they set work branch B while their home branch is A (or none). They download B's assignments, read the meters offline, and every upload comes back `rejected / not_your_assignment`; the app keeps them as failed uploads (`apps/mobile/src/sync/readingUploader.ts:32`) that can never succeed, so they must be re-entered on the web.
- Same mix in `app/Http/Controllers/Mobile/MobileCollectionController.php:75` (`ClosingPeriods::for($request->user()->branch_id)`): "today's collections" is cut by the home branch's closing cut-off, not the work branch's.
- Fix: use `$reader->workBranchId()` in both places (the authorization token already binds the assignment to the reader); add a test with a reader whose work branch differs from `branch_id`.


### L2. Opposite lock order between reading approval/correction and cancelling a reading's charge line
- `ApproveReading::handle` (`app/Support/Readings/ApproveReading.php:27` then `:42`) and `RepriceReading::recalculate` (`app/Support/Readings/RepriceReading.php` → `CancelLine::reverse` → `withMutationLock`) lock the **reading row, then the branch row**.
- `TransactionActions::applySingleAction` (`app/Support/Ledger/TransactionActions.php:209`) locks the **branch, then the line**, then `reopenReading()` (`:347`) locks the **reading**.
- Case (code-certain, deadlock not reproduced): an admin corrects an approved reading on the readings page while another cancels that reading's charge line in the ledger at the same moment → InnoDB deadlock (1213). Data stays consistent (one transaction rolls back), but the loser gets a 500, and because both run inside an outer transaction the `BranchLock::run(..., 3)` retry does not apply.
- Fix: take the branch lock first in `ApproveReading`/`RepriceReading` (wrap them in `BranchLock::run`, then lock the reading), so every path locks branch → reading.

### L3. The app's "my reading assignments" GET writes and takes the branch's write lock on every call
- `app/Http/Controllers/Mobile/MobileReadingAssignmentController.php:59` calls `RecurringReadingDistribution::prepare($branch)`, which opens a transaction and `lockForUpdate()`s the branch row (`RecurringReadingDistribution.php`, `prepare()`), and then updates `downloaded_at` rows.
- The branch row is the same lock every payment, charge and approval of the branch takes (`BranchLock`). Each reader's pull-to-refresh therefore queues behind, and blocks, the branch's collectors. With the hourly `readings:prepare-distributions` already preparing cycles, the GET only needs to prepare when today's cycle is missing.
- Fix: check for the cycle without a lock first and call `prepare()` only when it is missing (or leave it to the scheduler).

### L4. A failed provisioning into a database made beforehand leaves it half-migrated, and the retry gives the wrong advice
- `app/Support/Tenancy/TenantProvisioner.php` `create()`: when the panel names an existing empty database (`$createDatabase = false`), a failure in `migrate` or the seeder only deletes the tenant record (the `catch` at `:77`); the tables already created stay (MySQL DDL is not transactional).
- Retrying the same company then stops at `Schema::hasTable('users')` (`:62`) with "This database already holds a company; bring it in with tenants:adopt instead" — but adopting a half-migrated database is wrong; the operator has to empty it by hand on the hosting panel.
- Case (code-certain, not run): a pre-made database on a host where one tenant migration fails (e.g. a privilege missing for a `CREATE INDEX`, or a lock timeout) → company marked Failed → "Prepare again" fails with the adopt message every time.
- Fix: on failure with a pre-made database, drop the tables this run created (`Schema::dropAllTables()` on the tenant connection, since the database was checked empty first), or make the retry message say the database must be emptied.

## Test run on MySQL

Local: MySQL **8.0.46** (Ubuntu package; CI uses 8.4), PHP 8.3.6, pcov for coverage.

- **Run 1** (`--testsuite Unit,Feature`, with coverage, 24 min): 2,805 tests, 2,744 passed, 61 errored/failed. All 61 were in 11 tenancy files (`tests/Feature/Tenancy/*`, `Platform/CompanyManagementTest`, `Platform/CompanyArchiveTest`, `ApiV2/ApiV2TenancyTest`, `ApiV2/ApiOperationPruningTest`) and came from **my** environment, not the code: I set only `DB_URL`, while CI also exports `DB_CONNECTION=mysql` and `DB_DATABASE` (`.github/workflows/tests.yml:78-84`). With `DB_CONNECTION=sqlite` from `phpunit.xml`, `tests/TestCase.php:173` and the provisioner name company databases after the SQLite file path, which MySQL refuses (`1059 Identifier name … is too long`). Re-running those 11 files with CI's variables: **all pass** (91 tests).
- Conclusion: the PHP suite is green on MySQL 8.0 with CI's settings. Note for maintainers: running the suite with `DB_URL` alone silently produces those errors; `tests/TestCase.php` could derive the test database names from the parsed URL to make that setup work too.
- **Run 2** (same suites, CI's variables, no coverage, 31 min): **2,805 / 2,805 passed**, 204,960 assertions.
- **Flaky tests: none seen.** Every test that failed in run 1 failed for the environment reason above and passed on re-run; no test changed result between the two runs. (Two runs only; a test that fails one time in many would not show.)
- An earlier attempt at run 2 with coverage was stopped by this session's 30-minute background limit, not by a test.
- **Vitest** (`npx vitest run`, `resources/js`): 30 files, 105 tests, all pass.
- **Not run**: the `Concurrency` suite (two PHP processes racing on MySQL; CI runs it), the Expo app's Jest suite (`apps/mobile`), the browser suites, `npm run lint`.

## Coverage (pcov, run 1)

Lines **95.0%** (17,183 / 18,080), methods 87.2%, classes 71.9%. Tenancy classes are under-counted in run 1 (their tests errored there); see run 2.

## Top untested risky paths

Each is money, data or operations code with no test that fails if it breaks (lines uncovered in run 1).

1. **Platform: a trial with no paid end receiving its first payment** (`PlatformBilling::record`) — untested, and broken (H1).
2. **`closings:process` when one branch throws** (`ProcessBranchClosings::handle`) — no test of a failing branch; see M1.
3. **Backups of a bucket disk** — `RunBackup::backUpFiles` lines 203-210 (copying a non-local disk such as S3/R2 file by file) and the "archive came out empty" guard (`:222`) never run in tests; production on Laravel Cloud stores files in a bucket, so the nightly and the final archive backups depend on this untested branch. Also untested: the upload's `Could not open … for upload` path (`:116`) and the truncated-archive check (`:365`).
4. **Refund of a legacy foreign-currency payment** — `TransactionActions::applyRefund` line 424 (`currency_amount` null, amount divided by the stored rate) and the "already fully refunded" refusal (`:420`).
5. **Deleting a payment that sits in a cash box** — `ClosingLedgerSync` lines 150-155 (the "linked to a closed box cannot be deleted" guard and the recount after removing the entry).
6. **Duplicate mobile writes arriving at the same instant** — the `UniqueConstraintViolationException` branches of `RecordMobilePayment` (`:57-65`), `RecordMobileAdjustment` (`:48-54`), `RecordMobileSplitPayment` (`:33-51`) and `FieldReadingSync` (`:50-54`) are not reached by the Unit/Feature suites; only the separate `Concurrency` suite can reach them (run below). These decide whether a retried payment is answered with the first one or a 500.
7. **Split-transfer actions refused for one part** — `TransactionActions` `:110` and `:138` (applying edit/delete to a split transfer when one part is closed or not allowed).
8. **Field reading upload for an assignment of another branch** — `FieldReadingSync:87`; see L1.

## Delete or merge

- **Merge the cents helpers**: `Closing::cents()/money()` (`app/Models/Closing.php:48-56`), `StatementBuilder::cents()/money()` (`app/Support/Ledger/StatementBuilder.php:605-613`) and `DebtAging::cents()` (`app/Support/Reports/DebtAging.php:216`) are the same conversion written three times (identical results today, so a future fix to one will not reach the others). Keep one pair on `App\Support\Ledger\Money` (`Money::cents()`, `Money::fromCents()`).
- **Legacy closing models nobody writes any more**: `App\Models\CashTransfer` (+ `CashTransferFactory`, `Closing::transfers()`) and `App\Models\ClosingPayment` (+ `Closing::payments()`, `ClosingEvent`) are only read (user-deletion checks, `LineHistory:175`, branch scope); no code creates rows since the cash-box workflow replaced them. Once old rows are archived, delete the models and their relations; until then mark them read-only.
- **Unversioned mobile API copy**: `routes/api.php:74-75` serves every v1 route twice (`/api/mobile/v1/*` and `/api/mobile/*`) "for builds released before v1"; the Flutter app is gone from the repo (`docs/saas/SYSTEM-DESIGN.md` §2). When `MOBILE_APP_MIN_BUILD` passes those builds, drop the unversioned group, and later the 8 `app/Http/Controllers/Mobile/*` controllers only v1 uses (`MobileAdjustment`, `MobileBrand`, `MobileCashBox`, `MobileReading`, `MobileSession`, `MobileSplitPayment`, `MobileSubscriberMessage`, `MobileSubscription`). Four (`MobileCollection`, `MobileDiagnostics`, `MobileReadingAssignment`, `MobileReadingDistribution`) also serve v2 routes; move those under `Api/V2` first.
