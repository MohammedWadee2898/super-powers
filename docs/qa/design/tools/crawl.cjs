// Crawl: every page x viewport x theme. Env: SB (sandbox dir), OUT (shots dir), ONLY (regex filter), VPS ("1440,1024,390"), THEMES, AXE=1
const { chromium } = require('playwright');
const { AxeBuilder } = require('@axe-core/playwright');
const fs = require('node:fs');
const SB = process.env.SB, OUT = process.env.OUT, BASE = process.env.BASE ?? 'http://127.0.0.1:8137', CENTRAL = 'http://localhost:8137';
const only = process.env.ONLY ? new RegExp(process.env.ONLY) : null;
const vps = (process.env.VPS ?? '1440,1024,390').split(',').map(Number);
const themes = (process.env.THEMES ?? 'light,dark').split(',');
const company = [
  'dashboard','subscriptions','subscriptions/create','subscriptions/bulk-changes','subscriptions/1/edit','subscriptions/1/statement','subscriptions/1/messages','subscriptions/statement-print',
  'meter-readings','reading-cycles','reading-cycles/1','reading-cycles/print','reading-cycles/1/submissions','paper-sheets',
  'payments','payments/summary','payments/cash-boxes','payments/cash-boxes/13','payments/cash-boxes/entries','payments/cash-boxes/report','payments/entries','payments/money-flow','payments/search',
  'ledger','receivables','transaction-audit','reports','reports/lines.json','branch-performance','branch-performance/1','branch-access',
  'meter-boxes','meter-boxes/create','meter-boxes/1/edit','meter-boxes/1/subscriptions','meter-boxes/subscriptions-print','circuit-breakers','circuit-breakers/create','circuit-breakers/1/edit',
  'branches','branches/create','branches/1/edit','governorates','governorates/create','governorates/1/edit','areas/create','areas/1/edit','sub-areas/create','sub-areas/1/edit','tariffs','tariffs/create','tariffs/1/edit',
  'users','users/create','users/2/edit','user-types','messages','messages/create','messages/quick','messages/1','disconnection-lists','disconnection-lists/1','disconnection-lists/1/candidates',
  'company-forms','company-forms/create','company-forms/subscriptions',
  'settings/appearance','settings/billing','settings/banks','settings/currencies','settings/payments','settings/permissions','settings/print-templates','settings/reading-schedule','settings/sms','settings/mobile-app','profile'
];
const pages = [{ id: 'company-login', url: BASE + '/login', anon: true },
  ...company.map((p) => ({ id: 'co-' + p.replaceAll('/', '_'), url: BASE + '/' + p })),
  { id: 'landing', url: CENTRAL + '/', anon: true }, { id: 'central-login', url: CENTRAL + '/login', anon: true }, { id: 'panel-login', url: CENTRAL + '/panel/login', anon: true },
  ...['', 'plans', 'plans/create', 'companies/create', 'companies/amal', 'companies/salam', 'companies/wadi', 'plans/1/edit', 'audit', 'requests', 'identity'].map((p) => ({ id: 'pl-' + (p || 'companies').replaceAll('/', '_'), url: CENTRAL + '/panel/' + p, panel: true })),
  { id: 'app-root', url: BASE + '/app/', anon: true }, { id: 'app-login', url: BASE + '/app/login', anon: true }, { id: 'app-company', url: BASE + '/app/company', anon: true },
].filter((p) => !only || only.test(p.id));

async function signIn(ctx, kind) {
  const page = await ctx.newPage();
  if (kind === 'panel') {
    await page.goto(CENTRAL + '/panel/login');
    await page.locator('input[type=email], #email').first().fill('owner@superpowers.test');
    await page.locator('input[type=password]').first().fill('Strong-Pass-2026');
    await page.locator('button[type=submit]').first().click();
  } else {
    await page.goto(BASE + '/login');
    await page.locator('#username').fill('owner'); await page.locator('#password').fill('Strong-Pass-2026');
    await page.getByRole('button', { name: 'تسجيل الدخول', exact: true }).click();
  }
  await page.waitForURL((u) => !/\/login$/.test(u.pathname), { timeout: 20000 }).catch(() => {});
  await page.close();
}

const measure = () => {
  const vw = document.documentElement.clientWidth;
  const out = { vw, scrollW: document.documentElement.scrollWidth, bodyScrollW: document.body.scrollWidth, title: document.title };
  const vis = (e) => { const r = e.getBoundingClientRect(); const s = getComputedStyle(e); return r.width > 0 && r.height > 0 && s.visibility !== 'hidden' && s.display !== 'none' && s.opacity !== '0'; };
  const inScroller = (e) => { for (let p = e.parentElement; p; p = p.parentElement) { const s = getComputedStyle(p); if (/(auto|scroll)/.test(s.overflowX) && p.scrollWidth > p.clientWidth + 1) return true; } return false; };
  out.overflowers = [...document.querySelectorAll('body *')].filter((e) => vis(e) && !inScroller(e)).map((e) => ({ e, r: e.getBoundingClientRect() })).filter((x) => x.r.right > vw + 2 || x.r.left < -2).slice(0, 6).map((x) => `${x.e.tagName.toLowerCase()}.${String(x.e.className).slice(0, 50)}|${Math.round(x.r.left)}..${Math.round(x.r.right)}|${(x.e.textContent || '').trim().slice(0, 30)}`);
  const inter = [...document.querySelectorAll('a[href], button, input:not([type=hidden]), select, textarea, [role=button], [role=tab], [role=menuitem], [role=checkbox], [role=switch]')].filter(vis);
  out.interactive = inter.length;
  out.small = inter.filter((e) => { const r = e.getBoundingClientRect(); return r.width < 44 || r.height < 44; }).length;
  out.smallSamples = inter.filter((e) => { const r = e.getBoundingClientRect(); return r.width < 44 || r.height < 44; }).slice(0, 5).map((e) => { const r = e.getBoundingClientRect(); return `${e.tagName.toLowerCase()}|${Math.round(r.width)}x${Math.round(r.height)}|${(e.getAttribute('aria-label') || e.textContent || '').trim().slice(0, 25)}`; });
  const unnamed = inter.filter((e) => { if (e.tagName === 'INPUT' && ['checkbox', 'radio'].includes(e.type) && false) return false; const n = (e.getAttribute('aria-label') || e.getAttribute('aria-labelledby') || e.getAttribute('title') || (e.labels && e.labels.length) || e.textContent || '').toString().trim(); return !n && !e.getAttribute('placeholder'); });
  out.unnamed = unnamed.length; out.unnamedSamples = unnamed.slice(0, 4).map((e) => e.outerHTML.slice(0, 140));
  const text = document.body.innerText || '';
  out.latinDigits = (text.match(/[0-9]/g) || []).length; out.arabicDigits = (text.match(/[٠-٩]/g) || []).length;
  const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT); const eng = []; let n;
  while ((n = walker.nextNode())) { const t = n.textContent.trim(); const p = n.parentElement; if (!p || /SCRIPT|STYLE|NOSCRIPT/.test(p.tagName) || !vis(p)) continue; if (/[A-Za-z]{3,}/.test(t) && !/[\u0600-\u06FF]/.test(t) && !p.closest('bdi,code,[dir=ltr],pre')) eng.push(t.slice(0, 40)); }
  out.english = [...new Set(eng)].slice(0, 8);
  out.clippedText = [...document.querySelectorAll('body *')].filter((e) => vis(e) && e.children.length === 0 && e.scrollWidth > e.clientWidth + 2 && /(hidden|clip)/.test(getComputedStyle(e).overflowX) && getComputedStyle(e).textOverflow !== 'ellipsis' && (e.textContent || '').trim()).length;
  out.images = [...document.images].filter((i) => vis(i) && (!i.complete || i.naturalWidth === 0)).length;
  out.noAlt = [...document.images].filter((i) => vis(i) && i.getAttribute('alt') === null).length;
  out.h1 = document.querySelectorAll('h1').length; out.lang = document.documentElement.lang; out.dir = document.documentElement.dir;
  out.fonts = [...new Set([...document.querySelectorAll('body *')].slice(0, 400).map((e) => getComputedStyle(e).fontFamily.split(',')[0].trim()))].slice(0, 5);
  return out;
};

(async () => {
  const browser = await chromium.launch({ headless: true, executablePath: process.env.CHROME ?? '/opt/pw-browsers/chromium-1243/chrome-linux64/chrome' });
  fs.mkdirSync(OUT, { recursive: true });
  const results = [];
  for (const theme of themes) for (const w of vps) {
    const ctx = await browser.newContext({ viewport: { width: w, height: w === 390 ? 844 : w === 1024 ? 768 : 900 }, locale: 'ar', reducedMotion: 'reduce', deviceScaleFactor: 1, hasTouch: w === 390, isMobile: w === 390 });
    await ctx.addInitScript((m) => { try { localStorage.setItem('theme', m); } catch {} }, theme);
    for (const kind of ['company', 'panel']) { if (pages.some((p) => (kind === 'panel' ? p.panel : !p.anon && !p.panel))) await signIn(ctx, kind); }
    for (const p of pages) {
      // anonymous pages must be visited without session: use a fresh context
      const c = p.anon ? await browser.newContext({ viewport: ctx._options.viewport, locale: 'ar', reducedMotion: 'reduce', hasTouch: w === 390, isMobile: w === 390 }) : ctx;
      if (p.anon) await c.addInitScript((m) => { try { localStorage.setItem('theme', m); } catch {} }, theme);
      const page = await c.newPage(); const errs = [], bad = [];
      page.on('pageerror', (e) => errs.push(String(e.message).slice(0, 160)));
      page.on('console', (m) => { if (m.type() === 'error') errs.push('console: ' + m.text().slice(0, 160)); });
      page.on('response', (r) => { if (r.status() >= 400 && !/\.(map)$/.test(r.url())) bad.push(r.status() + ' ' + r.url().replace(/^https?:\/\/[^/]+/, '')); });
      const t0 = Date.now(); let status = 0;
      try { const r = await page.goto(p.url, { waitUntil: 'load', timeout: 30000 }); status = r?.status() ?? 0; await page.waitForLoadState('networkidle', { timeout: 15000 }).catch(() => {}); await page.waitForTimeout(400); } catch (e) { errs.push('goto: ' + e.message.slice(0, 100)); }
      const ms = Date.now() - t0;
      let m = {}; try { m = await page.evaluate(measure); } catch (e) { m = { error: e.message.slice(0, 80) }; }
      let axe = null;
      if (process.env.AXE === '1' && w !== 1024 && status && status < 500) { try { const r = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze(); axe = r.violations.map((v) => ({ id: v.id, impact: v.impact, n: v.nodes.length, sample: v.nodes.slice(0, 2).map((x) => x.target.join(' ') + ' :: ' + (x.failureSummary || '').split('\n').slice(1, 3).join(' ').slice(0, 160)) })); } catch (e) { axe = [{ id: 'axe-error', impact: 'n/a', n: 0, sample: [e.message.slice(0, 80)] }]; } }
      const shot = `${p.id}__${w}__${theme}.jpg`;
      await page.screenshot({ path: `${OUT}/${shot}`, type: 'jpeg', quality: 62, fullPage: process.env.FULL === '1' }).catch(() => {});
      results.push({ id: p.id, url: p.url.replace(/^https?:\/\/[^/]+/, ''), w, theme, status, ms, errs: [...new Set(errs)].slice(0, 4), bad: [...new Set(bad)].slice(0, 4), ...m, axe, shot });
      await page.close(); if (p.anon) await c.close();
    }
    await ctx.close();
  }
  fs.writeFileSync(`${process.env.RES ?? OUT + '/../results.json'}`, JSON.stringify(results, null, 1));
  await browser.close();
  console.log('done', results.length);
})();
