# QA report — design (UI/UX, visual and accessibility audit)

Branch `claude/qa-design`. Session: audit only, no application code changed.
Build under test: `main` @ 519ac34 (PR #110), Laravel 13 / Inertia 3 / React 19 / HeroUI 3, `npm run build` + `apps/mobile` `build:web` (served at `/app`).

## How it was tested

- Sandbox: SQLite (platform DB + company DB `browser` on `127.0.0.1`, platform on `localhost`, one `php -S` server). Demo company seeded with fake data (3 branches, 50 Arabic-named subscribers with fake `0599…` numbers, 5 weeks of approved readings = 383 ledger lines, cash and bank payments, 16 cash boxes, users of every role, reading cycles, a disconnection list, a message batch) plus the platform fixture from `tests/Browser/platform-fixture.php` (5 companies in each lifecycle state). Seeder and tools: `docs/qa/design/tools/` (`demo-fixture.php`, `serve.mjs`, `crawl.cjs`, `interact.cjs`).
- **98 pages** (landing, company sign-in, company app incl. every menu item, create/edit forms, print views, 13 platform-panel pages, `/app` web app) x 1440 / 1024 / 390 px x light / dark = **570 captures**, each measured for: horizontal overflow, controls under 44 px, unnamed controls, English text, Latin/Arabic digits, clipped text, console/network errors, load time, and scanned with axe (WCAG 2.1 A/AA) at 1440 and 390.
- Interaction pass (`interact.cjs`): statement window, payment window, empty/invalid create form, command palette, quick-add, branch chip, nav drawer, 404, 403 (collector), wrong-password, 40 Tab stops, print emulation to A4 and 80 mm PDFs.
- `/app` web app: signed in as a manager and a collector, opened all 22 reachable screens at 390 px light/dark (`data/app-web-nav.json`).
- Evidence: `docs/qa/design/` — contact sheets `contact-sheet.jpg` (all pages, 1440 light), `contact-sheet-dark-1440.jpg`, `contact-sheet-mobile-390.jpg`, `contact-sheet-app-390.jpg`; findings' screenshots in `evidence/`; PDFs in `prints/`; raw numbers in `data/crawl-metrics.json`.

## Summary

Overall this is a polished, consistent product: **0 console errors, 0 failed requests on real pages, average page load 1.2 s (max 1.7 s) on a single-threaded dev server, axe is clean on almost every page** (only the items below), design tokens are used almost everywhere (only 3 raw `<button>` and no raw `<select>`/`<textarea>` outside the kit), dark mode is complete, RTL and number direction are handled (`<bdi dir="ltr">`), empty/error/validation states exist and read well. The defects below are therefore specific rather than systemic; the phone layouts are where most of them live.

| Severity | Count |
|---|---|
| Critical | 0 |
| High | 1 |
| Medium | 7 |
| Low | 11 |

## High

### H1. A broken "company subscription ends…" banner with `NaN` shows on subscriber pages, for every role
- Where: `resources/js/Components/Layout/SubscriptionBanner.jsx:13-18` reads `usePage().props.subscription` and renders whenever it is truthy and `state !== 'active'`. `app/Http/Middleware/HandleInertiaRequests.php:138` shares `subscription` (the platform subscription, super-admins only), but `app/Http/Controllers/SubscriptionController.php:122` (edit), `SubscriptionStatementController.php:25` (statement, statement print) and `SubscriptionPaymentController.php:107` pass their own page prop with the same name `subscription` (the subscriber), which replaces the shared one.
- Reproduce: sign in (owner, and also a branch manager — verified) and open `/subscriptions/1/edit`, `/subscriptions/1/statement` or `/subscriptions/statement-print`.
- Impact: every user sees a warning "ينتهي اشتراك الشركة منذ NaN يومًا. آخر يوم . جدّده بالتواصل مع إدارة Super Powers." with a link to billing, on the pages used most. It is alarming, wrong, and leaks the platform-billing wording to non-owners. (Not shown in the statement *window* opened from the list, `NaN` check was negative there.) Collector not re-checked after the run was cut: likely the same (unverified).
- Fix: rename the page prop (e.g. `subscriber`) or the shared one (`platformSubscription`); make the banner require `typeof subscription.days_left === 'number'`.
- Evidence: `design/evidence/co-subscriptions_1_statement__390__light.jpg`, `co-subscriptions_1_edit__1440__light.jpg`.

## Medium

### M1. Phone: the statement action dock is cut off and short
- `تحميل حركة` renders at x = -24..95 (viewport 390), i.e. 24 px off-screen; button height is 40 px. `تسجيل دفعة` 242..366. Measured with `getBoundingClientRect` in `interact.cjs`.
- Reproduce: 390 px, `/subscriptions`, click a subscriber name, look at the floating keys at the bottom. Evidence: `evidence/ix-statement-dialog-390-light.jpg`.
- Impact: a main action's label is clipped; the dock also floats over the list rows. Fix: wrap/scroll the dock or stack as 2 columns below 420 px, 44 px height. CSS: `resources/css/app/statement.css` (dock).

### M2. Phone: tab strips are clipped with no scroll hint
- The page-section tab strips (المشتركون / الطبلونات / القراءات الأسبوعية…, ledger tabs, permissions tabs) run past the screen edge: the last label is cut ("القراءات الأ", "أعمار الديو", "التعرفات $"), with no fade, arrow or snap. Seen on `/subscriptions`, `/subscriptions/create`, `/ledger`, `/payments`, `/settings/permissions`, `/meter-readings`.
- Evidence: `evidence/co-ledger__390__light.jpg`, `co-settings_permissions__390__light.jpg`. Fix: edge fade + `scroll-snap`, auto-scroll the active tab into view, or collapse into a select under 480 px.

### M3. Phone touch targets under 44 px
- Top bar buttons (search, branch, quick-add, notifications, theme, menu) are 42x42 / 42x44 on every company page; statement/dock keys 40 px; panel top bar buttons 40x40 and the logo link 157x32; countless row/filter controls (e.g. `/subscriptions` 158 of 170 interactive elements < 44 px at 390 — many are dense table/filter controls). `data/crawl-metrics.json` has per-page counts. The `/app` web app passes (0 found).
- Fix: raise the shared `Key`/icon-button minimum to 44 px under the phone breakpoint (one change in the kit), keep dense table controls but give them 44 px hit areas via padding.

### M4. `/app` web app: refresh and deep links always land on home; unmatched routes show Expo's English dev page
- Open `/app/login`, sign in, then load `/app/readings/queue` (or press refresh on any screen): the URL becomes `/app/home`. Every one of 21 deep links tested did the same (`data/app-web-nav.json` + `interact` run). Users lose their place on refresh; links to a screen cannot be shared.
- An unknown path (e.g. `/app/cash-boxes`) shows the default English "Unmatched Route / Page could not be found / http://127.0.0.1:8137/cash-boxes / Go back / Sitemap" (note the URL has lost its `/app` prefix). Evidence: `evidence/app-unmatched-route-390-light.jpg`. Fix: custom `+not-found.tsx` in Arabic, and restore the last route (or honour the deep link) after the session loads.

### M5. Printing: no 80 mm receipt layout, and Ctrl+P on app pages prints the shell
- Receipt (`/subscriptions/2/payments/3/receipt`): A4 output is a clean half-page slip. At 80 mm width the same layout is simply scaled down (text boxes 7.4–10 pt tall, roughly 5–6 pt type); nothing in `resources/` mentions 80 mm/thermal (grepped). Collectors who print on thermal printers get tiny text. PDFs: `prints/receipt-80mm.pdf`, `prints/receipt-a4.pdf`.
- `/subscriptions/1/statement` printed with the browser prints the filter toolbar (search, kind, dates) and the 14-column table is cut at the left edge (first column "نوع الحركة" clipped) on A4 landscape; `/ledger` printed shows the whole app chrome and the skip-link as a floating box (`prints/statement-a4.pdf`, `prints/ledger-a4.pdf`, montage `evidence/prints-montage.jpg`). The dedicated print routes (`/reports`, statement-print, meter-box print, reading-cycles print, cash-box report) print cleanly, so only the plain list pages lack a print stylesheet. Fix: `@media print { .skip-link, toolbars, nav { display:none } }` on the shell; add a thermal template size.

### M6. Pages are wider than the viewport
- `/ledger` at 390 px: `scrollWidth` 395 (the page pans 5 px sideways; `scrollLeft` = -5). `/reading-cycles/1` at 1024 px (tablet landscape, light and dark): `scrollWidth` 1094, a 70 px horizontal scroll. Both reproduced twice. The invisible branch `<select>` in the top bar sits at x = -125..5 on `/ledger` (it is -129..1 elsewhere) and is the only candidate found for the phone case; cause of the 1024 case not isolated (unverified).
- Fix: keep the hidden mobile `<select>` `position: absolute; inset-inline-start: 0; width:1px; overflow:hidden` and add `overflow-x: clip` to the shell.

### M7. `/app` login: "remember me" checkbox has no accessible name and fails axe `nested-interactive`
- `<div role="checkbox" aria-checked="true" tabindex="0">` inside a pressable row (`.min-h-12.flex-row`): axe serious `nested-interactive` on `app-root`/`app-login`, all themes/viewports; the control has no label association, so a screen reader announces an unnamed checkbox. Source: `apps/mobile` login screen (Checkbox in the remember-me row). Fix: give the checkbox `accessibilityLabel`/`aria-label="تذكرني على هذا الهاتف"` and make the row the only pressable.

## Low

- **L1. `/app` on desktop is unconstrained.** At 1440 the login form and every screen stretch edge to edge with 1400 px inputs (`evidence/app-login__1440__light.jpg`). Add a `max-width: 480–560px` container (and a card) for widths > 600 px.
- **L2. Currency written four ways.** Company web: `₪ 5,421` / `₪ 0` (symbol first, no decimals); statement balance card: `0 ₪` (symbol after, huge glyph); mobile app/web app: `0.00 ₪`; receipts: `31 شيكل`. Digits are consistently Latin (good), but one shared `<Money>` format (symbol position, 2 decimals for money) would remove the mismatch (`evidence/ix-statement-dialog-390-light.jpg`, `app-المشتركون__390__light.jpg`).
- **L3. Low contrast in the SMS settings segmented choice.** Sub-labels `<small>` in «طريقة الإرسال» and «صيغة رقم الجوال»: 3.11–3.43 : 1 (light) and 4.35 : 1 (dark), needs 4.5 : 1. `evidence/co-settings_sms__390__light.jpg`.
- **L4. Scrollable tables not keyboard-reachable on phones.** axe `scrollable-region-focusable` on `/payments/entries`, `/payments/cash-boxes/entries` (390) and `/subscriptions/statement-print`: add `tabindex="0"` + label to `.data-table-container`.
- **L5. Dashboard subtitle "4 فروع في 0 محافظات".** Hide the governorate count when it is 0 (it is 0 when no area is assigned to the branches).
- **L6. English leftovers.** The Latin `Excel` export button on every table (consider «إكسل»); the mobile report screen labels date fields «من تاريخ (YYYY-MM-DD)» with a typed text field instead of a date picker (`evidence/app-التقرير_المالي__390__dark.jpg`). `Ctrl K` hint is fine.
- **L7. Disabled "تسجيل الدفعة" gives no reason.** In the payment window with nothing entered, the submit key is just greyed; the validation errors only appear on the create form. Show "أدخل المبلغ" under the key or enable it and validate on press (`evidence/ix-payment-dialog-390-light.jpg`).
- **L8. Landing mockups still show the old "MA" brand** in the product screenshots (hero and "من داخل النظام"), while the identity is Super Powers (`evidence/landing-fullpage.jpg`). Re-shoot with a neutral demo company. Pricing cards show "السعر عند الطلب" only — fine, but a "from X" figure would convert better.
- **L9. Permissions page contrast, unverified.** axe reported 1.5 : 1 for `.pm-role-chip` (white on #d0d3d6) and 1.16 : 1 for `.pm-hero-risk` once at 390 px light; likely captured mid-transition (the same page passed at 1440 and in dark). Re-check with animations off.
- **L10. Keyboard order.** 22 Tab stops (sidebar 15 + top bar 7) precede the page content on every page, with only a skip link to bypass them; the sidebar collapse and "خارج النظام" buttons showed no visible focus ring in my probe (heuristic, treat as unverified). Consider roving tab-index in the sidebar and a "skip to navigation/ search" pair.
- **L11. Phone lists start below the fold.** On `/subscriptions` at 390 the four summary cards stack (about 120 px each) before the table begins; use a 2-column grid or a horizontal strip (`evidence/co-subscriptions__390__light.jpg`).

## Checked and fine (so nobody re-tests)
No horizontal scroll on 96 of 98 pages at all three widths; no clipped Arabic text found (ellipsis only where intended); axe clean on landing, sign-in, panel (13 pages) and all other company pages except above; focus visible on all but the two probes; skip link present; every company page has exactly one `h1` and a title; 404 / 403 / wrong-password / validation states are clear and styled in light and dark (`evidence/ix-404-1440-light.jpg`, `ix-forbidden-users-1440-light.jpg`, `ix-login-error-1440-light.jpg`, `ix-subscriber-create-errors-390-light.jpg`); palette, quick-add and drawer work on phone (`ix-palette-390-light.jpg`, `ix-nav-drawer-390-dark.jpg`); `/app` has no overflow and 0 small touch targets on 22 screens; landing is accessible and the "images" flagged by my probe are lazy-loaded (not broken).
Note on JSON endpoints: `/messages/quick`, `/payments/search`, `/payments/money-flow`, `/reports/lines.json`, `/company-forms/subscriptions` return JSON; their axe `document-title` / `html-has-lang` hits are not UI issues.

## Overall impression and how to make it feel premium and faster

The visual language (glass surfaces, charcoal figures, amber accents, the dock keys, the ledger-line windows) is distinctive and consistent; the desktop is close to premium. What reads "unfinished" is almost only the phone shell and edge states. Ranked by impact / effort:

1. **Phone polish pass** (impact high, effort low): fix the dock (M1), tab strips (M2), 44 px targets (M3), summary cards as a 2-column grid (L11), overflow (M6). One kit-level change each.
2. **One `<Money>` component and one number/date formatter** shared by web, app and receipts (L2) (high / low) — also lets you drop `₪ 0` zero-noise.
3. **Kill the false alarm** (H1) and add a dev-time test that no page prop collides with a shared prop name (high / low).
4. **Dashboard when "today" is 0**: show the last active day and a call to action instead of a wall of zeros (medium / low) — most first-day impressions are empty states.
5. **Phone data tables as stacked cards** with the 3 key fields visible (medium / medium); keep the table for ≥ 768 px.
6. **Print**: shell print stylesheet + 80 mm receipt (M5) (medium / medium).
7. **`/app` web**: constrained card layout, route restoration, Arabic 404 (M4, L1) (medium / medium) — turns it from "an Expo export" into an installable PWA feel.
8. **Perceived speed**: skeleton rows on tables and deferred dashboard blocks (Inertia deferred props are available; I could not observe loading states because the local server answered in about 1 s), prefetch on sidebar hover (`<Link prefetch>`) (medium / medium).
9. **Keyboard**: roving focus in the sidebar, `g d`/`g s` go-to shortcuts documented in the palette footer (low / medium).

## Could not test / limits
MySQL (SQLite only); real timezone/clock-driven weekly reading windows; Expo native iOS/Android builds (web build only); screen readers; the `--a11y` browser suite itself (my crawl runs the same axe rule set on 98 pages instead); dialogs other than statement, payment and the create form (bulk changes, closing, cash transfers, template editors, message composer submit paths); error pages 419/500; loading skeletons (not observable on a fast local server); live SMS/bank flows; large data volumes (50 subscribers only, so pagination, long-name wrapping and virtualization at 5,000 rows are untested). Items marked "unverified" above are from code or single observations.
