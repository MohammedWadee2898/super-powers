// For each role: sign in, visit every route, record text length, errors, horizontal overflow, screenshot of key screens.
const { open, shot, BASE } = require('./common.cjs');
const roles = { collector: 'collector1', reader: 'reader1', manager: 'manager1' };
const routes = ['home','readings','readings/queue','readings/weekly','readings/distribution','readings/approval','readings/submissions','collections','collections/today','collections/browse','collections/summary','collections/1','collections/1/pay','collections/1/split','collections/1/adjust','collections/1/history','collections/1/statement','collections/1/messages','collections/1/phone','messages','cash-box','cash-boxes/branch','disconnections','manage/dashboard','manage/ledger','manage/receivables','manage/report','manage/branches','manage/transaction-audit','manage/latest-payments','notifications','more','account','segments','subscribers/new','subscribers/1/edit'];
(async () => {
  const size = process.argv[2] || 'galaxy';
  const out = [];
  for (const [role, user] of Object.entries(roles)) {
    const { browser, page, logs } = await open(size);
    await page.goto(BASE + '/app/login', { waitUntil: 'networkidle' });
    await page.fill('input >> nth=0', user); await page.fill('input >> nth=1', 'Demo#Pass123');
    await page.getByRole('button', { name: 'دخول', exact: true }).click(); await page.waitForTimeout(2500);
    await shot(page, `${role}-home-${size}`);
    for (const r of routes) {
      const before = logs.length;
      try {
        await page.evaluate((u) => { history.pushState({}, '', u); dispatchEvent(new PopStateEvent('popstate')); }, `/app/${r}`); await page.waitForLoadState('networkidle');
        await page.waitForTimeout(900);
      } catch (e) { out.push({ role, r, err: 'nav: ' + String(e).slice(0, 80) }); continue; }
      const info = await page.evaluate(() => ({ url: location.pathname, w: document.documentElement.scrollWidth, cw: document.documentElement.clientWidth, text: document.body.innerText.replace(/\s+/g, ' ').slice(0, 110) }));
      out.push({ role, r, url: info.url.replace('/app', ''), overflow: info.w > info.cw ? `${info.w}>${info.cw}` : '', errs: logs.slice(before).join(' || ').slice(0, 200), text: info.text });
    }
    await browser.close();
  }
  require('fs').writeFileSync(`/tmp/claude-0/s/675363940441/scratchpad/tour-${size}.json`, JSON.stringify(out, null, 1));
  const odd = out.filter(o => o.overflow || o.err || o.errs || o.url === '/login' || o.url === '/home' && !/home/.test(o.r)); console.log('visited', out.length, 'odd', odd.length); for (const o of odd.slice(0, 40)) console.log(o.role, o.r, '->', o.url || '', o.overflow || '', (o.err || o.errs || '').slice(0, 120), '|', (o.text || '').slice(0, 50));
})();
