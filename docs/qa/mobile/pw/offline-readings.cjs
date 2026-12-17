// Reader: enter readings offline, reload offline, then sync with a lost response (idempotent resend).
const { open, shot, signIn, go, text } = require('./lib.cjs');
const { execSync } = require('child_process');
const db = (q) => execSync(`mysql -uroot tenantma -N -e "${q}"`).toString().trim();
(async () => {
  const { browser, ctx, page, logs } = await open('se');
  await signIn(page, 'reader1');
  await go(page, 'readings/box/1'); await page.waitForTimeout(800);
  await ctx.setOffline(true); await page.waitForTimeout(3500);
  console.log('offline banner after 3.5s:', await text(page, 60));
  for (const v of ['131', '132', '133']) { await page.locator('input').first().fill(v); await page.getByRole('button', { name: 'التالي' }).click(); await page.waitForTimeout(400); }
  await page.getByRole('button', { name: /حفظ القراءات الجاهزة/ }).click(); await page.waitForTimeout(800);
  console.log('A saved offline:', await text(page, 90));
  await shot(page, 'reader-offline-saved-se');
  // B reload while offline
  let reloaded = 'ok';
  try { await page.reload({ waitUntil: 'load', timeout: 15000 }); await page.waitForTimeout(2500); } catch (e) { reloaded = 'FAILED ' + String(e).slice(0, 80); }
  console.log('B reload offline:', reloaded, page.url(), await text(page, 140));
  await shot(page, 'reader-offline-reload-se');
  await ctx.setOffline(false);
  await page.reload({ waitUntil: 'networkidle' }); await page.waitForTimeout(2000);
  console.log('B2 reload online:', page.url(), await text(page, 120));
  await go(page, 'readings/queue');
  console.log('queue after reload:', await text(page, 260));
  // C lost response on first send
  let n = 0;
  await page.route('**/api/v2/reading-assignments/sync', async (route) => {
    n++;
    if (n === 1) { await route.fetch(); await route.abort('connectionreset'); } else { await route.continue(); }
  });
  const sendBtn = page.getByRole('button', { name: /إرسال المحدد/ });
  await sendBtn.click(); await page.getByRole('button', { name: 'تأكيد الإرسال' }).click(); await page.waitForTimeout(2000);
  console.log('C after lost response:', await text(page, 420));
  await shot(page, 'reader-lost-response-se');
  console.log('server rows after 1st send:', db("select subscription_id,current_reading,status from meter_readings where subscription_id in (13,16,19) order by 1"));
  const uncertainBtn = page.getByRole('button', { name: /إرسال المحدد|إعادة/ });
  console.log('buttons:', await page.evaluate(() => [...document.querySelectorAll('button,[role=button]')].map(e => e.innerText.slice(0, 30)).filter(Boolean).join(' | ')));
  await page.waitForTimeout(300);
  const again = page.getByRole('button', { name: /إرسال المحدد/ }); await again.click({ timeout: 4000 }).catch((e) => console.log('2nd click failed', String(e).slice(0, 60))); await page.getByRole('button', { name: 'تأكيد الإرسال' }).click({ timeout: 4000 }).catch(() => {}); await page.waitForTimeout(2500);
  console.log('D after resend:', await text(page, 300));
  console.log('server rows after resend:', db("select subscription_id,current_reading,status from meter_readings where subscription_id in (13,16,19) order by 1"));
  console.log('sync calls', n, '| logs:', logs.filter(l => !l.includes('403')).slice(-4).join(' ; '));
  await browser.close();
})();
