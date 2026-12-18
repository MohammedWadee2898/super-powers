/**
 * Screenshots of the web app (/app) on phone browser profiles, for the owner
 * to see without a phone, and a check of each screen. Nothing here ships.
 *
 *   NODE_PATH=$(npm root -g) node preview/screenshots.mjs [export-dir]
 *
 * Without an export directory it first runs `npm run build:web` (into
 * resources/web-app). The build is served at /app as Laravel serves it
 * (WebAppController: the company's meta tag, the same-origin API, the
 * isolation headers), the API is answered from preview/fixtures.mjs, and the
 * real sign-in screen is used. Each screen is checked for sideways overflow
 * and page errors; shots go to preview/shots/<device>-<screen>-<scheme>.png.
 */
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import http from 'node:http';
import { createRequire } from 'node:module';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

import { login, routes } from './fixtures.mjs';

const require = createRequire(import.meta.url);
const { chromium, devices } = require('playwright');

const here = path.dirname(fileURLToPath(import.meta.url));
const appRoot = path.dirname(here);
const shots = path.join(here, 'shots');
const COMPANY = { code: 'ma', name: 'كهرباء المستقبل', status: 'active' };

/** Phone profiles: iPhone first (Safari is the iPhone's way in), then a Samsung. */
const PROFILES = [
  ['iphone', 'iPhone 13'],
  ['samsung', 'Galaxy S9+'],
];

const PLAN = {
  collector: [
    ['home', '/home'],
    ['pay', '/collections/102/pay'],
    ['reading-box', '/readings/box/7'],
    ['more', '/more'],
  ],
  admin: [
    ['readings-approval', '/readings/approval'],
    ['subscriber-new', '/subscribers/new'],
  ],
};

const TYPES = { '.js': 'text/javascript', '.html': 'text/html', '.css': 'text/css', '.wasm': 'application/wasm', '.json': 'application/json', '.webmanifest': 'application/manifest+json', '.woff2': 'font/woff2', '.png': 'image/png', '.svg': 'image/svg+xml' };

/** WebAppController's page policy, so the preview fails where the real page would. */
const CSP = "default-src 'self'; script-src 'self' 'wasm-unsafe-eval'; worker-src 'self' blob:; style-src 'self' 'unsafe-inline'; font-src 'self'; img-src 'self' data: blob:; connect-src 'self'; manifest-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'";

/** The build at /app, as WebAppController serves it on a company's address. */
function serve(root) {
  const withCompany = (name) => fs.readFileSync(path.join(root, name), 'utf8')
    .replace('</head>', `<meta name="sp-company" content="${JSON.stringify(COMPANY).replaceAll('"', '&quot;')}">\n</head>`);
  // The screens rendered at build time, the rest from the app's page (WebAppController::PRERENDERED).
  const pages = Object.fromEntries(['login', 'company'].filter((screen) => fs.existsSync(path.join(root, `${screen}.html`))).map((screen) => [`/app/${screen}`, withCompany(`${screen}.html`)]));
  const page = withCompany('index.html');
  const server = http.createServer((request, response) => {
    const url = decodeURIComponent(request.url.split('?')[0]);
    response.setHeader('Cross-Origin-Opener-Policy', 'same-origin');
    response.setHeader('Cross-Origin-Embedder-Policy', 'require-corp');
    response.setHeader('Content-Security-Policy', CSP);
    const file = url.startsWith('/app/') ? path.join(root, url.slice('/app/'.length)) : null;
    if (file && file.startsWith(root) && fs.existsSync(file) && fs.statSync(file).isFile()) {
      response.setHeader('Content-Type', TYPES[path.extname(file)] ?? 'application/octet-stream');
      fs.createReadStream(file).pipe(response);
    } else if (url === '/app' || url.startsWith('/app/')) {
      response.setHeader('Content-Type', 'text/html; charset=utf-8');
      response.end(pages[url.replace(/\/$/, '')] ?? page);
    } else {
      response.statusCode = 404;
      response.end();
    }
  });
  return new Promise((resolve) => server.listen(0, '127.0.0.1', () => resolve(server)));
}

/** The company's API, on the page's own origin, answered from the fixtures; what they lack is logged. */
async function pretendServer(context, base, role, unknown) {
  const answers = routes(role);
  await context.route(`${base}/api/v2/**`, (route) => {
    const request = route.request();
    const key = `${request.method()} ${request.url().slice(`${base}/api/v2/`.length).split('?')[0]}`;
    const reply = (status, body) => route.fulfill({ status, headers: { 'Content-Type': 'application/json' }, body: body == null ? '' : JSON.stringify(body) });
    if (key === 'POST auth/login') {
      // The web app's sign-in: the token is the server's cookie, never the page's.
      return reply(200, { ...login(role), token: null });
    }
    if (answers[key]) {
      const body = answers[key]();
      return reply(body === null ? 204 : 200, body);
    }
    unknown.add(key);
    return reply(200, key.startsWith('GET') ? { data: [], meta: { current_page: 1, last_page: 1, per_page: 25, total: 0 } } : {});
  });
}

/**
 * The ground behind the sign-in's title, as the eye sees it: the first
 * element under it with a background colour. Its lightness must suit the
 * scheme (a page rendered at build time once kept a light ground in dark).
 */
async function groundLightness(page) {
  return page.evaluate(() => {
    let element = [...document.querySelectorAll('div')].find((node) => node.children.length === 0 && node.textContent.trim() === 'تسجيل الدخول');
    for (; element; element = element.parentElement) {
      const [r, g, b, a = 1] = (getComputedStyle(element).backgroundColor.match(/[\d.]+/g) ?? []).map(Number);
      if (a > 0) {
        return (0.2126 * r + 0.7152 * g + 0.0722 * b) / 255;
      }
    }
    return null;
  });
}

/** Signs in through the real sign-in screen. */
async function signIn(page, base, role, label, problems) {
  // Where a new visitor lands (the page rendered at build time, then the app takes it over).
  await page.goto(`${base}/app/login`);
  await page.getByLabel('اسم المستخدم').waitFor();
  await page.waitForTimeout(800);
  const lightness = await groundLightness(page);
  const dark = await page.evaluate(() => window.matchMedia('(prefers-color-scheme: dark)').matches);
  if (lightness === null || (dark ? lightness > 0.3 : lightness < 0.7)) {
    problems.push(`${label}: the sign-in's ground (lightness ${lightness}) does not suit ${dark ? 'dark' : 'light'} mode`);
  }
  if (role === 'collector') {
    await page.screenshot({ path: path.join(shots, `${label.split('/')[0]}-sign-in-${dark ? 'dark' : 'light'}.png`) });
  }
  await page.getByLabel('اسم المستخدم').fill(role);
  await page.getByLabel('كلمة المرور').fill('password');
  await page.getByRole('button', { name: 'دخول' }).click();
  try {
    await page.waitForURL(/\/app\/home/, { timeout: 20_000 });
    await page.getByRole('tab').first().waitFor({ timeout: 20_000 });
  } catch (error) {
    await page.screenshot({ path: path.join(shots, 'sign-in-failed.png') });
    throw error;
  }
}

/** The in-app path, opened as a link inside the app would be. */
async function open(page, route) {
  await page.evaluate((href) => {
    window.history.pushState({}, '', href);
    window.dispatchEvent(new PopStateEvent('popstate'));
  }, `/app${route}`);
  await page.waitForTimeout(1200);
  await page.evaluate(() => document.fonts.ready);
}

const root = process.argv[2] ? path.resolve(process.argv[2]) : (execFileSync('npm', ['run', 'build:web'], { cwd: appRoot, stdio: 'inherit' }), path.resolve(appRoot, '../../resources/web-app'));
const server = await serve(root);
const base = `http://127.0.0.1:${server.address().port}`;
fs.mkdirSync(shots, { recursive: true });
const browser = await chromium.launch(fs.existsSync('/opt/pw-browsers/chromium') ? { executablePath: '/opt/pw-browsers/chromium' } : {});
const unknown = new Set();
const problems = [];
const saved = [];

try {
  for (const [device, profile] of PROFILES.filter(([name]) => !process.env.PREVIEW_DEVICE || name === process.env.PREVIEW_DEVICE)) {
    const { defaultBrowserType: _browser, ...descriptor } = devices[profile];
    for (const [role, screens] of Object.entries(PLAN)) {
      for (const scheme of ['light', 'dark']) {
        const context = await browser.newContext({ ...descriptor, colorScheme: scheme, locale: 'ar', timezoneId: 'Asia/Gaza' });
        await pretendServer(context, base, role, unknown);
        const page = await context.newPage();
        page.on('pageerror', (error) => problems.push(`${device}/${role}/${scheme}: page error: ${error.message}`));
        page.on('console', (message) => {
          if (/Content Security Policy|hydrat/i.test(message.text())) {
            problems.push(`${device}/${role}/${scheme}: ${message.text().slice(0, 200)}`);
          }
        });
        if (process.env.PREVIEW_DEBUG) {
          page.on('console', (message) => console.warn(`[${device}/${role}/${scheme}] ${message.type()}: ${message.text().slice(0, 300)}`));
        }
        await signIn(page, base, role, `${device}/${role}/${scheme}`, problems);
        for (const [name, route] of screens) {
          await open(page, route);
          const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
          if (overflow > 0) {
            const culprits = await page.evaluate(() => {
              const frame = document.getElementById('root').getBoundingClientRect();
              const describe = (el) => { const box = el.getBoundingClientRect(); return `${el.tagName.toLowerCase()}[${Math.round(box.left)}..${Math.round(box.right)}] ${(el.textContent ?? '').trim().slice(0, 30)}`; };
              return [...document.querySelectorAll('#root *')]
                .filter((el) => { const box = el.getBoundingClientRect(); return box.width > 0 && (box.left < frame.left - 1 || box.right > frame.right + 1); })
                .slice(0, 3)
                .map(describe)
                .concat(`root[${Math.round(frame.left)}..${Math.round(frame.right)}]`);
            });
            problems.push(`${device}/${name}/${scheme}: ${overflow}px sideways overflow (${culprits.join('; ')})`);
          }
          if (name === 'pay') {
            // The amount pad is the app's own keys: tapping one must not focus a text box (which opens the phone's keyboard).
            await page.getByRole('button', { name: '5', exact: true }).first().tap();
            const focused = await page.evaluate(() => document.activeElement?.tagName ?? '');
            if (['INPUT', 'TEXTAREA'].includes(focused)) {
              problems.push(`${device}/${name}/${scheme}: the amount pad focused a text box`);
            }
          }
          const file = path.join(shots, `${device}-${name}-${scheme}.png`);
          await page.screenshot({ path: file });
          saved.push(path.relative(appRoot, file));
        }
        await context.close();
      }
    }
  }
} finally {
  await browser.close();
  server.close();
}

console.log(saved.join('\n'));
if (unknown.size > 0) {
  console.log(`Answered with an empty response (not in preview/fixtures.mjs): ${[...unknown].join(', ')}`);
}
if (problems.length > 0) {
  console.log(`Problems:\n${problems.join('\n')}`);
  process.exitCode = 1;
}
