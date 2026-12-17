const { open, text, shot, BASE } = require('./lib.cjs');
(async () => {
  const { browser, ctx, page, logs } = await open('galaxy');
  const cdp = await ctx.newCDPSession(page); await cdp.send('Network.enable');
  await cdp.send('Network.emulateNetworkConditions', { offline: false, downloadThroughput: 1.6e6 / 8, uploadThroughput: 0.75e6 / 8, latency: 150 });
  const pending = new Map(); const t0 = Date.now();
  page.on('request', (r) => pending.set(r, Date.now() - t0)); page.on('requestfinished', (r) => pending.delete(r)); page.on('requestfailed', (r) => pending.delete(r));
  await page.goto(BASE + '/app/login', { waitUntil: 'load' }); await page.waitForSelector('input');
  await page.fill('input >> nth=0', 'collector1'); await page.fill('input >> nth=1', 'Demo#Pass123');
  await page.getByRole('button', { name: 'دخول', exact: true }).click();
  await page.waitForTimeout(6000); console.log('1st tap result:', (await text(page, 400)).slice(-120)); await shot(page, 'slow-login-race-galaxy'); await page.getByRole('button', { name: 'دخول', exact: true }).click(); await page.waitForTimeout(8000);
  console.log('url', page.url().replace(BASE, ''), 'text:', await text(page, 90));
  for (const [r, t] of pending) console.log('PENDING since', t, 'ms:', r.method(), r.url().slice(-90));
  console.log(logs.slice(-5).join('\n'));
  await browser.close();
})();
