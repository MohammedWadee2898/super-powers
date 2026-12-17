// Collector payment: double-tap on confirm, lost response + reload + resend, 423, 422, offline.
const { open, shot, signIn, go, text, BASE } = require('./lib.cjs');
const { execSync } = require('child_process');
const db = (q) => execSync(`mysql -uroot tenantma -N -e "${q}"`).toString().trim();
const txs = (sub) => db(`select count(*),ifnull(sum(-amount),0) from subscription_transactions where subscription_id=${sub} and type='payment'`);
async function prep(page, sub, digits) {
  await go(page, `collections/${sub}/pay`); await page.waitForTimeout(700);
  await page.getByText('نقد', { exact: true }).first().click();
  for (const d of digits) await page.getByLabel(d, { exact: true }).first().click();
  await page.getByText('استلمت المبلغ', { exact: false }).first().click(); await page.waitForTimeout(200);
}
const reg = (page) => page.getByRole('button', { name: 'تسجيل الدفعة' });
(async () => {
  const { browser, ctx, page, logs } = await open('se');
  await signIn(page, 'collector1');
  // S2 response lost, then reload the page (app "closed"), reopen payment screen, resend
  await prep(page, 12, '30');
  await page.route('**/api/v2/subscriptions/12/payments', async (route) => { await route.fetch(); await route.abort('connectionreset'); });
  await reg(page).click(); await page.waitForTimeout(1500);
  console.log('S2 after lost response:', (await text(page, 260)), '| server:', txs(12));
  await shot(page, 'collector-pay-uncertain-se');
  await page.unroute('**/api/v2/subscriptions/12/payments');
  await page.reload({ waitUntil: 'networkidle' }); await page.waitForTimeout(1500);
  console.log('S2 pending_money visible on home:', (await text(page, 400)).includes('دفع') ? await text(page, 300) : 'no mention');
  await go(page, 'collections/12/pay'); await page.waitForTimeout(1200);
  console.log('S2 pay screen after reload:', await text(page, 330));
  await shot(page, 'collector-pay-resume-se');
  await page.getByRole('button', { name: 'أعد الإرسال بنفس البيانات' }).click(); await page.waitForTimeout(1800);
  console.log('S2 after resend, server rows:', txs(12), '|', await text(page, 140));
  console.log('buttons:', await page.evaluate(() => [...document.querySelectorAll('button,[role=button]')].map(e => e.innerText.slice(0, 28)).filter(Boolean).join(' | ')));
  for (const [label, status, body] of [['423 read-only', 423, { message: 'الشركة في فترة السماح: القراءة فقط.', code: 'tenant_read_only' }], ['422', 422, { message: 'المبلغ غير صالح.', code: 'validation_failed', errors: { amount: ['المبلغ غير صالح.'] } }], ['401', 401, { message: 'انتهت الجلسة.', code: 'unauthenticated' }], ['429', 429, { message: 'كثير.', code: 'rate_limited' }], ['409 conflict', 409, { message: 'بيانات مختلفة', code: 'operation_conflict' }], ['500', 500, { message: 'خطأ', code: 'server_error' }]]) {
    const sub = 20;
    await page.goto(BASE + '/app/', { waitUntil: 'networkidle' }); await page.waitForTimeout(1200);
    await prep(page, sub, '5');
    await page.route('**/api/v2/subscriptions/20/payments', (route) => route.fulfill({ status, contentType: 'application/json', body: JSON.stringify(body) }));
    await reg(page).click(); await page.waitForTimeout(1500);
    const t = await text(page, 400);
    console.log('MOCK', label, '=>', t.replace(/^.*?تسجيل دفعة/, '').slice(0, 190), '| buttons:', await page.evaluate(() => [...document.querySelectorAll('button')].map(e => e.innerText).filter(x => x.length > 3).slice(0, 6).join('/')), '| url', page.url().replace(BASE, ''));
    await page.unroute('**/api/v2/subscriptions/20/payments');
    // clear any kept money so the next scenario starts clean
    const dismiss = page.getByRole('button', { name: 'تجاهل الدفعة' }); if (await dismiss.count()) await dismiss.click().catch(() => {});
  }
  console.log('server rows sub 20 (must be 0):', txs(20));
  await browser.close();
})();
