const { open, shot, signIn, go, text } = require('./lib.cjs');
(async () => {
  const { browser, page, logs } = await open('se');
  await signIn(page, 'reader1');
  await go(page, 'readings');
  console.log(await text(page, 500));
  await shot(page, 'reader-readings-se');
  await go(page, 'readings/box/1');
  console.log(await text(page, 700));
  await shot(page, 'reader-box-se');
  console.log(await page.evaluate(() => [...document.querySelectorAll('input,button,[role=button]')].slice(0, 40).map(e => (e.getAttribute('aria-label') || e.placeholder || e.innerText || e.tagName).slice(0, 25)).join(' | ')));
  console.log(logs.join('\n').slice(0, 400));
  await browser.close();
})();
