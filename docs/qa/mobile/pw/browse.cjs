const { open, signIn, go, text } = require('./lib.cjs');
(async () => {
  const { browser, page } = await open('se');
  await signIn(page, 'collector1'); await go(page, 'collections/browse'); await page.waitForTimeout(1500);
  const seen = new Set(); let dup = 0;
  for (let i = 0; i < 60; i++) {
    const names = await page.evaluate(() => [...document.querySelectorAll('[role=button],a,div')].map(e => e.innerText).filter(t => /^مشترك \d+\n/.test(t) || /^مشترك \d+$/.test(t)).map(t => t.split('\n')[0]));
    for (const n of names) seen.add(n);
    const more = await page.evaluate(() => { const sc = [...document.querySelectorAll('div')].filter((d) => d.scrollHeight > d.clientHeight + 100 && /auto|scroll/.test(getComputedStyle(d).overflowY))[0]; if (!sc) return false; const before = sc.scrollTop; sc.scrollTop = sc.scrollHeight; return true; });
    await page.waitForTimeout(350);
    if (!more) break;
  }
  console.log('unique subscribers seen while scrolling', seen.size, '(of 1060; virtualised list shows only rendered rows)');
  console.log('footer text:', (await text(page, 3000)).slice(-160));
  await browser.close();
})();
