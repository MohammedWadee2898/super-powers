const { open, signIn, go, text, BASE } = require('./lib.cjs');
const { execSync } = require('child_process');
const db = (q) => execSync(`mysql -uroot tenantma -N -e "${q}"`).toString().trim();
(async () => {
  const { browser, ctx, page } = await open('se');
  const before = db("select count(*) from mobile_access_tokens where user_id=(select id from users where username='manager1')");
  await signIn(page, 'manager1');
  const mid = db("select count(*) from mobile_access_tokens where user_id=(select id from users where username='manager1')");
  await go(page, 'account'); await page.waitForTimeout(800);
  await ctx.setOffline(true); await page.waitForTimeout(400);
  await page.getByRole('button', { name: /تسجيل الخروج/ }).click(); await page.waitForTimeout(1500);
  console.log('offline sign-out ->', page.url().replace(BASE, ''), (await text(page, 100)));
  const after = db("select count(*) from mobile_access_tokens where user_id=(select id from users where username='manager1')");
  console.log('manager tokens before/after login/after offline sign-out:', before, mid, after);
  await ctx.setOffline(false); await page.reload({ waitUntil: 'networkidle' }); await page.waitForTimeout(1500);
  console.log('after going online + reload:', page.url().replace(BASE, ''), 'tokens:', db("select count(*) from mobile_access_tokens where user_id=(select id from users where username='manager1')"));
  await browser.close();
})();
