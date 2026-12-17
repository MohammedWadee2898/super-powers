# QA — full lifecycle (signup → company → readings → payments → reports → suspension → delete)

**Branch:** `claude/qa-lifecycle` · **Date of run:** 2026-12-17 · **Tester:** QA worker (lifecycle area)

**Environment.** `php artisan serve` (6 workers) + MySQL 8.0 (local) + a real `queue:work` and `schedule:work`; central domain `localhost`, company `alnoor.localhost`. Playwright/Chromium at 1440 px and 390 px (JPEG, scale 1). Everything was fake Arabic demo data (company «مولدات النور الأهلية», 059xxxxxxx numbers, example.test emails). Scripts used are in `docs/qa/lifecycle/scripts/`, screenshots in `docs/qa/lifecycle/` (numbered in journey order).

## Verdict

* **No Critical finding.** Every number recomputed independently from the DB matched (see the verification tables): per-subscriber charges, running balances, per-branch totals, cash / transfer split, cash-box totals, the finance report summary and its Excel export.
* **3 High** findings (all UI): a false "company subscription ends NaN days ago" banner on core pages, the dashboard payment shortcut is unusable by mouse, and meter-box/tariff pickers on the subscriber form are covered by the next card.
* The whole company lifecycle (reminders → grace → suspension on web/API/app → payment reactivates → suspend → archive → owner delete with a typed code) works and is idempotent.

**Companion PR:** [#112 `demo:seed {company}`](https://github.com/MohammedWadee2898/super-powers/pull/112) builds the same kind of demo company (2 branches, 60 subscribers, approved reading week, mixed payments) in one command, with a test.

## Journey

| # | Step | Result | Evidence |
|---|---|---|---|
| 1 | Visitor submits a signup request (landing page) | OK; success message; validation OK | 01, 02 |
| 2 | Owner (`platform:admin`) signs in to `/panel`, sees the request | OK | 03–05 |
| 3 | «إنشاء الشركة» from the request → real queue job `ProvisionCompany` | OK in 9 s; credentials shown once | 06–08 |
| 4 | wa.me welcome | Link correct (970 + number, login URL, user, temp password, "change it") | 08 |
| 5 | Record platform payment SP-000001 (+ receipt page) | OK, but see M3 | 09, 10 |
| 6 | Company admin first sign-in, forced password change | OK: every page redirects to `/profile` until changed; weak password rejected in Arabic | 12–15 |
| 7 | Setup via UI: governorate, area, 2 sub-areas, 2 branches, 2 tariffs, 3 breakers, 4 meter boxes, 5 user types, 7 users | OK (permissions granted by script, see M2) | 16–28 |
| 8 | 60 subscribers: 6 through the web form, 6 through API v2 `POST /subscriptions`, 48 through `subscriptions:import` (2 CSVs, incl. opening balances and a bad file dry-run) | OK; bad file reports each line | 29, scripts |
| 9 | Reading cycles opened for both branches, readers assigned to boxes and approved | OK | 31–35 |
| 10 | Readers enter via API v2 (huda / rami): 52 normal, zero, outlier (3,000 kWh), imported-big (8,425 kWh), 4 missing; lower-than-previous and duplicate-week rejected in Arabic | OK | 36, scripts |
| 11 | Manager reviews: «اعتماد الكل» skips the 2 unusual readings, they are edited inline then approved | OK (56 approved) | 36–41 |
| 12 | Payments: bank transfer (default) full + partial with reference (UI), cash overpayment (UI), 51 more through API v2: full cash, full transfer, partial, older-debt-only, overpayment (needs `confirm_overpayment`), duplicate reference / zero / negative / other-branch rejected | OK | 42–48 |
| 13 | Cash boxes: collector boxes, manager «receive», electronic entries confirmed / one marked missing | OK. Branch-closing completion and box-to-box transfers **not exercised** | 50–52 |
| 14 | SMS: company gateway enabled (fake HTTP gateway on 127.0.0.1) → message sent and logged | OK; see L-sms | 53–55 |
| 15 | Reports: all 6 tabs of `/reports`, Excel export (4 of 6 tabs offer it), statement print, 63-route crawl at 1440/390 | OK except findings | 57–60 |
| 16 | Lifecycle: reminder at 3 days (once, idempotent), banner, grace banner, suspension after grace, web/API/app blocked, payment reactivates | OK | 61–65 |
| 17 | Throwaway company: create → pay → suspend → «أرشفة الآن» (backup) → «حذف نهائي» typing the code | OK; DB dropped, backups + payments kept | 66–70 |

## Number verification (independent recomputation)

Method: `scripts/verify.py` reads raw `meter_readings`, `subscriptions`, `tariffs`, `subscription_transactions` with its own SQL and recomputes `max(round(consumption × rate, 2), minimum)` and the running balances. Inputs (readings, payments) are the rows I submitted.

| Check | Expected (mine) | App | Result |
|---|---|---|---|
| Reading charge per subscriber (56 approved readings, consumption × tariff, minimum applied) | recomputed | `subscription_transactions.amount` | 56/56 equal |
| Running `balance_after` chain per subscriber | recomputed | stored | 0 mismatches |
| Branch 1 (الشمال): opening + fees + billed − paid | 970.50 + 25.00 + 3,761.20 − 3,447.65 = **1,309.05** | sum of balances | equal |
| Branch 2 (الجنوب): | 970.50 + 0 + 3,752.10 − 3,246.97 = **1,475.63** | sum of balances | equal |
| Company total outstanding | 2,784.68 | Finance report «الرصيد الختامي» 2,784.68 | equal |
| Debits (charges) | 7,513.30 + 25.00 + 2,203.00 (imported debts) = 9,741.30 | report «التحميلات» 9,741.30 | equal |
| Receipts + credits | 6,694.62 + 262.00 = 6,956.62 | report 6,956.62 | equal |
| Cash vs transfer | cash 4,708.87 (34) / transfer 1,985.75 (14) | report and Excel «نقدي» 4,708.87 / «تحويلات» 1,985.75 | equal |
| Branch 1 cash boxes | 2,610.00 + 837.65 = 3,447.65 | page «حصّل هذا الأسبوع» 3,447.65 (box 2: 2,610; box 1: 837.65) | equal |
| Week due, branch 1 (readings page) | 3,761.20 + corrections | 26,339.70 before correcting the two flagged readings; 7,513.30 after for both branches | equal after correction |
| Collection ratio | payments 6,694.62 / debits 9,741.30 = 68.7 % | 69 % | equal |

## Findings

### Critical
None.

### High

**H-1. False «ينتهي اشتراك الشركة منذ NaN يوماً» banner on core pages (verified).**
`resources/js/Components/Layout/SubscriptionBanner.jsx:12` reads the shared Inertia prop `subscription` (company lifecycle, `HandleInertiaRequests.php:138`). Pages that pass their own prop named `subscription` (the subscriber) override it, so the banner receives the subscriber object (no `state`), is not hidden, and prints "NaN".
*Repro:* sign in as the super admin of an active company, open `/subscriptions/1/statement`, `/subscriptions/2/edit` or `/subscriptions/statement-print` (56-nan-banner-1440.jpg). The dashboard and `/subscriptions` do not show it.
*Impact:* every super admin sees an alarming, wrong subscription warning on the most-used page.
*Fix:* rename the shared prop (e.g. `companySubscription`) in `CompanyLifecycle::forUser`, `HandleInertiaRequests`, `SubscriptionBanner` and any mobile consumer; add a Vitest/Feature test that a page with a `subscription` prop does not render the banner.

**H-2. Dashboard «تسجيل دفعة» → search → pick subscriber: the payment sheet cannot be clicked (verified with real mouse events).**
The flow opens the account statement modal and, on top of it, the payment sheet. Both `modal__backdrop` elements are `inert=true`; `document.elementsFromPoint` over the amount field returns only `BODY`/`HTML`. A real mouse click on `#amount` lands outside the dialog and closes it (`active element: BODY`, `#amount` removed). Programmatic `element.click()` works, so only pointer users are affected.
*Repro:* sign in as a collector → top-bar «تسجيل دفعة» → type an account number → choose the result → click the amount field. The same payment sheet opened from `/subscriptions/{id}/statement` works (single modal).
*Impact:* the collector's fastest path to take a payment is broken (scripts: `scripts/payui.mjs` had to go through the statement page).
*Fix:* when stacking the payment sheet on the statement modal, close/replace the first modal instead of nesting two React Aria modals, or make the inner modal the only non-inert layer.
*Note:* verified in headless Chromium 1243 only.

**H-3. Subscriber form: the meter-box (and tariff) dropdown popup is covered by the next section, so options cannot be clicked.**
`/subscriptions/create` (and edit): after choosing branch and sub-area, opening «الطبلون» shows its list under the following card («تحميل رسوم اشتراك»); `elementFromPoint` at the option returns the fee card (30-bug-meterbox-dropdown-covered-1440/390.jpg). Playwright reports "subtree intercepts pointer events". Keyboard selection or scrolling tricks are needed.
*Impact:* a meter box is optional on the form, but it is the main field for reading distribution; users will save subscribers without a box.
*Fix:* raise the popover z-index above sibling cards (the cards' `backdrop-filter`/`position` create stacking contexts) or portal the popover to `body`.

### Medium

**M-1. Imported subscribers have no starting meter reading → the first bill is the whole meter value.** `subscriptions:import` creates subscriptions with `initial_reading = NULL` (48/60 rows), so the first reading is billed from 0. A reader entering a real meter value 8,425 produced a bill of **18,535 ILS** (flagged «غير معتادة»; only caught because it was flagged). `ImportSubscriptions.php` (`subscriptionFrom`/`save`). *Fix:* add an optional `initial_reading` column to the CSV, or require/flag it in the dry-run; set it before the first cycle.

**M-2. Roles are only labels; new employees have zero permissions and no templates.** `UserController.php:89,124` sets DB role `collector` for everyone but company-wide admins; «نوع المستخدم» is a label. A new reader/collector/accountant can do nothing until ~10–35 checkboxes are ticked per person in `/settings/permissions` (there is «نسخ من موظف» but no role presets, and the create-user flow does not point to the permission page afterwards). I granted permissions by script (`scripts/grant.php`). *Fix:* role presets per user type, or a prompt after creation.

**M-3. Payment form asks for «المدة بالأشهر» but ignores it when the company's plan is open-ended.** The three example plans have no duration/price. After SP-000001 (plan المتقدمة, 1 month, 45 USD) the receipt says «الخطة مفتوحة دون تاريخ انتهاء» and `tenant_plans.ends_at` stays `NULL`; reproduced on a second company (SP-000003). The company then never reaches reminders/grace/suspension. It is documented (LIFECYCLE.ar.md §3) but easy to trip over: the receipt also says "1 شهر". *Fix:* warn in the form when the chosen plan has no duration, or hide months; seed plans with a duration.

**M-4. The suspended screen is a bare "403 | حساب الشركة موقوف. تواصل مع إدارة المنصة."** (63-suspended-web-1440.jpg, also on `/app`). No styling, no renewal instructions, no contact link/number, though SYSTEM-DESIGN.md §6 promises a "جدّد اشتراكك" page. API answers 423 for login/tenant resolve and old tokens but web/app/API v1 answer 403 — inconsistent.

**M-5. Horizontal page scroll at 390 px** on `/payments/cash-boxes` (50-cashboxes-collector-390.jpg), `/settings/billing`, and the platform panel provisioning page `/panel/provisionings/{id}` (08-provisioned-390.jpg: nav cut off, title and login URL overflow). Violates the "no horizontal page scroll on phones" rule.

**M-6. Literal "undefined" in the closed-boxes period chip** on `/payments/cash-boxes`: «0 صندوق دُقّق، دُقّق undefined» (50-cashboxes-collector-1440.jpg).

**M-7. UI overpayment confirmation does not mention credit (observed, partly unverified).** Cash 200 on a 121 ILS debt was recorded after the single generic confirm «ستُسجَّل دفعة 200 ₪ نقد…» leaving −79 credit (48-payment-overpay). The API refuses without `confirm_overpayment` and explains the credit; I did not check whether the web form auto-sends the flag.

**M-8. Meter-box form cannot pick a branch without choosing governorate → area first (unverified for branches saved without an area).** On `/meter-boxes/create` the branch select is disabled («اختر منطقة أولاً»). Branches are saved with optional location; a branch without an area may be unreachable here.

**M-9. Using the mobile/API login kicks the web session without explanation.** Default `max_devices` is 1; an API v2 login for the same user ended the web session and the login page showed no message. Documented in the form text but surprising on first use.

### Low

* L-1. API v2 validation shows a raw attribute name: «حقل collector confirmed مطلوب.» (`collector_confirmed` has no Arabic attribute).
* L-2. Platform audit-log details show English keys («domain: …, status: …, plan: …»), and the panel shows UTC times (12:17) while the company shows Gaza time (14:17) for the same instant.
* L-3. Bidi: «آخر نشاط» renders `1714:17 .12/` on the profile page (13-forced-password-change-1440.jpg).
* L-4. `/reports` tabs «كشوفات حسابات المشتركين» and «سجل الحركات» have no Excel/print buttons while the first four do.
* L-5. Payment-search input: the magnifier icon overlaps the start of the placeholder (43-payment-dialog-start-1440.jpg).
* L-6. Panel payment form defaults to USD; date inputs are native (`mm/dd/yyyy`) in an Arabic page.
* L-7. Notification bell badge «9+» on a brand-new company: the admin is notified of every action they just did (`ActionCompleted`, 56 rows for 56 setup actions).
* L-8. `/payments/cash-boxes/1` returns the 404 page for the super admin while `/2` loads (reason not investigated).
* L-9. `/company-forms/subscriptions` triggers a 404 sub-request in the console.
* L-10. wa.me text and the provisioning page build the company URL without the dev port (`http://alnoor.localhost/login`); environment-specific, probably fine on a real domain.
* L-11. Landing page: the phone mockups in «من داخل النظام» render as empty dark rectangles in a full-page screenshot (possibly lazy images; unverified).
* L-12. SMS cannot be sent until the company enters a provider URL («إرسال الرسائل النصية غير مفعّل») although the server falls back to the log gateway; testers/demos need a fake gateway.
* L-13. The dev "print" of raw pages (Ctrl+P on `/meter-readings`) prints the whole app shell; the real print buttons use the print designer (not an app defect, just not usable via Ctrl+P).

### Dropdown note for automation (not a finding)
HeroUI selects in this app are not `role=option`; tests need keyboard or `element.click()`.

## What was not tested
* Expo app / `/app` web app in a browser (only API v2 and the suspended `/app` page).
* Branch closing completion (`closings:process` at the cutoff), box-to-box cash transfers, split payments, discounts/clearings/charges, disconnection lists, bulk SMS batches, bank-audit approval.
* PDF export (none offered in the pages visited; Excel only) and print designer templates beyond the statement popup.
* Automatic archive after 60 days (`platform:archive-companies`) and the 07:40 digest/mail; archive and delete were done from the panel.
* Meter replacement (reading baseline) UI; the rule «reading lower than previous» was checked through the API.
* Light/dark and glass/solid variants; mobile viewport only for page overflow.
