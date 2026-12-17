const { open, shot, signIn, go, text, BASE } = require('./lib.cjs');
const profiles = { fast: null, slow4g: { download: 1.6e6 / 8, upload: 0.75e6 / 8, latency: 150 }, '3g': { download: 0.4e6 / 8, upload: 0.2e6 / 8, latency: 400 } };
(async () => {
  for (const [name, net] of Object.entries(profiles)) {
    const { browser, ctx, page } = await open('galaxy');
    const cdp = await ctx.newCDPSession(page);
    await cdp.send('Network.enable');
    if (net) await cdp.send('Network.emulateNetworkConditions', { offline: false, downloadThroughput: net.download, uploadThroughput: net.upload, latency: net.latency });
    let bytes = 0; page.on('response', async (r) => { try { const h = r.headers()['content-length']; bytes += Number(h || 0); } catch {} });
    const t0 = Date.now();
    await page.goto(BASE + '/app/login', { waitUntil: 'load', timeout: 120000 });
    await page.waitForSelector('input', { timeout: 120000 });
    const tLogin = Date.now() - t0;
    await page.fill('input >> nth=0', 'collector1'); await page.fill('input >> nth=1', 'Demo#Pass123');
    const t1 = Date.now(); await page.getByRole('button', { name: 'دخول', exact: true }).click();
    await page.waitForFunction(() => document.body.innerText.includes('أهلًا'), null, { timeout: 120000 });
    const tHome = Date.now() - t1;
    console.log(`${name}: login screen interactive ${tLogin} ms, tap دخول -> home ${tHome} ms, transferred ~${Math.round(bytes / 1024)} KB (content-length only)`);
    if (name === 'fast') {
      // second load (cache warm)
      const t2 = Date.now(); await page.reload({ waitUntil: 'load' }); await page.waitForFunction(() => document.body.innerText.includes('أهلًا'), null, { timeout: 60000 }); console.log('  warm reload -> home', Date.now() - t2, 'ms');
      // browse 1060 subscribers
      const t3 = Date.now(); await go(page, 'collections/browse'); await page.waitForFunction(() => document.body.innerText.includes('مشترك'), null, { timeout: 60000 }); console.log('  browse first paint', Date.now() - t3, 'ms');
      await page.waitForTimeout(800);
      const stats = await page.evaluate(async () => {
        const sc = [...document.querySelectorAll('div')].filter((d) => d.scrollHeight > d.clientHeight + 200 && getComputedStyle(d).overflowY.match(/auto|scroll/))[0] || document.scrollingElement;
        const n0 = document.querySelectorAll('*').length; const out = { n0, scroller: sc === document.scrollingElement ? 'document' : 'div', h: sc.scrollHeight };
        let last = performance.now(), worst = 0, frames = 0; const t = performance.now();
        await new Promise((res) => { let y = 0; const step = () => { y += 600; sc.scrollTop = y; const now = performance.now(); worst = Math.max(worst, now - last); last = now; frames++; if (y < 30000 && now - t < 6000) requestAnimationFrame(step); else res(); }; requestAnimationFrame(step); });
        out.frames = frames; out.worstFrameMs = Math.round(worst); out.n1 = document.querySelectorAll('*').length; out.text = document.body.innerText.slice(0, 0); return out;
      });
      console.log('  browse scroll', JSON.stringify(stats));
      await shot(page, 'perf-browse-galaxy');
      // box with ~200 subscribers
      await ctx.close(); 
    }
    await browser.close().catch(() => {});
  }
})();
