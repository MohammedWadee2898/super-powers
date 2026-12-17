# QA report: ops (performance, scale, operations, deploy)

Status: PARTIAL (work in progress; this file is pushed after each major step).
Environment: sandbox, 4 vCPU / 16 GB, Ubuntu 24.04, PHP 8.3.6, MySQL **8.0.46** (apt; CI uses 8.4), `php artisan serve`-style
built-in server for HTTP checks, `APP_ENV=production`.

## 1. Fresh deploy dry run (docs/saas/DEPLOY-LARAVEL-CLOUD.md)

| Step | Command | Result | Time |
|---|---|---|---|
| Build 1 | `composer install --no-dev --optimize-autoloader` | OK | ~1 min (network) |
| Build 2 | `npm ci && npm run build` | OK | 16 s + 3 s |
| Build 3 | `(cd apps/mobile && npm ci && npm run build:web)` | OK (`resources/web-app` created) | 28 s + 38 s |
| Build 4 | `php artisan optimize` | OK (config, events, routes, views cached) | <1 s |
| Deploy | `php artisan migrate --force && php artisan tenants:migrate-all` | OK on empty DB (central tables; "0 companies migrated") | 1 s |
| Admin | `php artisan platform:admin owner@example.test "…" --role=owner` | OK, password shown once | <1 s |
| Companies | `tenants:create <code> "<name>"` x5 | OK, 5 databases `tenant_<code>` created | 8.8-9.5 s each |
| Migrate | `tenants:migrate-all` | OK, "5 companies migrated", per-company table | <1 s |
| Schedule | `schedule:list` | 9 duties listed (see below) | |
| Duties | every scheduled command run once by hand | all exit 0 (0.2-3.6 s) | |
| Scheduler | `schedule:run` | runs `closings:process`, records the scheduler heartbeat | |
| Queue | panel login -> POST `/panel/companies` -> `queue:work --stop-when-empty --tries=3 --timeout=840` | ProvisionCompany job DONE in 8 s, status `pending` -> `ready`, DB `tenant_viapanel` created | 12 s |
| Health | `GET /up` 200; `GET /health` 200 `{"status":"ok"}`; with `X-Health-Token` lists database/queue/failed_jobs/scheduler/backup | works; `scheduler` and `backup` are `warn` until the duty has run **through the scheduler** | |

(Doc-correction list and the rest of the report follow below as the work proceeds.)
