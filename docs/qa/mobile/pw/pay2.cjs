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
  // S1 rapid double/triple tap on the register key
  await prep(page, 11, '25');
  await reg(page).dblclick({ delay: 0 }); await reg(page).click({ timeout: 300 }).catch(() => {}); await page.waitForTimeout(1500);
  console.log('S1 triple-tap, server rows (count,sum):', txs(11), '| screen:', (await text(page, 160)));
  await page.goto(BASE + '/app/', { waitUntil: 'networkidle' }); await page.waitForTimeout(1500);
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
  console.log('buttons:', await page.evaluate(() => [...document.querySelectorAll('button,[role=button]')].map(e => e.innerText.slice(0, 28)).filter(Boolean).join(' | ')));
  await browser.close();
})();
