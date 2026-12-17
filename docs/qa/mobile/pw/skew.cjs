const { open, signIn, go, text, BASE } = require('./lib.cjs');
const days = Number(process.argv[2]);
(async () => {
  const { browser, ctx, page } = await open('se');
  await page.clock.install({ time: new Date(Date.now() + days * 86400e3) });
  await signIn(page, 'reader1');
  await page.clock.resume();
  await go(page, 'readings'); await page.waitForTimeout(1500);
  console.log(`skew ${days}d: readings screen:`, (await text(page, 200)));
  await go(page, 'readings/box/1'); await page.waitForTimeout(1500);
  const hasInput = await page.locator('input').count();
  console.log('  entry input present:', hasInput, '| notice:', (await text(page, 160)));
  if (hasInput) {
    await page.locator('input').first().fill('160'); await page.getByRole('button', { name: /حفظ القراءات الجاهزة/ }).click(); await page.waitForTimeout(600);
    await go(page, 'readings/queue');
    let body = null; await page.route('**/api/v2/reading-assignments/sync', async (r) => { body = r.request().postData(); await r.abort('failed'); });
    await page.getByRole('button', { name: /إرسال المحدد/ }).click(); await page.getByRole('button', { name: 'تأكيد الإرسال' }).click(); await page.waitForTimeout(1500);
    console.log('  device now:', await page.evaluate(() => new Date().toISOString()), '| captured_at sent:', body && JSON.parse(body).readings[0].captured_at);
  }
  await browser.close();
})();
