# QA — full lifecycle (partial, in progress)

Environment: local `php artisan serve` (6 workers) + MySQL 8.0 + real `queue:work`; central domain `localhost`, company `alnoor.localhost`. Playwright/Chromium, 1440 px and 390 px, screenshots in `docs/qa/lifecycle/`.

## Journal

| # | Step | Result | Evidence |
|---|---|---|---|
| 1 | Visitor signup on landing page (fake: مولدات النور الأهلية) | OK, success toast, request in panel inbox | 01, 02, 05 |
| 2 | Owner (`platform:admin`) signs in, creates company from the request | OK; ProvisionCompany job done in 9 s on the real queue | 03-08 |
| 3 | wa.me welcome | Link built correctly (970 + local number, URL, user, temp password) | 08 |
| 4 | Record payment SP-000001 | OK (plan المتقدمة 1 month; plan is open-ended, see finding L-2) | 09, 10 |
| 5 | Company admin first login, forced password change | OK: every page redirects to /profile until changed; weak password rejected in Arabic | 12-15 |
| 6 | Setup: governorate, area, 2 sub-areas, 2 branches, 2 tariffs, 3 breakers, 4 meter boxes, 5 user types, 7 users | OK through the UI | 16-28 |

## Findings (so far)

See the final report. (Partial push.)
