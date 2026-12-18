// The load test of API v2's hot paths: sign-in, /me, a reader's upload of 50 readings and a payment.
//
//     node tests/Load/run.mjs --mysql=mysql://user:password@127.0.0.1:3306 [--users=8] [--rounds=20] [--workers=4]
//
// It builds a throwaway platform (two new databases on that MySQL server, dropped at the end; config and
// routes cached, APP_ENV=production), adds one company answering on 127.0.0.1 with `--users` readers (50 subscribers
// each) and as many collectors, serves it with PHP's built-in server and `--workers` workers (as
// `php artisan serve` does), its clock held on the cycle's reading day, and sends each user's requests
// one after another, all users at once. Each path is timed over `--rounds` requests per user; the
// upload runs once per reader (each reading is new) and again as a retry (each answered as already
// read). Prints p50/p95/max per path and writes them to storage/logs/load-tests/. Nothing but Node's
// built-ins on the Node side; on the PHP side it needs the dev dependencies (`composer install` without --no-dev: the
// fixture uses the model factories). Without --mysql it runs on SQLite files (WAL, busy timeout): fine for one user, but writers
// at once fail with "database is locked" before PHP 8.4, which cannot open SQLite transactions IMMEDIATE.
import { spawn } from 'node:child_process';
import { randomBytes, randomUUID } from 'node:crypto';
import { mkdirSync, mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { createServer } from 'node:net';
import { tmpdir } from 'node:os';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const options = Object.fromEntries(process.argv.slice(2).map((argument) => {
    const match = /^--(users|rounds|workers)=(\d+)$/.exec(argument) ?? /^--(mysql)=(mysql:\/\/.+)$/.exec(argument);
    if (!match) throw new Error('Usage: node tests/Load/run.mjs [--mysql=mysql://user:password@host:port] [--users=8] [--rounds=20] [--workers=4]');

    return [match[1], match[1] === 'mysql' ? new URL(match[2]) : Number(match[2])];
}));
const users = options.users ?? 8;
const rounds = options.rounds ?? 20;
const workers = options.workers ?? 4;

const work = mkdtempSync(path.join(tmpdir(), 'powercollect-load-'));
const output = path.join(root, 'storage/logs/load-tests');
mkdirSync(output, { recursive: true });
const port = await new Promise((resolve, reject) => {
    const listener = createServer();
    listener.once('error', reject);
    listener.listen(0, '127.0.0.1', () => {
        const { port: free } = listener.address();
        listener.close(() => resolve(free));
    });
});
const baseUrl = `http://127.0.0.1:${port}`;
const password = `Load-${randomBytes(9).toString('base64url')}`;
// The central database, and the company's beside it, are new and named for this run.
const mysql = options.mysql;
const central = mysql ? `powercollect_load_${randomBytes(4).toString('hex')}` : path.join(work, 'central.sqlite');
const companyDatabase = mysql ? `${central}_company` : path.join(work, 'company.sqlite');
const database = mysql
    ? { DB_CONNECTION: 'mysql', DB_HOST: mysql.hostname, DB_PORT: mysql.port || '3306', DB_USERNAME: decodeURIComponent(mysql.username), DB_PASSWORD: decodeURIComponent(mysql.password), DB_DATABASE: central, DB_URL: '' }
    : { DB_CONNECTION: 'sqlite', DB_DATABASE: central, DB_URL: '', DB_BUSY_TIMEOUT: '10000', DB_JOURNAL_MODE: 'wal' };
if (!mysql) writeFileSync(central, '');
const env = {
    ...process.env,
    APP_ENV: 'production', APP_DEBUG: 'false', APP_URL: baseUrl,
    APP_KEY: `base64:${randomBytes(32).toString('base64')}`,
    APP_CONFIG_CACHE: path.join(work, 'config.php'),
    APP_ROUTES_CACHE: path.join(work, 'routes.php'),
    APP_EVENTS_CACHE: path.join(work, 'events.php'),
    ...database,
    CACHE_STORE: 'database', SESSION_DRIVER: 'array', QUEUE_CONNECTION: 'sync', MAIL_MAILER: 'array',
    LOG_CHANNEL: 'single', LOG_LEVEL: 'error', TENANCY_CENTRAL_DOMAINS: 'localhost',
    BRANCH_DOMAINS_ENABLED: 'false', PHP_CLI_SERVER_WORKERS: String(workers),
    LOAD_PASSWORD: password, LOAD_USERS: String(users), LOAD_FIXTURE: path.join(work, 'fixture.json'),
    LOAD_CLOCK: '2026-10-22 10:00:00 Asia/Gaza',
    LOAD_AUTOLOAD: path.join(root, 'vendor/autoload.php'),
    LOAD_ROUTER: path.join(root, 'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php'),
};
// The reading day, for every request: readings are taken and uploaded on it.
const router = path.join(work, 'clock-router.php');
writeFileSync(router, `<?php
require_once getenv('LOAD_AUTOLOAD');
Illuminate\\Support\\Facades\\Date::setTestNow(new DateTimeImmutable(getenv('LOAD_CLOCK')));
return require getenv('LOAD_ROUTER');
`);

function run(command, args, extra = {}) {
    return new Promise((resolve, reject) => {
        const child = spawn(command, args, { cwd: root, env: { ...env, ...extra }, stdio: 'inherit' });
        child.once('error', reject);
        child.once('exit', (code) => (code === 0 ? resolve() : reject(new Error(`${command} ${args.join(' ')} failed (${code}).`))));
    });
}

/** Create or drop the run's MySQL databases, through PHP's PDO (no mysql client needed). */
function mysqlStatement(sql) {
    return run('php', ['-r', '(new PDO("mysql:host=".getenv("DB_HOST").";port=".getenv("DB_PORT"), getenv("DB_USERNAME"), getenv("DB_PASSWORD")))->exec(getenv("LOAD_SQL"));'], { LOAD_SQL: sql });
}

const headers = (token) => ({
    'Content-Type': 'application/json', Accept: 'application/json', 'X-App-Build': '100', 'X-App-Platform': 'android',
    ...(token ? { Authorization: `Bearer ${token}` } : {}),
});

/** One timed request; a status other than the expected one is counted as an error. */
async function call(method, url, token, body, expected = 200) {
    const started = performance.now();
    const response = await fetch(`${baseUrl}/api/v2${url}`, { method, headers: headers(token), body: body === undefined ? undefined : JSON.stringify(body) });
    const json = await response.json().catch(() => null);
    const ms = performance.now() - started;
    if (response.status !== expected) {
        return { ms, ok: false, error: `${method} ${url} answered ${response.status}: ${JSON.stringify(json)?.slice(0, 200)}` };
    }

    return { ms, ok: true, json };
}

const results = {};
function record(name, outcome) {
    results[name] ??= { times: [], errors: [] };
    results[name].times.push(outcome.ms);
    if (!outcome.ok) results[name].errors.push(outcome.error);

    return outcome;
}

/** Every user at once, each sending its requests one after another. */
async function phase(people, each) {
    const started = performance.now();
    await Promise.all(people.map((person) => each(person)));

    return performance.now() - started;
}

function percentile(sorted, fraction) {
    return sorted[Math.min(sorted.length - 1, Math.ceil(fraction * sorted.length) - 1)];
}

let server;
try {
    if (mysql) await mysqlStatement(`CREATE DATABASE \`${central}\``);
    await run('php', ['artisan', 'migrate', '--force', '--no-interaction', '--quiet']);
    await run('php', ['artisan', 'tenants:create', 'load', 'شركة اختبار الحمل', '--domain=127.0.0.1', `--database=${companyDatabase}`, '--no-interaction', '--quiet']);
    await run('php', ['artisan', 'tinker', '--no-interaction', '--execute', 'tenancy()->initialize("load"); require base_path("tests/Load/fixture.php");']);
    await run('php', ['artisan', 'config:cache', '--no-interaction', '--quiet']);
    await run('php', ['artisan', 'route:cache', '--no-interaction', '--quiet']);
    const fixture = JSON.parse(readFileSync(env.LOAD_FIXTURE, 'utf8'));

    server = spawn('php', ['-S', `127.0.0.1:${port}`, '-t', path.join(root, 'public'), router], { cwd: path.join(root, 'public'), env, stdio: 'ignore' });
    for (let attempt = 0; ; attempt++) {
        try {
            if ((await fetch(`${baseUrl}/up`)).ok) break;
        } catch { /* not listening yet */ }
        if (attempt > 100) throw new Error('The server did not start.');
        await new Promise((resolve) => setTimeout(resolve, 100));
    }

    const login = async (username, token) => (await call('POST', '/auth/login', token, { username, password, device_name: 'load test' })).json?.token;

    // Set-up, not timed: the manager hands each reader its five boxes.
    const managerToken = await login(fixture.manager);
    for (const reader of fixture.readers) {
        const assigned = await call('POST', `/reading-cycles/${fixture.cycleId}/assignments`, managerToken, {
            operation_id: randomUUID(), box_ids: reader.boxIds, target: 'mobile', user_id: reader.id, publish: true,
        });
        if (!assigned.ok) throw new Error(assigned.error);
    }

    const { collectors, readers } = fixture;
    for (const person of [...collectors, ...readers]) person.token = await login(person.username);

    const timings = {};
    timings['sign-in'] = await phase(collectors, async (collector) => {
        for (let round = 0; round < rounds; round++) {
            const outcome = record('POST /auth/login', await call('POST', '/auth/login', collector.token, { username: collector.username, password, device_name: 'load test' }));
            collector.token = outcome.json?.token ?? collector.token;
        }
    });
    timings.me = await phase(collectors, async (collector) => {
        for (let round = 0; round < rounds; round++) record('GET /me', await call('GET', '/me', collector.token));
    });
    timings.payment = await phase(collectors, async (collector) => {
        for (let round = 0; round < rounds; round++) {
            record('POST /subscriptions/{id}/payments', await call('POST', `/subscriptions/${collector.subscriptionId}/payments`, collector.token, {
                operation_id: randomUUID(), collector_confirmed: true, amount: '1', currency: 'ILS', payment_method: 'cash',
            }, 201));
        }
    });
    timings.download = await phase(readers, async (reader) => {
        const outcome = record('GET /reading-assignments', await call('GET', '/reading-assignments', reader.token));
        reader.readings = (outcome.json?.assignments ?? []).flatMap((assignment) => assignment.subscriptions.map((subscription) => ({
            assignment_id: assignment.id, authorization: assignment.authorization, subscription_id: subscription.id,
            current_reading: '150', captured_at: '2026-10-22T10:00:00+03:00',
        })));
    });
    for (const label of ['first', 'retry']) {
        timings[`sync ${label}`] = await phase(readers, async (reader) => {
            const outcome = record(`POST /reading-assignments/sync (50, ${label})`, await call('POST', '/reading-assignments/sync', reader.token, {
                readings: reader.readings.map((reading) => ({ ...reading, operation_id: randomUUID() })),
            }));
            const expected = label === 'first' ? 'accepted' : 'needs_review';
            const off = (outcome.json?.results ?? []).filter((result) => result.status !== expected).length;
            if (reader.readings.length !== 50 || off > 0) results[`POST /reading-assignments/sync (50, ${label})`].errors.push(`${reader.username}: ${off} of ${reader.readings.length} not ${expected}`);
        });
    }

    const rows = Object.entries(results).map(([name, { times, errors }]) => {
        const sorted = [...times].sort((a, b) => a - b);

        return { path: name, requests: times.length, errors: errors.length, p50: Math.round(percentile(sorted, 0.5)), p95: Math.round(percentile(sorted, 0.95)), max: Math.round(sorted.at(-1)) };
    });
    console.log(`\n${users} users at once, ${rounds} rounds, ${workers} PHP workers, ${mysql ? 'MySQL' : 'SQLite (WAL)'}\n`);
    console.table(rows);
    for (const [name, { errors }] of Object.entries(results)) errors.slice(0, 3).forEach((error) => console.error(`${name}: ${error}`));
    const report = path.join(output, `load-${new Date().toISOString().replaceAll(':', '-')}.json`);
    writeFileSync(report, JSON.stringify({ users, rounds, workers, database: mysql ? 'mysql' : 'sqlite', rows, phaseMs: timings }, null, 2));
    console.log(`Report: ${report}`);
    if (rows.some((row) => row.errors > 0)) process.exitCode = 1;
} catch (error) {
    console.error(error.message);
    process.exitCode = 1;
} finally {
    if (server && server.exitCode === null) server.kill();
    if (mysql) await mysqlStatement(`DROP DATABASE IF EXISTS \`${companyDatabase}\`; DROP DATABASE IF EXISTS \`${central}\``).catch((error) => console.error(error.message));
    if (path.dirname(work) === path.resolve(tmpdir()) && path.basename(work).startsWith('powercollect-load-')) {
        rmSync(work, { recursive: true, force: true });
    }
}
