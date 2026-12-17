const { open, signIn, go, text } = require('./lib.cjs');
(async () => {
  const { browser, page } = await open('se');
  await signIn(page, 'collector1'); await go(page, 'collections/browse'); await page.waitForTimeout(1500);
  const btn = page.getByRole('button', { name: /عرض/ }).last(); console.log('last button:', await btn.innerText());
  let clicks = 0; const t = Date.now();
  while (clicks < 60) { const b = page.getByRole('button', { name: /عرض (المزيد|التالي)|المزيد/ }); if (!(await b.count())) break; await b.last().click(); clicks++; await page.waitForTimeout(150); }
  console.log('clicks to exhaust list:', clicks, 'in', Date.now() - t, 'ms; rows in DOM:', await page.evaluate(() => document.querySelectorAll('[role=button]').length));
  await browser.close();
})();
