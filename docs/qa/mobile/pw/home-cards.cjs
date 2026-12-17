const { open, signIn, go, text } = require('./lib.cjs');
(async () => { for (const u of ['collector1','reader1','manager1']) { const { browser, page } = await open('se'); await signIn(page, u); await page.waitForTimeout(800); console.log(u, (await text(page, 900)).replace(/متصل.*?شركة التجربة/, '')); await browser.close(); } })();
