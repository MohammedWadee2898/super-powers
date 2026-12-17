// Shared helpers for the Playwright runs (demo data only).
const { chromium } = require('playwright');
const path = require('path');
const SHOTS = path.resolve(__dirname, '..');
const BASE = process.env.QA_BASE || 'http://ma.localhost:8000';
const SIZES = { se: { width: 375, height: 667 }, galaxy: { width: 360, height: 780 }, large: { width: 430, height: 932 } };
async function open(size = 'se', opts = {}) {
  const browser = await chromium.launch();
  const ctx = await browser.newContext({ viewport: SIZES[size], deviceScaleFactor: 1, isMobile: true, hasTouch: true, locale: 'ar', ...opts });
  const page = await ctx.newPage();
  const logs = [];
  page.on('console', (m) => { if (['error', 'warning'].includes(m.type())) logs.push(`${m.type()}: ${m.text().slice(0, 200)}`); });
  page.on('response', (r) => { if (r.status() >= 400) logs.push(`http ${r.status()} ${r.request().method()} ${new URL(r.url()).pathname}`); });
  page.on('pageerror', (e) => logs.push('pageerror: ' + String(e).slice(0, 200)));
  return { browser, ctx, page, logs };
}
const shot = (page, name) => page.screenshot({ path: path.join(SHOTS, name + '.jpg'), type: 'jpeg', quality: 55 });
module.exports = { open, shot, BASE, SIZES };
