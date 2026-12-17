const { open, shot, signIn, go, text } = require('./lib.cjs');
(async () => {
  const { browser, ctx, page, logs } = await open('se');
  await signIn(page, 'reader1');
  await go(page, 'readings/box/1');
  await page.locator('input').first().fill('121'); await page.getByRole('button', { name: 'التالي' }).click(); await page.waitForTimeout(500);
  await page.getByRole('button', { name: /حفظ القراءات الجاهزة/ }).click(); await page.waitForTimeout(800);
  console.log('saved', await text(page, 100));
  await go(page, 'readings/queue');
  console.log('QUEUE', await text(page, 700));
  await shot(page, 'reader-queue-se');
  console.log(await page.evaluate(() => [...document.querySelectorAll('input,button,[role=button],[role=checkbox]')].map(e => (e.getAttribute('aria-label') || e.innerText || e.tagName).slice(0, 30)).join(' | ')));
  await browser.close();
})();
