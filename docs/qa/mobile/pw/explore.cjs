const { open, shot, BASE } = require('./common.cjs');
(async () => {
  const { browser, page, logs } = await open('se');
  const t0 = Date.now();
  await page.goto(BASE + '/app/', { waitUntil: 'networkidle' });
  console.log('load ms', Date.now() - t0, page.url());
  await page.waitForTimeout(1500);
  console.log((await page.innerText('body')).slice(0, 400));
  console.log(await page.evaluate(() => [...document.querySelectorAll('input,button,[role=button]')].map(e => (e.tagName + ':' + (e.getAttribute('aria-label') || e.placeholder || e.innerText || '')).slice(0, 40)).join(' | ')));
  await shot(page, 'login-se');
  console.log(logs.join('\n'));
  await browser.close();
})();
