import { start, shot, pick, T, save } from './lib.mjs';
async function kpick(page, id, text) { await page.locator('#' + id).scrollIntoViewIfNeeded(); await page.locator('#' + id).click(); await page.waitForTimeout(350); let o = page.locator('li[role=option], [role=option]').filter({ hasText: text }).first(); if (!(await o.count())) o = page.locator('span.truncate').filter({ hasText: text }).last(); await o.evaluate(e => e.click()); await page.waitForTimeout(300); await page.keyboard.press('Escape'); }
export async function createSub(page, s) {
  await page.goto(T + '/subscriptions/create'); await page.waitForLoadState('networkidle');
  await page.fill('#full_name', s.name); await page.fill('#national_id', s.nid); await page.fill('#phone', s.phone);
  await page.getByText('نشط', { exact: true }).first().click();
  if (s.monthly) await page.getByText('شهري', { exact: true }).first().click();
  await kpick(page, 'tariff_id', s.tariff);
  if (s.breaker) await kpick(page, 'circuit_breaker_id', s.breaker);
  await page.locator('select').filter({ has: page.locator('option', { hasText: s.branch }) }).first().selectOption({ label: s.branch }); await page.waitForTimeout(500);
  await kpick(page, 'sub_area_id', s.sub);
  await kpick(page, 'meter_box_id', s.box); // await page.waitForTimeout(400); await page.keyboard.press('ArrowDown'); await page.keyboard.press('Enter'); await page.waitForTimeout(300);
  await page.fill('#initial_reading', String(s.initial));
  await page.locator('#subscription_date').scrollIntoViewIfNeeded(); await page.locator('#subscription_date').click(); await page.waitForTimeout(500); await page.getByText('اليوم', { exact: true }).last().click(); await page.waitForTimeout(200);
  if (s.fee) { await page.locator('input[type=checkbox]').first().evaluate(e => e.click()); await page.waitForTimeout(400); await page.fill('#subscription_fee', String(s.fee)); }
  if (s.min) { await page.getByText('تعديل يدوي').first().click().catch(()=>{}); }
  return s;
}
