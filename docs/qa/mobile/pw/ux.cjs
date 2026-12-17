// Phone sizes: horizontal overflow, small tap targets (<40px), tiny text (<12px), clipped text, for each manager/reader/collector screen.
const { open, shot, signIn, go, text } = require('./lib.cjs');
const rolesRoutes = { manager: ['home', 'readings', 'readings/box/1', 'readings/queue', 'readings/distribution', 'readings/approval', 'collections', 'collections/browse', 'collections/1', 'collections/1/pay', 'collections/1/adjust', 'collections/1/statement', 'collections/summary', 'cash-box', 'cash-boxes/branch', 'manage/dashboard', 'manage/ledger', 'manage/receivables', 'manage/report', 'manage/branches', 'manage/transaction-audit', 'more', 'account', 'subscribers/new', 'segments', 'disconnections', 'messages'], };
(async () => {
  const out = {};
  for (const size of ['se', 'galaxy', 'large']) {
    const { browser, page } = await open(size);
    await signIn(page, 'manager1');
    for (const r of rolesRoutes.manager) {
      await go(page, r); await page.waitForTimeout(700);
      const m = await page.evaluate(() => {
        const vw = document.documentElement.clientWidth; const bad = { overflowX: document.documentElement.scrollWidth > vw + 1, wide: [], small: [], tiny: new Set() };
        for (const e of document.querySelectorAll('body *')) {
          const cs = getComputedStyle(e); if (cs.display === 'none' || cs.visibility === 'hidden') continue; const b = e.getBoundingClientRect(); if (b.width === 0 || b.height === 0) continue;
          if (b.right > vw + 1 && cs.position !== 'fixed') bad.wide.push((e.getAttribute('aria-label') || e.innerText || e.tagName).slice(0, 20));
          const interactive = e.matches('button,[role=button],a,input,[role=tab],[role=checkbox],[role=switch]');
          if (interactive && (b.width < 40 || b.height < 36) && b.width > 4) bad.small.push(`${(e.getAttribute('aria-label') || e.innerText || e.tagName).slice(0, 14)} ${Math.round(b.width)}x${Math.round(b.height)}`);
          if (e.childNodes.length && [...e.childNodes].some((n) => n.nodeType === 3 && n.textContent.trim()) && parseFloat(cs.fontSize) < 12) bad.tiny.add(`${Math.round(parseFloat(cs.fontSize))}px:${e.innerText.slice(0, 16)}`);
        }
        return { overflowX: bad.overflowX, wide: [...new Set(bad.wide)].slice(0, 4), small: [...new Set(bad.small)].slice(0, 6), tiny: [...bad.tiny].slice(0, 4) };
      });
      (out[size] ??= {})[r] = m;
    }
    await go(page, 'home'); await shot(page, `manager-home-${size}`); await go(page, 'collections/1/pay'); await shot(page, `manager-pay-${size}`); await go(page, 'manage/dashboard'); await page.waitForTimeout(800); await shot(page, `manager-dashboard-${size}`);
    await browser.close();
  }
  require('fs').writeFileSync('/tmp/claude-0/s/675363940441/scratchpad/ux.json', JSON.stringify(out, null, 1));
  for (const [size, rs] of Object.entries(out)) for (const [r, m] of Object.entries(rs)) if (m.overflowX || m.wide.length || m.small.length || m.tiny.length) console.log(size, r, m.overflowX ? 'OVERFLOW-X' : '', m.wide.length ? 'wide:' + m.wide.join('|') : '', m.small.length ? 'small:' + m.small.join('|') : '', m.tiny.length ? 'tiny:' + m.tiny.join('|') : '');
})();
