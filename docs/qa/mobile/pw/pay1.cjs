const { open, shot, signIn, go, text } = require('./lib.cjs');
(async () => {
  const { browser, page, logs } = await open('se');
  await signIn(page, 'collector1');
  await go(page, 'collections/5/pay'); await page.waitForTimeout(800);
  console.log(await text(page, 400));
  console.log(await page.evaluate(() => [...document.querySelectorAll('input,button,[role=button],[role=tab],[role=radio]')].map(e => (e.getAttribute('aria-label') || e.placeholder || e.innerText || e.tagName).slice(0, 22)).join(' | ')));
  await shot(page, 'collector-pay-se');
  await browser.close();
})();
