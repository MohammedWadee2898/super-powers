# QA report: mobile (Expo app + API v2)

Branch `claude/qa-mobile`. Evidence, scripts and screenshots are in `docs/qa/mobile/`.

**Environment.** Laravel 13 / PHP 8.3 / MySQL 8.0 (sandbox; CI uses 8.4), one demo company `ma` (a branch, 1,060 fake subscribers, users `collector1` / `reader1` / `manager1`, a temporary-password user), the Expo web build (`EXPO_WEB_BUILD=1 npm run build:web`) served at `/app` of the company host, Chromium via Playwright at 375x667 (SE), 360x780 (Galaxy) and 430x932 (large). `php artisan serve` with 8 workers for the concurrency tests. All data is fake (`مشترك N`, `0590xxxxxx`).

## Summary

| Severity | Count |
|---|---|
| Critical (payment/reading lost or doubled) | **0** |
| High | 1 |
| Medium | 4 |
| Low | 12 |

**No payment or reading was lost or doubled** in any scenario tried: replays, 12-way parallel resends, triple taps, lost responses, reloads while unconfirmed, offline entry, every refusal code (401, 409, 422, 423, 426, 429, 500, suspended company). Typecheck, lint and Jest (16 suites, 173 tests) pass. The problems found are one workflow dead end in reading entry, a login race on slow networks, a missing 409 on the reading sync, deep-link loss on web, plus contract/doc drift and small UX items.

## 1. Data-loss review (first, as asked)

### Checks that passed (evidence: `pw/pay2.cjs`, `pay3.cjs`, `pay5.cjs`, `offline-readings.cjs`, `readings-status.cjs`, transcript in this section)

| Scenario | Result |
|---|---|
| Payment replay, same `operation_id` | 201 + `Idempotent-Replayed: true`, one row |
| Same id, different amount | 409 `operation_conflict` |
| 12 parallel sends of one payment id | exactly 1 row; the others get 409 `operation_in_progress` (+`retry_after`) or a replay |
| Triple tap on «تسجيل الدفعة» in the app | 1 transaction (`useOneAtATime`) |
| Response lost after the server recorded the payment | screen shows «لم يُؤكَّد التسجيل», home shows «دفعة غير مؤكدة», survives a page reload, «أعد الإرسال بنفس البيانات» ends with exactly 1 row (`pending_money` works across reloads) |
| Payment refused 422 / 409 conflict (mocked) | form kept, nothing recorded |
| Payment 429 / 500 / 423 (mocked) | kept as unconfirmed, no row; resend offered |
| 401 during a payment | signed out, login screen with the server's message |
| Readings entered offline, reload while offline | app loads from cache («دون اتصال»), 3 readings still queued; online they are still queued |
| Reading send, response lost (`route.fetch` then abort) | state «غير مؤكدة», resend → exactly 3 `meter_readings` rows |
| 12 parallel syncs of the same reading id | 1 row, all 200 |
| Reading queue under 423 / 426 / 429 / 500 / 409 in progress / 422 batch / 401 | readings stay on the phone (the 422 batch falls back to one-by-one and marks only the bad reading «مرفوضة»); 426 screen says the saved readings stay; after reload the queue is intact; 401 goes to login and the message says to review and upload again |
| Suspended company (423) with a queued reading | send refused with «حساب الشركة موقوف», queue kept; web reload shows a 403 page, nothing lost |
| Sign out with queued readings | refused («لا يمكن الخروج وعلى الهاتف قراءات لم تُرسل») |
| Reading drafts | survive back-navigation and a page reload |
| Reassigning a box the reader already downloaded | server refuses without confirmation (`confirmation_box_ids`), old authorization still accepted afterwards |
| Device clock +3 / -3 days | `captured_at` sent is the trusted (server-derived) time; the app shows «ساعة الهاتف غير مضبوطة»; entry still works |
| Amount fuzz (`0`, `-5`, `0.001`, `1e3`, `10,5`, Arabic digits, `999999999999`) | all 422 |

(Distinct `operation_id`s with identical content create separate payments server-side by design; the app prevents it with `useOneAtATime`.)

### Findings in this area

**M1 (Medium). Reading sync: the same `operation_id` with a different `current_reading` is answered as the original, not 409 `operation_conflict`.**
`app/Support/Readings/FieldReadingSync.php:43` returns the stored submission for any known id without comparing the body. `docs/saas/api-v2/openapi.yaml` (header, «منع التكرار») says the same id with other content is 409 (payments do this).
Repro: POST `/api/v2/reading-assignments/sync` `{operation_id: X, current_reading: "150.00", …}`, then the same X with `"160.00"` → both 200 `accepted`; `meter_readings.current_reading` stays 150.00.
Impact: the app always resends the stored body, so a client bug is needed to hit it; if hit, the reader is told 160 was accepted while the server kept 150.
Fix: compare `subscription_id`, `assignment_id` and `current_reading` with the stored row; answer 409 `operation_conflict`.

**M4 (Medium). Registering the same subscriber concurrently with different `operation_id`s returns 500.**
`app/Models/Subscription.php:58` (`SubscriberProfile::create` in the model event) hits the unique index `subscriber_profiles_national_id_unique`. Repro: 6 parallel `POST /api/v2/subscriptions` with distinct ids and the same `national_id` → 1×201, 2×422, **3×500** (`SQLSTATE 1062`, `storage/logs/laravel.log`). No duplicate row is created (checked), but a 500 is «uncertain» for the app, which then offers a resend that ends in a 422.
Fix: catch `UniqueConstraintViolationException` and answer the same 422 as the validation rule.

## 2. Reading entry and UX on phone sizes

**H1 (High). «التالي» can land on an already-read (or already-queued) subscriber and the entry card disappears, with no input and no «التالي»/«السابق» keys.**
`apps/mobile/app/(app)/readings/box/[box].tsx:76-78,150-160`: next/previous move to `position ± 1` regardless of `editable()`, and the card renders only `current && editable(current)`; the Next/Previous keys live inside the card.
Repro (reader1, box BOX-9149; subscribers 1,4,7,10,13,16,19,25 already have readings): type a reading for subscriber 22, press «التالي» → next is 25 (already read) → only the progress dots and the list remain (screenshot `reader-card-vanishes-se.jpg`). Rows of read subscribers have no `onPress`; the reader must find and tap an open row further down the list.
Impact: the core field flow dead-ends mid-box, a reader may conclude the box is finished and leave subscribers unread (missed readings, not lost data). It happens whenever a neighbour was read before (from the web, another device or an earlier queue), which is the normal case in week two of a re-assigned box.
Fix: make next/previous skip non-editable subscribers (and keep the keys outside the card, or show a «لا قراءات مفتوحة قبل/بعد» state).

**M3 (Medium). Login on a slow network: the first tap on «دخول» posts to `/auth/login` (404) and shows «وصل رد غير مفهوم من الخادم».**
`apps/mobile/app/(onboarding)/login.tsx:23-34` sets the tenant only after `pageCompany()` has fetched the brand logo, but the form is usable before; `apps/mobile/src/api/appClient.ts:28` falls back to `baseUrl: ''`, so the request goes to `/auth/login` instead of `/api/v2/auth/login`.
Repro: Chromium throttled to 1.6 Mbps / 150 ms (`pw/slow2.cjs`), open `/app/login` directly (a reload on the login screen, or the signed-out reload), type credentials fast, tap «دخول» → 404 in the network log and the message above (screenshot `slow-login-race-galaxy.jpg`); the second tap works. The `/app/` entry is not affected because `index.tsx` sets the tenant before redirecting.
Fix: disable submit until the tenant is set, or set the tenant before awaiting the logo.

**M2 (Medium). Web build: reloading or deep-linking any inner route lands on `/home`.**
Repro: sign in, open `/app/readings/queue`, reload → `/app/home` (same for `/app/collections/12/pay`). Cause: `apps/mobile/app/index.tsx` is the only place that restores the session and it always redirects to `/home` or `/login`.
Impact: a reload or an OS tab discard on the PWA loses the screen. Saved queues, drafts and kept money survive (verified), so this is navigation loss only.
Fix: restore the session in the root layout and keep the requested route.

Low:
- **L4.** The connectivity chip stays «متصل» for several seconds after the network is cut (waited 3.5 s) and flips only after a failed request or a reload. The reader may think a save is going to sync.
- **L5.** The reader's home calls `/collections/today` and gets 403 on every load (console error) although the reader has no payment permission; gate the call.
- **L6.** Screens a role does not have are reachable by URL and show an empty frame instead of redirecting (collector at `/readings/distribution`, `/manage/ledger`, `/subscribers/new`; reader at `/manage/*`). The server returns 403, so nothing leaks.
- **L7.** The numeric keypad is mirrored in RTL (row 1 is 3 2 1, row 3 is 9 8 7). Phone keypads are normally not mirrored; unverified whether this is intended. Affects money entry muscle memory (`collector-pay-se.jpg`).
- **L8.** Sign-out while offline is refused with «تعذّر تسجيل الخروج دون اتصال» (`signout-offline-se.jpg`), so a phone handed to someone else offline stays signed in. A deliberate design (the token is revoked on the server), but a local sign-out with a queued revoke would be safer.
- **L11.** Wrong company code shows «رمز الشركة غير موجود، أو خارج فرعك»: «خارج فرعك» (outside your branch) is wrong for a company code.
- **L12.** First-load weight: `/app` transfers ~2.9 MB uncompressed on the login screen (gz: `entry` 341 KB + `__common` 164 KB, and after sign-in the sqlite wasm, 641 KB raw). Throttled to 1.6 Mbps/150 ms the login screen is interactive after **11 s** (local: 0.3 s; sign-in → home 0.8 s; warm reload → home 0.65 s). The service worker precache makes later loads fast.

Phone sizes (`pw/ux.cjs`, 27 screens × 3 sizes, `ux_metrics.json`): no horizontal overflow, no text under 12 px, no clipped elements; the only small targets are the 24×24 checkbox glyphs inside larger pressables. Screens look consistent at 360/375/430 (`manager-*-{se,galaxy,large}.jpg`).

## 3. Roles and screens (ScreenCatalog /me)

| Role | `screens[]` from `/me` | Notes |
|---|---|---|
| collector | home, collections.search/subscriber/payment/receipt_reader/split, cash_boxes.mine(+actions), account, dashboard, payments.receipt, subscriptions.browse, collections.summary | all load |
| reader (`dataEntry`) | home, readings.entry/sync/weekly, collections.search/subscriber/history, account, dashboard, subscriptions.statement, payments.receipt, subscriptions.browse, readings.submissions, subscriptions.create/edit | all load; home 403 (L5) |
| manager (`branchAdmin`) | 35 keys: all of the above plus distribution, approval, branch cash boxes, audit/ledger/receivables/reports/branch performance, disconnections, segments | all 27 routes visited at 3 sizes, no errors |

- Sign-in for the three roles works; company code resolution works (`pw/company.cjs`: invalid codes give the error above; a valid code resolves — in the sandbox the generated `api_base_url` has no port, so the redirect could not be followed, a sandbox artefact).
- First-time password change (`pw/firstlogin.cjs`): login with a temporary password goes to `/change-password`; too short → server message; same as temporary → «اختر كلمة مرور جديدة غير المؤقتة»; mismatch → client message; valid → home. Works.
- Subscription banner (`banner-soon-se.jpg`, `banner-grace-se.jpg`): shown to the Super Admin only («ينتهي اشتراك الشركة بعد يومين…», «انتهى الاشتراك — فترة سماح…»); matches `/me.subscription`.
- Not exercised in the UI for lack of data: disconnection lists, SMS, split payments, cash-box actions, subscriber registration (API-only for registration); `pending_writes` (used by those admin writes) was therefore not tested across reloads, `pending_money` and the readings queue were.

## 4. Contract check against `openapi.yaml`

`docs/qa/mobile/contract_check.py` (run: `python3 docs/qa/mobile/contract_check.py http://127.0.0.1:8000 ma.localhost 'role:user/pass' …`) calls every operation (72 paths) as collector, reader, manager and anonymous: 280 calls; checks that the status code is documented and that 2xx bodies match the schema (required keys, types, enums, nested). Writes use an empty body, so success bodies of writes are not covered (use the repo's `ApiV2ContractTest`). Results: `contract_results.json`. Final deviations (my first run had a harness bug, fixed):

- **L1.** `GET /me` → `plan.limits` is `[]` (JSON list) where the schema says object (empty PHP array). Fix: cast to `(object)`.
- **L2.** `GET /subscriptions/{id}` → `subscription.circuit_breaker_ampere` is an integer, schema says string|null.
- **L3.** `429` is returned by the write throttles (seen on clearings, split-payments, cash-box actions/confirm/audit, period-audits, bank-audit, audit-notes reply, notifications/read, disconnection confirm; the throttle runs before auth) but is not listed in those operations' responses.
- **L9.** Suspended company: the header says `/brand`, `/app/version` and `/auth/logout` are exempt from 423 `tenant_suspended`, but on the company host `GET /api/v2/brand`, `/app/version` and `/tenants/resolve` return 423 (tenancy middleware runs first). The app cannot learn about a mandatory update or reload the brand while suspended.
- **L10.** The header says a company in grace is read-only (writes 423 `tenant_read_only`); `docs/saas/LIFECYCLE.ar.md:12` says the company keeps working in grace and in practice a payment was recorded during grace; nothing in `app/` emits `tenant_read_only`. Either the doc or the code is stale (the app handles a code the server never sends).

No endpoint returned a 5xx, undocumented 4xx (other than the above), or leaked a model name in a 404.

## 5. Performance

API (1,060 subscribers, 2 boxes of ~200 subscribers assigned to a reader; sandbox PHP built-in server): `/subscriptions?per_page=100` 50 ms, search 40 ms, `/reading-assignments` with 2 big boxes 90 ms / 135 KB, `/dashboard` 70 ms, `/ledger` 50 ms, `/collections/today` 30 ms; `per_page` above 100 is a 422. UI: opening a 200-subscriber box 1.0 s, per-key latency 33–47 ms, 40 readings entered at 64 ms each, save 150 ms (the list is virtualised, ~390 DOM nodes); browse list shows 25 rows per «عرض المزيد» (42 taps to exhaust 1,060; search is the practical path), scroll worst frame 18 ms.

## 6. Tooling in apps/mobile
`npm ci` OK; `npm run typecheck` pass; `npm run lint` pass (0 warnings); `npx jest`: 16 suites, 173 tests pass; `EXPO_WEB_BUILD=1 npm run build:web` OK (first load 507 KB gz reported by the exporter).

## 7. Not tested
Native iOS/Android (SecureStore, native expo-sqlite, receipt scanner, push/deep links, OTA updates), a real device clock and real flaky radio, MySQL 8.4 (8.0 used), multi-device use of one account (`max_devices`), 30-day token expiry, SMS and disconnection writes and cash-box actions in the UI (no data), split payments, the web `/app` service worker update flow, and the `readings.sync`-expired-authorization path (the sync deadline) because the authorization is HMAC-signed server-side. Any of these should be re-checked on a device build.

## Files
`contract_check.py`, `contract_results.json`, `ux_metrics.json`, `pw/*.cjs` (Playwright scenarios; needs `QA_ADMIN_PASSWORD` for `banner.cjs`), `pw/api_lib.py` (API helper used for the semantic flows), screenshots `*.jpg`.
