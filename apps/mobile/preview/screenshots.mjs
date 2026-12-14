/**
 * Screenshots of the app's key screens, rendered on the web, for the owner
 * to look at without a phone. Nothing here ships in the app.
 *
 *   NODE_PATH=$(npm root -g) node preview/screenshots.mjs [export-dir]
 *
 * Without an export directory it first builds one (APP_PREVIEW_WEB=1 npx expo
 * export --platform web; metro.config.js then adds the web-only stand-ins).
 * It serves the build, signs in through the real company and sign-in screens
 * against a pretend server (preview/fixtures.mjs, answered by Playwright),
 * and saves 360×760 shots in light and dark to preview/shots/.
 */
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import http from 'node:http';
import { createRequire } from 'node:module';
import os from 'node:os';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

import { COMPANY_API, login, routes, tenant } from './fixtures.mjs';

const require = createRequire(import.meta.url);
const { chromium } = require('playwright');

const here = path.dirname(fileURLToPath(import.meta.url));
const appRoot = path.dirname(here);
const shots = path.join(here, 'shots');
const PLATFORM_API = 'https://superpowers.laravel.cloud/api/v2';

function exportWeb() {
  const out = fs.mkdtempSync(path.join(os.tmpdir(), 'sp-web-'));
  execFileSync('npx', ['expo', 'export', '--platform', 'web', '--output-dir', out], { cwd: appRoot, stdio: 'inherit', env: { ...process.env, APP_PREVIEW_WEB: '1' } });
  return out;
}

/** The build, with the headers expo-sqlite's web worker needs, plus the app's fonts under /__fonts/. */
function serve(root) {
  const types = { '.js': 'text/javascript', '.html': 'text/html', '.css': 'text/css', '.wasm': 'application/wasm', '.json': 'application/json', '.ttf': 'font/ttf', '.png': 'image/png' };
  const fonts = path.join(appRoot, 'assets', 'fonts');
  const server = http.createServer((request, response) => {
    const url = decodeURIComponent(request.url.split('?')[0]);
    let file = url.startsWith('/__fonts/') ? path.join(fonts, path.basename(url)) : path.join(root, url);
    if (!url.startsWith('/__fonts/') && (!file.startsWith(root) || !fs.existsSync(file) || fs.statSync(file).isDirectory())) {
      file = path.join(root, 'index.html');
    }
    response.setHeader('Cross-Origin-Opener-Policy', 'same-origin');
    response.setHeader('Cross-Origin-Embedder-Policy', 'require-corp');
    response.setHeader('Content-Type', types[path.extname(file)] ?? 'application/octet-stream');
    fs.createReadStream(file).on('error', () => response.end()).pipe(response);
  });
  return new Promise((resolve) => server.listen(0, '127.0.0.1', () => resolve(server)));
}

const fontFaces = ['400Regular', '500Medium', '700Bold']
  .map((weight) => `@font-face { font-family: 'ReadexPro_${weight}'; src: url('/__fonts/ReadexPro_${weight}.ttf') format('truetype'); font-display: block; }`)
  .join('\n');

const cors = { 'Access-Control-Allow-Origin': '*', 'Access-Control-Allow-Headers': '*', 'Access-Control-Allow-Methods': '*', 'Cross-Origin-Resource-Policy': 'cross-origin' };

/** Answers the platform's and the company's API from the fixtures; logs what it does not know. */
async function pretendServer(context, role, unknown) {
  const answers = routes(role);
  const reply = (route, status, body) =>
    route.fulfill({ status, headers: { ...cors, 'Content-Type': 'application/json' }, body: body === null || body === undefined ? '' : JSON.stringify(body) });
  await context.route(`${PLATFORM_API}/**`, (route) => (route.request().method() === 'OPTIONS' ? reply(route, 204) : reply(route, 200, tenant)));
  await context.route(`${COMPANY_API}/**`, (route) => {
    const request = route.request();
    if (request.method() === 'OPTIONS') {
      return reply(route, 204);
    }
    const key = `${request.method()} ${request.url().slice(COMPANY_API.length + 1).split('?')[0]}`;
    if (key === 'POST auth/login') {
      return reply(route, 200, login(role));
    }
    if (answers[key]) {
      const body = answers[key]();
      return reply(route, body === null ? 204 : 200, body);
    }
    unknown.add(key);
    return reply(route, 200, key.startsWith('GET') ? { data: [], meta: { current_page: 1, last_page: 1, per_page: 25, total: 0 } } : {});
  });
}

/**
 * The company code goes through the real screen (it saves the company). The
 * sign-in screen cannot finish on the web: session.ts's deviceName() reads
 * Platform.constants, which react-native-web does not have. So the session is
 * put where «تذكرني» keeps it (the secure-store stand-in) and the app is
 * reloaded, as a phone would start signed in.
 */
async function signIn(page, base, role) {
  await page.goto(`${base}/`);
  await page.getByPlaceholder('مثال: ma').fill('ma');
  await page.getByRole('button', { name: 'متابعة' }).click();
  await page.getByLabel('اسم المستخدم').waitFor();
  const session = login(role);
  await page.evaluate((stored) => sessionStorage.setItem('session.v1', JSON.stringify(stored)), { token: session.token, remember: true, userId: session.me.user.id });
  await page.goto(`${base}/`);
  await page.waitForURL(/\/home/, { timeout: 20_000 });
  await page.getByRole('tab').first().waitFor({ timeout: 20_000 }).catch(async (error) => {
    await page.screenshot({ path: path.join(shots, 'sign-in-failed.png') });
    throw error;
  });
}

/** The in-app path, opened as a link would be (no page reload: the session lives in memory too). */
async function open(page, route) {
  await page.evaluate((href) => {
    window.history.pushState({}, '', href);
    window.dispatchEvent(new PopStateEvent('popstate'));
  }, route);
  await page.waitForTimeout(1200);
}

const plan = {
  collector: [
    ['home-collector', '/home'],
    ['pay', '/collections/102/pay'],
    ['reading-box', '/readings/box/7'],
    ['more', '/more'],
  ],
  admin: [
    ['home-admin', '/home'],
    ['readings-approval', '/readings/approval'],
    ['subscriber-new', '/subscribers/new'],
    ['segments', '/segments'],
  ],
};

const root = process.argv[2] ? path.resolve(process.argv[2]) : exportWeb();
const server = await serve(root);
const base = `http://127.0.0.1:${server.address().port}`;
fs.mkdirSync(shots, { recursive: true });
// The machine's preinstalled Chromium, whichever Playwright version resolved.
const browser = await chromium.launch(fs.existsSync('/opt/pw-browsers/chromium') ? { executablePath: '/opt/pw-browsers/chromium' } : {});
const unknown = new Set();
const saved = [];

try {
  for (const [role, screens] of Object.entries(plan)) {
    for (const scheme of ['light', 'dark']) {
      const context = await browser.newContext({ viewport: { width: 360, height: 760 }, deviceScaleFactor: 2, colorScheme: scheme, locale: 'ar', timezoneId: 'Asia/Gaza' });
      await context.addInitScript((css) => {
        document.addEventListener('DOMContentLoaded', () => {
          const style = document.createElement('style');
          style.textContent = css;
          document.head.appendChild(style);
          // The phone runs right to left throughout (expo-localization forcesRTL, native only); the page does the same.
          document.documentElement.dir = 'rtl';
        });
      }, fontFaces);
      await pretendServer(context, role, unknown);
      const page = await context.newPage();
      page.on('pageerror', (error) => console.warn(`[${role}/${scheme}] page error: ${error.message}`));
      if (process.env.PREVIEW_DEBUG) {
        page.on('console', (message) => console.warn(`[${role}/${scheme}] console ${message.type()}: ${message.text().slice(0, 300)}`));
        page.on('requestfailed', (request) => console.warn(`[${role}/${scheme}] failed ${request.method()} ${request.url()} ${request.failure()?.errorText}`));
        page.on('response', (response) => console.warn(`[${role}/${scheme}] ${response.status()} ${response.request().method()} ${response.url().slice(0, 120)}`));
      }
      await signIn(page, base, role);
      for (const [name, route] of screens) {
        await open(page, route);
        await page.evaluate(() => document.fonts.ready);
        // On the phone React Native reads `textAlign: left` as the line's start in right-to-left
        // (HeroUI's Text relies on it); the web takes it literally, so the preview does what the phone does.
        await page.evaluate(() => {
          for (const element of document.querySelectorAll('body *')) {
            if (element.tagName !== 'INPUT' && element.tagName !== 'TEXTAREA' && getComputedStyle(element).textAlign === 'left') {
              element.style.textAlign = 'right';
            }
          }
        });
        const file = path.join(shots, `${name}-${scheme}.png`);
        await page.screenshot({ path: file });
        saved.push(path.relative(appRoot, file));
      }
      await context.close();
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
