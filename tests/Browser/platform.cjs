const { chromium, expect: browserExpect } = require('playwright/test');
const { AxeBuilder } = require('@axe-core/playwright');
const assert = require('node:assert/strict');
const expect = browserExpect.configure({ timeout: 15_000 });

/**
 * The platform panel on the platform's own domain: the owner signs in, a
 * landing request reaches the inbox, a plan is added, and a company is made
 * from the request, all filled in, with its first sign-in and WhatsApp welcome shown until it is
 * marked copied. Then its lifecycle: the overview, the «تنتهي قريبًا» reminders, a payment with
 * its receipt, undone and recorded again, its contact, and the archived companies (states from
 * platform-fixture.php). Then the panel's pages in light and dark, at desktop and phone width: no
 * sideways scroll and no serious or critical axe finding (WCAG 2.1 A and AA).
 */
const sizes = [['desktop', { width: 1440, height: 900 }], ['phone', { width: 390, height: 844 }]];
const pages = [['companies', '/panel'], ['archived', '/panel?filter=archived'], ['company', '/panel/companies/north'], ['company-grace', '/panel/companies/salam'], ['company-archived', '/panel/companies/wadi'], ['receipt', '/panel/payments/2'], ['plans', '/panel/plans'], ['plan-form', '/panel/plans/create'], ['requests', '/panel/requests'], ['new-company', '/panel/companies/create'], ['identity', '/panel/identity'], ['audit', '/panel/audit']];

async function signIn(page) {
    await page.goto('/panel/login');
    await page.getByLabel('البريد الإلكتروني').fill('owner@superpowers.test');
    await page.getByLabel('كلمة المرور').fill('Strong-Pass-2026');
    await page.getByRole('button', { name: 'تسجيل الدخول' }).click();
    await expect(page.getByRole('heading', { level: 1, name: 'الشركات' })).toBeVisible();
}

async function check(page, label) {
    // The page is no wider than the screen; if it is, the positioned boxes past its edges are named (else the page itself).
    const wide = await page.evaluate(() => {
        if (document.documentElement.scrollWidth <= window.innerWidth) {
            return [];
        }
        const outside = [...document.querySelectorAll('body *')].filter((node) => {
            const box = node.getBoundingClientRect();
            return box.width > 0 && (box.left < -1 || box.right > window.innerWidth + 1) && getComputedStyle(node).position !== 'static';
        });
        return outside.length ? outside.slice(0, 5).map((node) => node.outerHTML.slice(0, 120)) : [`html ${document.documentElement.scrollWidth}px`];
    });
    assert.deepEqual(wide, [], `${label}: the page scrolls sideways`);
    const { violations } = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();
    const serious = violations.filter((violation) => ['serious', 'critical'].includes(violation.impact));
    assert.deepEqual(serious.map((violation) => `${violation.id}: ${violation.nodes.map((node) => node.target.join(' ')).join(', ')}`), [], `${label}: accessibility findings`);
}

(async () => {
    const browser = await chromium.launch({ headless: true, ...(process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH ? { executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH } : {}) });
    const errors = [];
    try {
        const context = await browser.newContext({ baseURL: process.env.BASE_URL, viewport: { width: 1440, height: 900 }, locale: 'ar' });
        const page = await context.newPage();
        page.on('pageerror', (error) => errors.push(`flow: ${error.stack ?? error.message}`));

        // A visitor's request from the landing page.
        await page.goto('/');
        await page.getByLabel('اسم الشركة').fill('كهرباء الشمال');
        await page.getByLabel('اسم المسؤول').fill('سامي');
        await page.getByLabel('رقم الهاتف').fill('0599123456');
        await page.getByRole('button', { name: 'أرسل الطلب' }).click();
        await expect(page.getByText('وصل طلبك')).toBeVisible();

        // The landing page's sign-in sends a visitor on to their company's own.
        await page.goto('/login');
        await check(page, 'company sign-in');
        await page.getByLabel('رمز الشركة').fill('nobody');
        await page.getByRole('button', { name: 'متابعة' }).click();
        await expect(page.getByText('لم نجد شركة بهذا الرمز')).toBeVisible();
        await page.getByLabel('رمز الشركة').fill('browser');
        await page.getByRole('button', { name: 'متابعة' }).click();
        await page.waitForURL(/127\.0\.0\.1:\d+\/login$/);
        await expect(page.getByRole('button', { name: 'تسجيل الدخول' })).toBeVisible();

        await page.goto('/panel/login');
        await check(page, 'sign-in');
        await signIn(page);

        // The request waits in the inbox, counted beside its link.
        await expect(page.getByRole('navigation', { name: 'أقسام لوحة المنصة' }).getByLabel('1 جديد')).toBeVisible();
        await page.getByRole('navigation', { name: 'أقسام لوحة المنصة' }).getByRole('link', { name: /الطلبات/ }).click();
        await expect(page.getByRole('rowheader', { name: /كهرباء الشمال/ })).toBeVisible();

        // A plan of the owner's own.
        await page.goto('/panel/plans/create');
        await page.getByLabel('اسم الخطة').fill('الذهبية');
        await page.getByLabel('الفروع', { exact: true }).fill('3');
        await page.getByRole('button', { name: 'إضافة الخطة' }).click();
        await expect(page.getByRole('rowheader', { name: /الذهبية/ })).toBeVisible();

        // A company made from the request, its first sign-in shown once.
        await page.goto('/panel/requests');
        await page.getByRole('link', { name: 'إنشاء الشركة' }).click();
        await expect(page.getByLabel('اسم الشركة')).toHaveValue('كهرباء الشمال');
        await expect(page.getByLabel('رمز الشركة')).not.toHaveValue('');
        await expect(page.getByLabel('الهاتف (واتساب)')).toHaveValue('0599123456');
        await page.getByLabel('رمز الشركة').fill('north');
        await page.getByLabel('المدة بالأشهر (اختياري)').fill('12');
        await page.getByRole('button', { name: 'إنشاء الشركة' }).click();
        await expect(page.getByText('الشركة جاهزة')).toBeVisible();
        await expect(page.getByText('http://north.localhost')).toBeVisible();
        const welcome = decodeURIComponent(await page.getByRole('link', { name: 'إرسال بواتساب' }).getAttribute('href'));
        assert.match(welcome, /^https:\/\/wa\.me\/970599123456\?text=/);
        assert.match(welcome, /غيّر كلمة المرور عند أول دخول/);
        // Still there after a reload, until the owner says it is copied; then gone for good.
        await page.reload();
        await expect(page.getByText('كلمة المرور', { exact: true })).toBeVisible();
        await page.getByRole('button', { name: 'تم النسخ' }).click();
        await expect(page.getByText('عُرضت كلمة مرور المدير مرة واحدة من قبل')).toBeVisible();
        await page.reload();
        await expect(page.getByText('عُرضت كلمة مرور المدير مرة واحدة من قبل')).toBeVisible();

        // The overview, and the companies ending soon or in their grace, each with its WhatsApp reminder.
        await page.goto('/panel');
        await expect(page.getByRole('region', { name: 'نظرة عامة' })).toBeVisible();
        await expect(page.getByRole('heading', { name: /ملخص يوم/ })).toBeVisible();
        const endingSoon = page.getByRole('grid', { name: 'تنتهي قريبًا' });
        await expect(endingSoon.getByRole('rowheader', { name: /مولدات السلام/ })).toBeVisible();
        await expect(endingSoon.getByRole('rowheader', { name: /كهرباء الأمل/ })).toBeVisible();
        assert.match(await endingSoon.getByRole('link', { name: 'تذكير كهرباء الأمل بواتساب' }).getAttribute('href'), /^https:\/\/wa\.me\/970599000101\?text=/);

        // A payment extends the plan and is its receipt; undone, then recorded again.
        await page.goto('/panel/companies/north');
        await page.getByLabel('المبلغ').fill('40');
        await page.getByRole('button', { name: 'تسجيل الدفعة وتمديد الاشتراك' }).click();
        await expect(page.getByRole('heading', { level: 1, name: /إيصال SP-000001/ })).toBeVisible();
        await page.getByRole('button', { name: 'تراجع عن الدفعة' }).click();
        await page.getByRole('button', { name: 'نعم، تراجع' }).click();
        await expect(page.getByText('دفعة ملغاة')).toBeVisible();
        await page.goto('/panel/companies/north');
        await page.getByLabel('بريد الشركة').fill('billing@north.test');
        await page.getByRole('button', { name: 'حفظ التواصل' }).click();
        await expect(page.getByLabel('بريد الشركة')).toHaveValue('billing@north.test');
        await page.getByRole('button', { name: 'تسجيل الدفعة وتمديد الاشتراك' }).click();
        await expect(page.getByRole('heading', { level: 1, name: /إيصال SP-000002/ })).toBeVisible();

        // The archived companies, each brought back or deleted for good.
        await page.goto('/panel?filter=archived');
        await page.getByRole('rowheader', { name: /كهرباء الوادي/ }).click();
        await expect(page.getByRole('button', { name: 'إعادة تفعيل' })).toBeVisible();
        await page.getByRole('button', { name: 'حذف نهائي' }).click();
        await expect(page.getByRole('button', { name: 'احذف نهائياً' })).toBeDisabled();
        await page.getByRole('button', { name: 'إلغاء' }).click();
        await context.close();

        for (const theme of ['light', 'dark']) {
            for (const [size, viewport] of sizes) {
                const themed = await browser.newContext({ baseURL: process.env.BASE_URL, viewport, locale: 'ar', reducedMotion: 'reduce' });
                await themed.addInitScript((mode) => localStorage.setItem('theme', mode), theme);
                const panel = await themed.newPage();
                panel.on('pageerror', (error) => errors.push(`${theme} ${size}: ${error.stack ?? error.message}`));
                await signIn(panel);
                assert.equal(await panel.evaluate(() => document.documentElement.classList.contains('dark')), theme === 'dark');
                for (const [name, url] of pages) {
                    await panel.goto(url);
                    await panel.waitForLoadState('networkidle');
                    await panel.screenshot({ path: `${process.env.OUT_DIR}/platform-${name}-${theme}-${size}.png`, fullPage: true });
                    await check(panel, `${theme} ${size} ${name}`);
                }
                await themed.close();
            }
        }

        assert.deepEqual(errors, []);
        console.log('Platform panel: company sign-in step, panel sign-in, request inbox, plan, company from a request with its WhatsApp welcome, overview and reminders, payment with receipt and undo, archived companies; light and dark, desktop and phone, accessible.');
    } finally {
        await browser.close();
    }
})().catch((error) => {
    console.error(error);
    process.exitCode = 1;
});
