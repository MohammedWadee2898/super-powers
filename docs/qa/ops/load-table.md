| Path | n (10 / 50 users) | err | p50 ms (10 / 50) | p95 ms (10 / 50) | max ms (10 / 50) |
|---|---|---|---:|---:|---:|
| `POST /auth/login` | 200 / 500 | 0 / 0 | 855 / 2855 | 1135 / 8209 | 2359 / 18034 |
| `GET /me` | 200 / 500 | 0 / 0 | 96 / 454 | 136 / 561 | 208 / 1251 |
| `POST /subscriptions/{id}/payments` | 200 / 500 | 0 / 0 | 187 / 804 | 229 / 864 | 499 / 1611 |
| `GET /reading-assignments` | 10 / 50 | 0 / 0 | 154 / 542 | 284 / 1569 | 284 / 1722 |
| `POST /reading-assignments/sync (50, first)` | 10 / 50 | 0 / 0 | 1472 / 21314 | 2948 / 37888 | 2948 / 39391 |
| `POST /reading-assignments/sync (50, retry)` | 10 / 50 | 0 / 0 | 1131 / 2346 | 2857 / 4734 | 2857 / 5435 |
