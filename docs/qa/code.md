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
- Why tests miss it: `TenantPaymentTest` only builds trials that already have `ends_at` (`:40`, `:57`).
- Fix: treat a plan as open-ended only when it is not a trial: `$openEnded = $current !== null && $current->ends_at === null && $current->trial_ends_at === null` (or check the tenant status), and add a test for a trial with `ends_at = null`.

## Medium

### M1. One failing branch stops automatic closings for every later branch of the company, every minute
- `app/Console/Commands/ProcessBranchClosings.php` `handle()` loops `$workflow->refresh(...)` over every branch with no per-branch `try`.
- `BranchClosingWorkflow::refresh()` (`app/Support/Closing/BranchClosingWorkflow.php:109`) calls `firstOrFail()` on the branch's latest workflow period, and `closeExpiredBoxes()` another `firstOrFail()`; any exception (or a lock wait timeout on a busy branch) leaves `handle()`.
- Reproduction (code path): company with branches 1, 2, 3 in the workflow; branch 1 has `workflow_started_at` set but no `closings` row with `workflow_settings` (e.g. deleted by hand or a half-finished start) → `ModelNotFoundException` → branches 2 and 3 are never refreshed; their weekly boxes do not close and missed payments are not attached, every run, until someone fixes branch 1. `RunsInEveryTenant` reports one failure for the whole company, so the alert does not name the branch.
- Same shape: `app/Console/Commands/PrepareReadingDistributions.php` (`eachById` with no per-branch catch).
- Fix: wrap each branch in `try { ... } catch (Throwable $e) { report($e); $failed = true; }`, carry on, and return FAILURE at the end.
