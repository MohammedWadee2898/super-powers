const { open, shot, signIn, go, text } = require('./lib.cjs');
(async () => {
  const { browser, page } = await open('se');
  await signIn(page, 'reader1');
  const t0 = Date.now(); await go(page, 'readings/box/4'); await page.waitForSelector('input', { timeout: 30000 }); console.log('open 200-subscriber box -> input ready', Date.now() - t0, 'ms');
  console.log('DOM nodes', await page.evaluate(() => document.querySelectorAll('*').length), 'scrollHeight', await page.evaluate(() => Math.max(...[...document.querySelectorAll('div')].map(d => d.scrollHeight))));
  // typing latency: type 6 digits one by one, measure time until input value reflects
  const inp = page.locator('input').first(); await inp.click();
  const lat = []; for (const d of '120345') { const s = Date.now(); await page.keyboard.type(d); await page.evaluate(() => new Promise(r => requestAnimationFrame(() => requestAnimationFrame(r)))); lat.push(Date.now() - s); }
  console.log('per-key latency ms', lat.join(','));
  // fill 40 readings via next
  const s = Date.now(); let n = 0; for (let i = 0; i < 40; i++) { const f = page.locator('input').first(); if (!(await f.count())) break; await f.fill(String(120 + i)); const nx = page.getByRole('button', { name: 'التالي' }); if (!(await nx.count())) break; await nx.click(); n++; }
  console.log(`entered ${n} readings in ${Date.now() - s} ms (${Math.round((Date.now() - s) / Math.max(n, 1))} ms each)`);
  const sv = Date.now(); await page.getByRole('button', { name: /حفظ القراءات الجاهزة/ }).click(); await page.waitForFunction(() => document.body.innerText.includes('حُفظت'), null, { timeout: 30000 }); console.log('save', Date.now() - sv, 'ms');
  await shot(page, 'bigbox-se');
  await browser.close();
})();
