const { open, shot, text, BASE } = require('./lib.cjs');
(async () => {
  const { browser, ctx, page } = await open('galaxy');
  const cdp = await ctx.newCDPSession(page); await cdp.send('Network.enable');
  await cdp.send('Network.emulateNetworkConditions', { offline: false, downloadThroughput: 1.6e6 / 8, uploadThroughput: 0.75e6 / 8, latency: 150 });
  const reqs = []; const t0 = Date.now();
  page.on('requestfinished', (r) => reqs.push(`${Date.now() - t0}ms ${r.method()} ${new URL(r.url()).pathname.slice(0, 60)}`));
  page.on('requestfailed', (r) => reqs.push(`${Date.now() - t0}ms FAIL ${r.url().slice(-50)}`));
  await page.goto(BASE + '/app/login', { waitUntil: 'load', timeout: 120000 }); await page.waitForSelector('input');
  console.log('login interactive', Date.now() - t0);
  await page.fill('input >> nth=0', 'collector1'); await page.fill('input >> nth=1', 'Demo#Pass123');
  const t1 = Date.now(); await page.getByRole('button', { name: 'دخول', exact: true }).click();
  for (let i = 0; i < 40; i++) { await page.waitForTimeout(3000); const tx = await text(page, 80); if (tx.includes('أهلًا')) { console.log('home after', Date.now() - t1); break; } if (i === 39) console.log('no home after 120s:', page.url().replace(BASE, ''), tx); }
  console.log(reqs.slice(-10).join('\n'));
  await browser.close();
})();
