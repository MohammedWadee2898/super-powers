# QA report: mobile (Expo app + API v2)

Status: PARTIAL (work in progress; updated after each step).
Environment: Laravel 13 / PHP 8.3 / MySQL 8.0 (sandbox), one demo company `ma` (branch, 60 fake subscribers, users collector1 / reader1 / manager1), Expo web build served at `/app` of the company host, Chromium (Playwright) at 375x667, 360x780, 430x932. All data is fake (`مشترك N`, `0590xxxxxx`).

## Summary so far

No payment or reading was lost or doubled in any server or app scenario tried (see "Data-loss checks that passed"). Typecheck, lint and Jest (173 tests) pass. Findings below are contract deviations and UX.

## Findings

### Medium

**M1. Reading sync: same `operation_id` with different `current_reading` is answered as if it were the original, not 409 `operation_conflict`.**
`app/Support/Readings/FieldReadingSync.php:43` returns the stored submission for any known `operation_id` without comparing the body; `docs/saas/api-v2/openapi.yaml` (header, "منع التكرار") says the same id with other content must be 409.
Repro: POST `/api/v2/reading-assignments/sync` with `{operation_id: X, current_reading: "150.00", ...}` then again with the same X and `"160.00"` -> both 200 `accepted`, `meter_readings.current_reading` stays 150.00. (Payments do return 409 for this case, so the two write paths disagree.)
Impact: today the app always resends the stored body, so it needs a client bug to trigger; if it does, the reader is told 160 was accepted while the server kept 150 (silent wrong reading).
Fix: compare the stored `current_reading`/`subscription_id`/`assignment_id`, answer 409 `operation_conflict`.

**M2. Web build: reloading or deep-linking any inner route lands on `/home`.**
Repro: sign in at `/app/login`, open `/app/readings/queue`, press reload -> URL becomes `/app/home` (also for `/app/collections/12/pay`, etc.).
Cause: `apps/mobile/app/index.tsx` is the only place that restores the session and it always redirects to `/home` or `/login`.
Impact: on the PWA a reload/OS tab-kill loses the screen the user was on (drafts that are not yet saved are lost; saved queues and kept money do survive, verified). 
Fix: restore the session in the root layout, and keep the requested route.

### Low

**L1. `GET /me` `plan.limits` is `[]` (JSON list) where the schema says object** (empty PHP array serialises as `[]`). Contract script, all roles. Fix: `(object) []` or `->all() ?: new \stdClass`.
**L2. `GET /subscriptions/{id}` `subscription.circuit_breaker_ampere` is an integer, schema says string|null.** Fix schema or cast.
**L3. 429 is not documented on the write operations** (clearings, split-payments, cash-box actions, notifications/read, disconnections confirm, period-audits, bank-audit, audit-notes reply, cash-boxes confirm/audit). The throttle middleware runs before auth, so anonymous callers see it first. Fix: document `429` or reference the header-level rule per operation.
**L4. Web: the connectivity chip keeps saying "متصل" for several seconds after the network is cut** (3.5 s waited, still online) and only flips after a request fails. Reader may think they are online while saving readings. It is correct after a failed request or a reload.
**L5. Home as reader calls `/collections/today` and gets 403** (console error on every home load) although the reader's `screens[]` do not include a collections-record screen. Fix: gate the call on the permission.
**L6. Screens a role does not have are reachable by URL and show an empty frame instead of a redirect** (e.g. collector at `/readings/distribution` or `/manage/ledger`: chrome with filters but no data, 403 in the console). No data is exposed (server returns 403).
**L7. Numeric keypad is mirrored in RTL (row 1 is 3 2 1, row 3 is 9 8 7).** Phone keypads are conventionally not mirrored; unverified whether this is intended. Affects muscle memory on money entry.

## Data-loss checks that passed
- Payment: replay with the same `operation_id` -> 201 + `Idempotent-Replayed: true`, one row; same id with a different amount -> 409 `operation_conflict`; 12 parallel sends of the same id -> exactly 1 row (others 409 `operation_in_progress` with `retry_after`, or replay).
- App: triple tap on "تسجيل الدفعة" -> one transaction. Response lost after the server recorded it -> app shows "لم يُؤكَّد", survives a page reload (home banner "دفعة غير مؤكدة", pay screen restored) and "أعد الإرسال بنفس البيانات" ends with exactly one row.
- App: 422 / 409 operation_conflict -> refused and form kept; 429 / 500 / 423 -> kept as unconfirmed (nothing recorded server side).
- Readings: three readings entered offline, page reloaded offline (app loads, shows "دون اتصال", 3 pending), back online they are still queued; first send with a lost response -> state "غير مؤكدة"; resend -> exactly 3 `meter_readings` rows.
- 12 parallel sync requests with the same reading id -> 1 row.

(Distinct `operation_id`s with identical content create separate payments server-side by design; the app prevents it with `useOneAtATime`.)

## Contract check (API v2 vs openapi.yaml)
`docs/qa/mobile/contract_check.py` calls every operation as collector, reader, manager and anonymous (280 calls) and validates status codes and 2xx bodies. After fixing my own harness: 16 deviations (L1-L3 above, nothing else). Results: `docs/qa/mobile/contract_results.json`. Note it uses empty bodies for writes, so success schemas of writes are not covered; those are covered by the flows below and the repo's `ApiV2ContractTest`.

## Tooling in apps/mobile
`npm run typecheck`: pass. `npm run lint`: pass (0 warnings). `npx jest`: 16 suites, 173 tests pass.
