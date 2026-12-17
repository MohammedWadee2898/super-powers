// Queue send under mocked server answers: 423, 401, 426, 429, 500, 422 (batch), 409 in progress.
const { open, shot, signIn, go, text, BASE } = require('./lib.cjs');
const { execSync } = require('child_process');
const db = (q) => execSync(`mysql -uroot tenantma -N -e "${q}"`).toString().trim();
const J = (b) => JSON.stringify(b);
const scenarios = {
  '423 read-only': { status: 423, body: { message: 'الشركة في فترة السماح: القراءة فقط.', code: 'tenant_read_only' } },
  '401 signed out': { status: 401, body: { message: 'انتهت الجلسة.', code: 'unauthenticated' } },
  '426 upgrade': { status: 426, body: { message: 'حدّث التطبيق.', code: 'upgrade_required', update: { min_build: 999, latest_build: 999, latest_version: '9', store_url: null, message: 'حدّث' } } },
  '429': { status: 429, body: { message: 'كثير', code: 'rate_limited' } },
  '500': { status: 500, body: { message: 'خطأ', code: 'server_error' } },
  '422 batch': { status: 422, body: { message: 'خطأ', code: 'validation_failed', errors: { 'readings.0.current_reading': ['قيمة غير صالحة.'] } } },
  '409 in progress': { status: 409, body: { message: 'قيد التنفيذ', code: 'operation_in_progress', retry_after: 1 } },
};
(async () => {
  for (const [name, mock] of Object.entries(scenarios)) {
    const { browser, page, logs } = await open('se');
    await signIn(page, 'reader1');
    await go(page, 'readings/box/1'); await page.waitForSelector('input', { timeout: 20000 }); await page.waitForTimeout(500);
    for (const v of ['141', '142']) { if (!(await page.locator('input').count())) { await page.getByRole('button', { name: /^فتح مشترك/ }).first().click(); await page.waitForTimeout(400); } await page.locator('input').first().fill(v); const nx = page.getByRole('button', { name: 'التالي' }); if (await nx.count()) await nx.click(); await page.waitForTimeout(500); }
    await page.getByRole('button', { name: /حفظ القراءات الجاهزة/ }).click(); await page.waitForTimeout(600);
    await go(page, 'readings/queue');
    let calls = 0;
    await page.route('**/api/v2/reading-assignments/sync', (r) => { calls++; return r.fulfill({ status: mock.status, contentType: 'application/json', headers: { 'Retry-After': '1' }, body: J(mock.body) }); });
    await page.getByRole('button', { name: /إرسال المحدد/ }).click(); await page.getByRole('button', { name: 'تأكيد الإرسال' }).click(); await page.waitForTimeout(name.startsWith('409') ? 6000 : 2200);
    const after = await text(page, 700);
    const m = after.replace(/^.*?نتيجة الإرسال/, 'نتيجة الإرسال');
    // reload and see whether the queue survived
    await page.goto(BASE + '/app/', { waitUntil: 'networkidle' }).catch(() => {}); await page.waitForTimeout(1500);
    const home = await text(page, 90);
    console.log(`--- ${name} | calls=${calls} | url=${page.url().replace(BASE, '')}\n  after: ${m.slice(0, 260)}\n  home after reload: ${home}\n  server rows(141/142)=${db("select count(*) from meter_readings where current_reading in (141,142)")}`);
    await browser.close();
  }
})();
