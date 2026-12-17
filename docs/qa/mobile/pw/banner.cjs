const { open, shot, signIn, go, text, BASE } = require('./lib.cjs');
const { execSync } = require('child_process');
const sql = (q) => execSync(`mysql -uroot sp_central -e "${q}"`);
const phase = process.argv[2] || 'soon';
(async () => {
  const { browser, page, logs } = await open('se');
  await signIn(page, 'admin', process.env.QA_ADMIN_PASSWORD);
  console.log(phase, 'home:', await text(page, 380));
  await shot(page, `banner-${phase}-se`);
  if (phase === 'grace') {
    await go(page, 'collections/30/pay'); await page.waitForTimeout(800);
    await page.getByText('نقد', { exact: true }).first().click(); await page.getByLabel('5', { exact: true }).first().click();
    await page.getByText('استلمت المبلغ', { exact: false }).first().click(); await page.getByRole('button', { name: 'تسجيل الدفعة' }).click(); await page.waitForTimeout(1500);
    console.log('grace pay attempt:', (await text(page, 330)).slice(0, 330));
  }
  console.log(logs.filter(l => !l.includes('Failed to load')).slice(-3).join(' ; '));
  await browser.close();
})();
