import { createRequire } from 'module';
const require = createRequire('/home/user/super-powers/');
const { chromium } = require('playwright');
import fs from 'fs';
export const OUT = '/home/user/super-powers/docs/qa/lifecycle';
fs.mkdirSync(OUT, { recursive: true });
export async function start(opts = {}) {
  const browser = await chromium.launch({ executablePath: '/opt/pw-browsers/chromium' });
  const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 }, locale: 'ar', ...opts });
  const page = await ctx.newPage();
  const errors = [];
  page.on('pageerror', e => errors.push('pageerror: ' + e.message.slice(0, 200)));
  page.on('console', m => { if (m.type() === 'error') errors.push('console: ' + m.text().slice(0, 200)); });
  page.on('response', r => { if (r.status() >= 500) errors.push('HTTP ' + r.status() + ' ' + r.url().slice(0, 150)); });
  return { browser, ctx, page, errors };
}
export async function shot(page, name, { mobile = true, full = false } = {}) {
  await page.waitForTimeout(500);
  await page.screenshot({ path: `${OUT}/${name}-1440.jpg`, type: 'jpeg', quality: 55, fullPage: full });
  if (mobile) {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.waitForTimeout(500);
    const hs = await page.evaluate(() => document.documentElement.scrollWidth > window.innerWidth + 2);
    await page.screenshot({ path: `${OUT}/${name}-390.jpg`, type: 'jpeg', quality: 55, fullPage: full });
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.waitForTimeout(300);
    if (hs) console.log('!! HORIZONTAL SCROLL at 390px on', name);
  }
}
export const sleep = ms => new Promise(r => setTimeout(r, ms));
export async function pick(page, id, text) {
  await page.locator('#' + id).click();
  await page.waitForTimeout(300);
  let opt = page.locator('[role=option]').filter({ hasText: text }).first();
  if (!(await opt.count())) opt = page.getByText(text, { exact: true }).last();
  if (!(await opt.count())) opt = page.getByText(text).last();
  await opt.click();
  await page.waitForTimeout(200);
}
export async function options(page, id) {
  await page.locator('#' + id).click();
  await page.waitForTimeout(300);
  const o = await page.locator('[role=option]').allInnerTexts();
  await page.keyboard.press('Escape');
  return o;
}
export const T = 'http://alnoor.localhost:8000';
export async function save(page) {
  await page.getByRole('button', { name: 'حفظ' }).first().click();
  await page.waitForTimeout(500);
  const yes = page.getByRole('button', { name: /نعم/ });
  if (await yes.count()) await yes.first().click();
  await page.waitForLoadState('networkidle');
  await page.waitForTimeout(700);
}
