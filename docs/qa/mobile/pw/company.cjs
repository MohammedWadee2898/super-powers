const { open, text } = require('./lib.cjs');
(async () => {
  const { browser, page } = await open('se');
  await page.goto('http://localhost:8000/app/', { waitUntil: 'networkidle' }); await page.waitForTimeout(1500);
  console.log('central:', page.url(), (await text(page, 160)));
  for (const code of ['ZZ', 'nope-company', ' MA ']) {
    await page.locator('input:visible').first().fill(code);
    await page.getByRole('button', { name: /متابعة|بحث|التالي|دخول|تأكيد/ }).first().click().catch(() => {}); await page.waitForTimeout(1800);
    console.log(JSON.stringify(code), '->', page.url().replace('http://', ''), (await text(page, 200)));
  }
  await browser.close();
})();
