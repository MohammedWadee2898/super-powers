// Starts a long-lived QA sandbox: platform DB + company "browser" (127.0.0.1) + demo data, server on :PORT. Usage: node serve.mjs <workdir> <port>
import { spawn, spawnSync } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import { mkdirSync, writeFileSync, existsSync } from 'node:fs';
import path from 'node:path';
const root = process.cwd();
const [work, port] = [process.argv[2], process.argv[3] ?? '8137'];
mkdirSync(work, { recursive: true });
const db = path.join(work, 'app.sqlite');
const base = `http://127.0.0.1:${port}`;
const env = { ...process.env, APP_ENV: 'local', APP_DEBUG: 'true', APP_URL: base,
  APP_KEY: existsSync(path.join(work, 'key')) ? (await import('node:fs')).readFileSync(path.join(work, 'key'), 'utf8') : `base64:${randomBytes(32).toString('base64')}`,
  APP_CONFIG_CACHE: path.join(work, 'config.php'), APP_ROUTES_CACHE: path.join(work, 'routes.php'), APP_EVENTS_CACHE: path.join(work, 'events.php'),
  DB_CONNECTION: 'sqlite', DB_DATABASE: db, DB_URL: '', SESSION_DRIVER: 'file', SESSION_COOKIE: 'qa_design', SESSION_SECURE_COOKIE: 'false',
  CACHE_STORE: 'array', QUEUE_CONNECTION: 'sync', MAIL_MAILER: 'array', BRANCH_DOMAINS_ENABLED: 'false', OUT_DIR: work,
  TENANCY_CENTRAL_DOMAINS: 'localhost', TENANCY_SUBDOMAIN_BASE: 'localhost', TENANCY_DATABASE_PREFIX: path.join(work, 'tenant-') };
writeFileSync(path.join(work, 'key'), env.APP_KEY);
const php = (...a) => { const r = spawnSync('php', a, { cwd: root, env, stdio: 'inherit' }); if (r.status) throw new Error('failed: ' + a.join(' ')); };
if (!existsSync(db) || process.argv[4] === 'fresh') {
  writeFileSync(db, '');
  php('artisan', 'migrate', '--force', '--no-interaction', '--quiet');
  php('artisan', 'tenants:create', 'browser', 'شركة الاختبار', '--domain=127.0.0.1', `--database=${path.join(work, 'company.sqlite')}`, '--no-interaction', '--quiet');
  const inCo = (c) => php('artisan', 'tinker', '--no-interaction', '--execute', `tenancy()->initialize("browser"); ${c}`);
  inCo('Illuminate\\Support\\Facades\\Artisan::call("db:seed", ["--class" => "CurrencyRateSeeder", "--force" => true]);');
  inCo('App\\Models\\User::factory()->superAdmin()->create(["name" => "مالك الشركة", "username" => "owner", "password" => "Strong-Pass-2026"]);');
  inCo('require base_path("docs/qa/design/tools/demo-fixture.php");');
  php('artisan', 'tinker', '--no-interaction', '--execute', 'App\\Models\\PlatformAdmin::query()->create(["name" => "مالك المنصة", "email" => "owner@superpowers.test", "password" => "Strong-Pass-2026", "role" => "owner"]);');
  php('artisan', 'tinker', '--no-interaction', '--execute', 'require base_path("tests/Browser/platform-fixture.php");');
}
const server = spawn('php', ['-S', `127.0.0.1:${port}`, '-t', path.join(root, 'public'), path.join(root, 'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')], { cwd: path.join(root, 'public'), env, stdio: 'inherit' });
console.log('READY', base);
process.on('SIGTERM', () => { server.kill(); process.exit(0); });
