const { open, shot, signIn, go, text } = require('./lib.cjs');
(async () => { const { browser, page, logs } = await open('se'); await signIn(page, 'reader1'); await go(page, 'readings/box/1'); await page.waitForSelector('input'); 
for (const v of ['141','142']) { await page.waitForTimeout(1000); console.log('inputs', await page.locator('input').count()); await page.locator('input').first().fill(v); await page.getByRole('button', { name: 'التالي' }).click(); await page.waitForTimeout(600); console.log(await text(page, 220)); await shot(page,'dbg'+v); }
await shot(page,'dbg'); await browser.close(); })();
