const { open, shot, text, BASE } = require('./lib.cjs');
(async () => {
  const { browser, page, logs } = await open('se');
  await page.goto(BASE + '/app/login', { waitUntil: 'networkidle' });
  await page.fill('input >> nth=0', 'tempcol'); await page.fill('input >> nth=1', 'Temp#Pass123');
  await page.getByRole('button', { name: 'دخول', exact: true }).click(); await page.waitForTimeout(2000);
  console.log('1 after login:', page.url().replace(BASE, ''), await text(page, 300));
  await shot(page, 'first-login-se');
  const inputs = await page.locator('input:visible').count(); console.log('inputs', inputs);
  const tryPw = async (a, b, label) => { await page.locator('input:visible').nth(0).fill(a); await page.locator('input:visible').nth(1).fill(b); await page.getByRole('button', { name: /حفظ ومتابعة/ }).last().click(); await page.waitForTimeout(1500); console.log(label, '->', page.url().replace(BASE, ''), (await text(page, 330)).slice(0, 330)); };
  await tryPw('123', '123', '2 weak');
  await tryPw('Temp#Pass123', 'Temp#Pass123', '3 same as temporary');
  await tryPw('Fresh#Pass9876', 'Different#1', '3b mismatch'); await tryPw('Fresh#Pass9876', 'Fresh#Pass9876', '4 good');
  await browser.close();
})();
