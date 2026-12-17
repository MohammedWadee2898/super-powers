import { start, T } from './lib.mjs';
import fs from 'fs';
const routes = JSON.parse(fs.readFileSync('../get_routes.json'));
const extra = ['/subscriptions/1/statement', '/subscriptions/2/edit', '/meter-boxes/1/edit', '/reading-cycles/1', '/payments/cash-boxes/2', '/branch-performance/1', '/subscriptions/2/messages', '/disconnection-lists'];
const { browser, ctx, page, errors } = await start({ storageState: 'admin-state.json' });
const res = [];
for (const p of [...routes.filter(r => !/download|\.csv|\.json/.test(r)), ...extra]) {
  errors.length = 0;
  let status = 0;
  const r = await page.goto(T + p, { waitUntil: 'networkidle', timeout: 60000 }).catch(e => null);
  status = r ? r.status() : -1;
  await page.waitForTimeout(400);
  const info = await page.evaluate(() => {
    const t = document.body.innerText;
    return { url: location.pathname, title: document.title, undef: /\bundefined\b|\bNaN\b|\[object/.test(t), hs210: document.documentElement.scrollWidth > innerWidth + 2, latin: (t.match(/\b[A-Za-z]{4,}\b/g) || []).filter(w => !/^(Excel|Super|Powers|Ctrl|BOX|TRX|ILS|USD|EUR|JOD|CSV|PDF|SMS|API|POST|GET|http|https|admin|URL)$/i.test(w)).slice(0, 6) };
  });
  await page.setViewportSize({ width: 390, height: 844 }); await page.waitForTimeout(300);
  const hs = await page.evaluate(() => document.documentElement.scrollWidth > innerWidth + 2);
  await page.setViewportSize({ width: 1440, height: 900 });
  res.push({ p, status, ...info, hs390: hs, errs: [...new Set(errors)].slice(0, 3) });
}
for (const r of res) console.log(r.status, r.p, r.url !== r.p ? '-> ' + r.url : '', r.undef ? 'UNDEF' : '', r.hs390 ? 'HSCROLL390' : '', r.latin.length ? 'EN:' + r.latin.join(',') : '', r.errs.length ? JSON.stringify(r.errs) : '');
fs.writeFileSync('../crawl_result.json', JSON.stringify(res));
await browser.close();
