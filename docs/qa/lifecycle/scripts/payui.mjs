import { T, shot } from './lib.mjs';
export async function payUI(page, sid, { amount, method, bank, reference, notes, shotName, confirmOver }) {
  await page.goto(T + `/subscriptions/${sid}/statement`); await page.waitForLoadState('networkidle'); await page.waitForTimeout(800);
  await page.getByRole('button', { name: 'تسجيل دفعة' }).first().click(); await page.waitForTimeout(2200);
  await page.locator('#amount').click(); await page.keyboard.type(String(amount));
  if (method === 'cash') { await page.getByText('نقد', { exact: true }).first().click(); await page.waitForTimeout(400); }
  else { await page.getByText(bank || 'بنك فلسطين', { exact: true }).first().click(); if (reference) { await page.locator('#reference_number').click(); await page.keyboard.type(reference); } }
  if (notes) { await page.locator('#payment_notes').click(); await page.keyboard.type(notes); }
  if (shotName) await shot(page, shotName, { mobile: false });
  await page.locator('[role=dialog] button').filter({ hasText: /^\s*(₪\s*)?تسجيل|تسجيل\s*[\d.,]+/ }).last().click(); await page.waitForTimeout(1000);
  const dlg = await page.locator('[role=alertdialog],[role=dialog]').last().innerText();
  const yes = page.getByRole('button', { name: /نعم/ });
  const out = [dlg.replace(/\s+/g, ' ').slice(0, 160)];
  if (await yes.count()) { await yes.last().click(); await page.waitForTimeout(1200);
    const yes2 = page.getByRole('button', { name: /نعم/ }); if (await yes2.count()) { out.push('2nd confirm: ' + (await page.locator('[role=alertdialog],[role=dialog]').last().innerText()).replace(/\s+/g, ' ').slice(0, 200)); await yes2.last().click(); } }
  await page.waitForTimeout(2500);
  return out;
}
