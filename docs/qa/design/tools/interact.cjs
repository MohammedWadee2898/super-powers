// Interaction audit: dialogs, validation, error pages, keyboard order, palette, prints. Env: OUT, TX (a payment tx id)
const { chromium } = require('playwright'); const fs = require('node:fs');
const BASE = 'http://127.0.0.1:8137', OUT = process.env.OUT, TX = process.env.TX ?? '1';
const log = []; const note = (k, v) => { log.push({ k, v }); console.log(k, JSON.stringify(v).slice(0, 300)); };
(async () => {
  const b = await chromium.launch({ headless: true, executablePath: '/opt/pw-browsers/chromium-1243/chrome-linux64/chrome' });
  const mk = async (w, theme, user = 'owner', pass = 'Strong-Pass-2026') => {
    const c = await b.newContext({ viewport: { width: w, height: w === 390 ? 844 : 900 }, locale: 'ar', reducedMotion: 'reduce', hasTouch: w === 390, isMobile: w === 390 });
    await c.addInitScript((m) => { try { localStorage.setItem('theme', m); } catch {} }, theme);
    const p = await c.newPage();
    if (user) { await p.goto(BASE + '/login'); await p.locator('#username').fill(user); await p.locator('#password').fill(pass); await p.getByRole('button', { name: 'تسجيل الدخول', exact: true }).click(); await p.waitForURL((u) => !/\/login$/.test(u.pathname), { timeout: 15000 }).catch(() => {}); }
    return { c, p };
  };
  const shot = (p, n) => p.screenshot({ path: `${OUT}/ix-${n}.jpg`, type: 'jpeg', quality: 62 }).catch(() => {});
  const step = async (name, fn) => { try { await fn(); } catch (e) { note('FAIL ' + name, e.message.split('\n')[0]); } };
  for (const [w, theme] of [[1440, 'light'], [390, 'light'], [1440, 'dark'], [390, 'dark']]) {
    const { c, p } = await mk(w, theme); const t = `${w}-${theme}`;
    await step('statement-dialog ' + t, async () => {
      await p.goto(BASE + '/subscriptions'); await p.waitForLoadState('networkidle');
      await p.locator('.data-table tbody > tr[data-clickable]').first().locator('.row-identity-text > button').click();
      await p.getByRole('dialog', { name: /^كشف حساب/ }).waitFor({ timeout: 10000 }); await p.waitForLoadState('networkidle'); await p.waitForTimeout(400);
      await shot(p, `statement-dialog-${t}`);
      const body = await p.locator('body').innerText();
      note('statement-dialog NaN ' + t, { nan: /NaN/.test(body), banner: await p.locator('[data-testid=subscription-banner]').count() });
      const dock = await p.evaluate(() => { const bs = [...document.querySelectorAll('[role=dialog] button')].filter((e) => /تسجيل دفعة|تحميل|مقسمة/.test(e.textContent)); return bs.map((e) => { const r = e.getBoundingClientRect(); return `${e.textContent.trim().slice(0, 14)}|${Math.round(r.left)}..${Math.round(r.right)}|h${Math.round(r.height)}`; }); });
      note('statement dock ' + t, dock);
      await p.getByRole('button', { name: /^تسجيل دفعة/ }).first().click(); await p.waitForTimeout(700); await shot(p, `payment-dialog-${t}`);
      const dlgs = await p.getByRole('dialog').count(); note('payment dialogs ' + t, dlgs);
      const submit = p.getByRole('dialog').last().getByRole('button', { name: /^(تسجيل|حفظ|تأكيد)/ }).last(); await submit.click({ timeout: 4000 }).catch(() => {}); await p.waitForTimeout(500); await shot(p, `payment-dialog-errors-${t}`);
    });
    await step('new-sub-validation ' + t, async () => { await p.goto(BASE + '/subscriptions/create'); await p.waitForLoadState('networkidle'); await p.getByRole('button', { name: /^(حفظ|إنشاء|إضافة)/ }).last().click(); await p.waitForTimeout(800); await shot(p, `subscriber-create-errors-${t}`); });
    await step('palette ' + t, async () => { await p.goto(BASE + '/dashboard'); await p.waitForLoadState('networkidle'); await p.keyboard.press('Control+k'); await p.waitForTimeout(500); await shot(p, `palette-${t}`); await p.keyboard.press('Escape'); });
    await step('quick-add+branch ' + t, async () => { await p.getByRole('button', { name: 'إضافة سريعة' }).click(); await p.waitForTimeout(400); await shot(p, `quick-add-${t}`); await p.keyboard.press('Escape'); await p.getByRole('button', { name: 'تغيير فرع العمل' }).click(); await p.waitForTimeout(400); await shot(p, `branch-chip-${t}`); await p.keyboard.press('Escape'); });
    await step('nav ' + t, async () => { if (w === 390) { await p.getByRole('button', { name: /القائمة|فتح|قائمة/ }).first().click(); await p.waitForTimeout(500); await shot(p, `nav-drawer-${t}`); } else { await p.getByText('المالية والتحصيل').first().click(); await p.waitForTimeout(400); await shot(p, `nav-open-${t}`); } });
    await step('404 ' + t, async () => { await p.goto(BASE + '/no-such-page'); await shot(p, `404-${t}`); });
    if (w === 1440 && theme === 'light') {
      await step('keyboard', async () => {
        await p.goto(BASE + '/subscriptions'); await p.waitForLoadState('networkidle'); const seq = [];
        for (let i = 0; i < 40; i++) { await p.keyboard.press('Tab'); seq.push(await p.evaluate(() => { const e = document.activeElement; if (!e || e === document.body) return 'BODY'; const s = getComputedStyle(e); const r = e.getBoundingClientRect(); const ring = (s.outlineStyle !== 'none' && parseFloat(s.outlineWidth) > 0) || /rgb/.test(s.boxShadow.replace(/rgba?\(0, 0, 0, 0\)/g, '')); return `${e.tagName.toLowerCase()}|${(e.getAttribute('aria-label') || e.textContent || e.placeholder || '').trim().slice(0, 22)}|x${Math.round(r.left)}y${Math.round(r.top)}|ring:${ring}`; })); }
        note('tab-order subscriptions', seq);
      });
      await step('print views', async () => {
        for (const [name, url] of [['statement', '/subscriptions/1/statement'], ['statement-print', '/subscriptions/statement-print'], ['receipt', `/subscriptions/2/payments/${TX}/receipt`], ['meter-boxes-print', '/meter-boxes/subscriptions-print'], ['reading-print', '/reading-cycles/print'], ['reports', '/reports'], ['ledger', '/ledger']]) {
          await p.goto(BASE + url); await p.waitForLoadState('networkidle'); await p.emulateMedia({ media: 'print' }); await p.waitForTimeout(400);
          await p.pdf({ path: `${OUT}/print-${name}-a4.pdf`, format: 'A4', printBackground: true });
          if (name === 'receipt') await p.pdf({ path: `${OUT}/print-${name}-80mm.pdf`, width: '80mm', printBackground: true });
          await p.emulateMedia({ media: 'screen' });
        }
      });
    }
    await c.close();
  }
  // failure states
  { const { c, p } = await mk(1440, 'light', null); await step('wrong password', async () => { await p.goto(BASE + '/login'); await p.locator('#username').fill('owner'); await p.locator('#password').fill('wrong-pass'); await p.getByRole('button', { name: 'تسجيل الدخول', exact: true }).click(); await p.waitForTimeout(1200); await shot(p, 'login-error-1440-light'); const t = await p.locator('body').innerText(); note('login error text', t.slice(0, 300)); }); await c.close(); }
  { const { c, p } = await mk(1440, 'light', 'collector1', 'password'); await step('collector 403', async () => { note('collector url', p.url()); for (const u of ['/users', '/settings/permissions', '/reports']) { const r = await p.goto(BASE + u); note('collector ' + u, r.status()); await shot(p, 'forbidden' + u.replaceAll('/', '-') + '-1440-light'); } await shot(p, 'collector-home-1440-light'); }); await c.close(); }
  fs.writeFileSync(`${OUT}/../interact.json`, JSON.stringify(log, null, 1));
  await b.close();
})();
