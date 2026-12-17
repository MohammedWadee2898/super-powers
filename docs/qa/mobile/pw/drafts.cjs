const { open, shot, signIn, go, text, BASE } = require('./lib.cjs');
(async () => {
  const { browser, page } = await open('se');
  await signIn(page, 'reader1');
  await go(page, 'readings/box/1'); await page.waitForSelector('input');
  await page.locator('input').first().fill('177'); await page.waitForTimeout(1500);
  // leave via back
  await page.getByRole('button', { name: 'رجوع' }).first().click(); await page.waitForTimeout(800);
  console.log('after back:', page.url().replace(BASE, ''), (await text(page, 120)));
  await go(page, 'readings/box/1'); await page.waitForSelector('input');
  console.log('draft after back+return:', JSON.stringify(await page.locator('input').first().inputValue()));
  await page.locator('input').first().fill('178'); await page.waitForTimeout(1500);
  await page.reload({ waitUntil: 'networkidle' }); await page.waitForTimeout(1500);
  await go(page, 'readings/box/1'); await page.waitForSelector('input');
  console.log('draft after RELOAD+return:', JSON.stringify(await page.locator('input').first().inputValue()));
  await browser.close();
})();
