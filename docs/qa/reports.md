# QA: reports, prints and exports (numbers correctness)

Status: **in progress (partial)** — sections are filled as they are verified.

Environment: `main` @ 519ac34, PHP 8.3, MySQL 8.0 (sandbox), one demo company `demo` (`tenantdemo`).
Clock: real 2026-12-17; data simulated 2026-10-15 … 2026-12-17 (Asia/Gaza) with `Carbon::setTestNow`.

## How the data was made

All writes go through the app's own web routes, in process (`docs/qa/reports/scripts/boot.php` sends requests through the HTTP kernel the way a feature test does):

| Script | What it creates |
|---|---|
| `scripts/seed.php` | 2 branches (مكتب مخيم 2 = id 1, مكتب البريج = id 2), 8 QA users (3 collectors, 2 branch managers, accountant, auditor, data entry), 6 meter boxes, 60 subscribers (fake names, 0590xxxxxx phones), old debts (charges on 2026-10-15), 3 weekly reading cycles (weeks 2026-11-21, 11-28, 12-05: 177 readings approved; one zero-consumption subscriber) |
| `scripts/pay.php` | 2026-11-29 … 2026-12-17: 112 payments by 3 collectors + the admin (cash, bank transfers), decimals, a 999.99 overpayment, payments at 00:30 and 01:30 Gaza, a bank transfer refunded the next day, a discount, a clearing, a 987,654.32 payment; weekly box closings |
| `scripts/pay2.php` | 2026-12-17: a payment deleted (refunded) the same day, a 2026-12-14 payment deleted on 12-17, a USD payment (20 USD at 3.6543), a reading bill cancelled |
| `scripts/verify_reports.php` | Recomputes the `/reports` figures with plain SQL (PDO) and compares them with the page's props |

Not reachable through the app (noted, not used): a meter rollover (99990 → 5) and a meter change to a lower reading are both refused by validation ("current reading cannot be below the previous"); a meter change goes through the reading-baseline form instead.

## 1. Inventory

(see section 1 table below — being completed)

## 2. Verification: `/reports` (expected = independent SQL, shown = page props)

| Scope | Period | Checked figures | Result |
|---|---|---|---|
| Branch 1 | 2026-11-29 … 12-17 | opening 57,602.00; charges 109,080.00; credits 990,370.14; corrections −3,084.65 (3); closing −826,772.79; collections 76 / 990,357.64 (cash 989,757.64, non-cash 600.00); each collector; readings 57 / 1,259 kWh / billed 109,080.00; last day balance; Σ days.payments | all match |
| Branch 2 | same | opening 59,188.00 … closing 173,907.26; collections 44 / 2,385.74 | all match |
| All branches | same | opening 116,790.00; closing −652,865.53; collections 120 / 992,743.38; 4 collectors | all match |
| All branches | 2026-12-09 (one day; includes payments at 00:30 and 01:30 Gaza) | collections 8 / 179.15 | all match |
| Branch 2 | 2026-12-17 (today) | collections 2 / 31.00 | all match |
| Boxes section | all, 11-29 … 12-17 | 14 boxes, each amount and count vs `cash_box_payments` of standing payments | all match |

## Findings

### Medium

**M1. A collector's "recent days" and "today" drop a payment from its day once it is refunded later; the reports keep it on its day.**
- Code: `app/Support/Payments/PaymentPage.php:241-262` (`recentDays`) and `:270-284` (`todaysPayments`) filter `whereNull('cancelled_at')`, whereas `BranchReport` (`app/Support/Reports/BranchReport.php:30-36`, `isCorrection`) counts a line on its own day unless it was cancelled before that day ended.
- Reproduce: payment #282 (35.35, collector محصل أحمد, 2026-12-14 09:15) deleted/refunded on 2026-12-17. `/payments/summary` as `qa_col1a` → `recentDays[2026-12-14].cash = 70.75`; `/reports?branch=1&from=2026-12-14&to=2026-12-14` → collector محصل أحمد `106.10`.
- Impact: the collector's own history of a closed day changes after the fact and no longer matches the reports, the box for that week or what they handed over. Reconciling a past day gives two different answers.
- Fix: count a payment on its day unless it was cancelled before that day ended (reuse `BranchReport`'s rule), and show the later refund on the day it was made.

**M2. The same report page calls the auto-sealed boxes "confirmed" in the overview and "closed, not received" in the boxes section.**
- Code: overview `BranchReport::receipts()` (`app/Support/Reports/BranchReport.php:209`) treats a cash entry as confirmed when `box.status === 'received'`; boxes section `ReportDetails::boxes()` (`app/Support/Reports/ReportDetails.php:110-112`) decides from `received_at`. Weekly sealing (`BranchClosingWorkflow`, "seal expired periods without attributing receipt") sets `status = received` and leaves `received_at` null.
- Reproduce: after the weekly seal, boxes 1–9 have `status=received, received_at=NULL`. `/reports?branch=all&from=2026-11-29&to=2026-12-17`: overview "المقبوضات النقدية المؤكدة" = 1,964.20 (boxes 1,2,3,5,6,7); `section=boxes`: the same boxes are "مغلق", and "مستلم" shows 0 boxes / 0.00.
- Impact: the manager reads 1,964.20 as confirmed cash in one tab and no received boxes in the next.
- Fix: decide "received" one way in both places (status, or `received_at`), and give the auto-sealed state its own label if it is not a receipt.
