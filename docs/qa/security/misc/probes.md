# Probe log (curl against the sandbox app; statuses as observed)

Tenant isolation
- alpha session cookie on beta: 302 to beta/login; on central /panel: 302 to /panel/login
- panel session cookie on alpha: 302 to alpha/login
- alpha cookie with `Host: beta...`: 302 to beta/login; `X-Forwarded-Host: beta` on alpha: stays alpha (200)
- alpha remember cookie on beta: 302 login; on central /panel: 500 (finding L1)
- alpha API token: alpha v2 200, alpha v1 200, beta v2 401, beta v1 401, central 404
- gamma change ticket on beta: 401

Authentication
- 7 wrong web sign-ins for one user: the 6th onward answer "too many attempts"; API v2 for the same user then answers 429; `OMAR`, `Omar`, `omar ` also 429
- 8 wrong tries with rotating `X-Forwarded-For`: still limited (429)
- same user from another source address (127.0.0.2): 422 (own counter, by design; the per-username cap is 20 per 15 minutes)
- temporary password (gamma): web /dashboard 302 to /profile; POST /users and POST /governorates 302 and nothing created; v1 sign-in refused; v2 gives change_ticket
- change ticket: wrong current password 422; new = temporary 422; `password` accepted (finding M1); replay 401; ticket as bearer 401
- token after a new sign-in on the device: old 401, new 200
- user set inactive in the database only: v2 401, v1 401, web 401
- panel: 6th wrong try for one email limited; unknown email gives the same message as a wrong password

Browser
- signed-in POST without token 419, bad token 419, foreign Origin 419; GET /logout 405
- web cookie sign-in (`client=web`): http origin 403 (production), own https origin 200 + cookie, evil origin 403, no origin 403
- cookie write: no origin 403, evil origin 403, other port 403, own origin 204; cookie on v1 401; on beta 401
- /app path traversal (5 encodings) 404; /.env, /.git/config, /storage/logs/laravel.log, /composer.json 404
- 500 page with debug off: no SQL, path or trace in the body; JSON says only "Server Error"
- /_debugbar, /telescope, /horizon, /_ignition/health-check, /pulse, /log-viewer, /phpinfo.php: 404

Company status
- suspended from the panel: its API answers 423, its pages and sign-in 403

Money
- amount -5, 0, "1e3", 0.001, 9999999, "abc", [1], Arabic digits, "0x10", null, true: 422
- extra fields balance_after, created_by, branch_id, created_at, voucher_number, status, paid_on: refused (paid_on prohibited) or ignored

Transactions (a real payment, id 2): collector, data entry, accountant, auditor and a branch-2 admin all get 403 on PUT, DELETE, permanent DELETE and PATCH details; the payment under another subscription's URL is 404
