const { open, shot, signIn, go, text, BASE } = require('./lib.cjs');
const { execSync } = require('child_process');
const sql = (q) => execSync(`mysql -uroot sp_central -N -e "${q}"`).toString().trim();
(async () => {
  const { browser, page, logs } = await open('se');
  await signIn(page, 'reader1');
  await go(page, 'readings/box/1'); await page.waitForSelector('input'); await page.locator('input').first().fill('155');
  await page.getByRole('button', { name: /حفظ القراءات الجاهزة/ }).click(); await page.waitForTimeout(700);
  sql("update tenants set status='suspended' where id='ma'");
  console.log('api while suspended:', execSync(`curl -s -w ' [%{http_code}]' -H 'X-App-Build: 100' -H 'X-App-Platform: android' -H 'Accept: application/json' http://ma.localhost:8000/api/v2/brand | tail -c 60`).toString());
  await go(page, 'readings/queue'); await page.waitForTimeout(500);
  await page.getByRole('button', { name: /إرسال المحدد/ }).click(); await page.getByRole('button', { name: 'تأكيد الإرسال' }).click(); await page.waitForTimeout(2200);
  console.log('SUSPENDED send:', page.url().replace(BASE, ''), (await text(page, 420)));
  await shot(page, 'suspended-send-se');
  await page.goto(BASE + '/app/', { waitUntil: 'networkidle' }).catch(() => {}); await page.waitForTimeout(2000);
  console.log('SUSPENDED reload:', page.url().replace(BASE, ''), (await text(page, 300)));
  sql("update tenants set status='active' where id='ma'");
  await browser.close();
})();
