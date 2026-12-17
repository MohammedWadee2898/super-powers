import { start, shot, T } from './lib.mjs';
import fs from 'fs';
const { browser, ctx, page, errors } = await start({ storageState: 'admin-state.json', viewport: { width: 1440, height: 1000 }, acceptDownloads: true });
fs.mkdirSync('../dl', { recursive: true });
await page.goto(T + '/reports', { waitUntil: 'networkidle' });
const tabs = ['نظرة عامة', 'التحصيل', 'الصناديق والأموال', 'الديون', 'كشوفات حسابات المشتركين', 'سجل الحركات'];
for (const [i, tname] of tabs.entries()) {
  errors.length = 0;
  await page.getByRole('button', { name: tname, exact: true }).first().click();
  await page.waitForLoadState('networkidle'); await page.waitForTimeout(900);
  const info = await page.evaluate(() => { const t = document.body.innerText; return { undef: /undefined|NaN|\[object/.test(t), n: t.length, hs: document.documentElement.scrollWidth > innerWidth + 2 }; });
  await page.screenshot({ path: `/home/user/super-powers/docs/qa/lifecycle/58-report-${i + 1}.jpg`, type: 'jpeg', quality: 45, fullPage: true });
  let xl = 'n/a';
  try {
    await page.getByRole('button', { name: 'Excel' }).first().click(); await page.waitForTimeout(1200);
    const [d] = await Promise.all([page.waitForEvent('download', { timeout: 20000 }), page.getByRole('button', { name: /تنزيل ملف Excel/ }).click()]);
    const f = `../dl/report-${i + 1}.xlsx`; await d.saveAs(f); xl = fs.statSync(f).size + 'B';
    await page.waitForTimeout(800); await page.keyboard.press('Escape');
  } catch (e) { xl = 'FAIL ' + e.message.slice(0, 60); await page.keyboard.press('Escape'); }
  let pr = 'n/a';
  try {
    const [pop] = await Promise.all([ctx.waitForEvent('page', { timeout: 8000 }), page.getByRole('button', { name: 'طباعة' }).first().click()]);
    await pop.waitForLoadState('networkidle'); await pop.waitForTimeout(800);
    pr = 'popup ' + pop.url().replace(T, '').slice(0, 60);
    await pop.pdf({ path: `../dl/report-${i + 1}-print.pdf`, format: 'A4' }).catch(e => pr += ' pdf-fail');
    await pop.close();
  } catch (e) { pr = 'no popup (' + (await page.evaluate(() => document.querySelectorAll('[role=dialog]').length)) + ' dialogs)'; await page.keyboard.press('Escape'); }
  console.log(tname, JSON.stringify(info), 'excel:', xl, '| print:', pr, errors.slice(0, 2));
}
await browser.close();
