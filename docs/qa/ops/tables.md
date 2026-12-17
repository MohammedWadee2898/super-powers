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
