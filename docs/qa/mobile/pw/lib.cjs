const { open, shot, BASE } = require('./common.cjs');
async function signIn(page, user, pass = 'Demo#Pass123') {
  await page.goto(BASE + '/app/login', { waitUntil: 'networkidle' });
  await page.fill('input >> nth=0', user); await page.fill('input >> nth=1', pass);
  await page.getByRole('button', { name: 'دخول', exact: true }).click();
  await page.waitForTimeout(2200);
}
const go = async (page, r) => { await page.evaluate((u) => { history.pushState({}, '', u); dispatchEvent(new PopStateEvent('popstate')); }, `/app/${r}`); await page.waitForTimeout(1000); };
const text = (page, n = 600) => page.evaluate((n) => document.body.innerText.replace(/\s+/g, ' ').slice(0, n), n);
module.exports = { open, shot, BASE, signIn, go, text };
