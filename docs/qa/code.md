# QA: code quality and correctness review (AREA = code)

Status: **partial, in progress**. Branch `claude/qa-code`, from main at `519ac34`.

Scope: `app/`, `routes/`, `database/`, `resources/js/`, `apps/mobile/src`. Load assumed: many companies (one DB each), each with several branches, thousands of subscribers, a few collectors writing at once, the scheduler running every minute across every company.

Method: read the money, readings, closing, platform-billing and scheduled-command paths end to end; ran the PHP suite on MySQL 8.0 locally (CI uses 8.4); coverage with pcov. Only reproduced or code-certain findings are listed; anything else is marked *unverified*.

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
- Same shape: `app/Console/Commands/PrepareReadingDistributions.php` (`eachById` with no per-branch catch).
- Fix: wrap each branch in `try { ... } catch (Throwable $e) { report($e); $failed = true; }`, carry on, and return FAILURE at the end.

## Low

### L1. Field reading sync checks the reader's home branch, while the list it syncs uses their work branch
- `app/Support/Readings/FieldReadingSync.php:86`: `$assignment->branch_id !== $reader->branch_id` → the submission is refused as `not_your_assignment`.
- The list the app downloads uses `ReadingAssignment::forMobileReader()` (`app/Models/ReadingAssignment.php:32`) and `MobileReadingAssignmentController::index` (`:57`), both on `$reader->workBranchId()`, which in API v2 is the token's `view_branch_id` set by `PUT /api/v2/me/work-branch` (`Api/V2/MeController.php:26`).
- Case (code-certain, not run end to end): only a Super Admin can switch branch (`BranchViewContext::available`, `app/Support/Branches/BranchViewContext.php:13`), so this hits a Super Admin who is given a mobile reading assignment: they set work branch B while their home branch is A (or none). They download B's assignments, read the meters offline, and every upload comes back `rejected / not_your_assignment`; the readings are lost from the device queue's point of view and must be re-entered on the web.
- Same mix in `app/Http/Controllers/Mobile/MobileCollectionController.php:75` (`ClosingPeriods::for($request->user()->branch_id)`): "today's collections" is cut by the home branch's closing cut-off, not the work branch's.
- Fix: use `$reader->workBranchId()` in both places (the authorization token already binds the assignment to the reader); add a test with a reader whose work branch differs from `branch_id`.

