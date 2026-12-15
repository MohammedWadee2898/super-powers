const { chromium, devices, expect: browserExpect } = require('playwright/test');
const { AxeBuilder } = require('@axe-core/playwright');
const assert = require('node:assert/strict');
const expect = browserExpect.configure({ timeout: 15_000 });

/**
 * The platform's landing page, signed out: light and dark at desktop and
 * phone width, with no sideways scroll and no serious or critical axe
 * finding (WCAG 2.1 A and AA); the English key turns the page left to
 * right; a request sent from the form is acknowledged on the page; and the
 * field app's ways in follow the device on the landing footer and the
 * company sign-in (an iPhone opens /app and is never offered the APK).
 */
const sizes = [['desktop', { width: 1440, height: 900 }], ['phone', { width: 390, height: 844 }]];

(async () => {
    const browser = await chromium.launch({ headless: true, ...(process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH ? { executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH } : {}) });
    const errors = [];
    try {
        for (const theme of ['light', 'dark']) {
            for (const [size, viewport] of sizes) {
                const context = await browser.newContext({ baseURL: process.env.BASE_URL, viewport, locale: 'ar', reducedMotion: 'reduce' });
                await context.addInitScript((mode) => localStorage.setItem('theme', mode), theme);
                const page = await context.newPage();
                page.on('pageerror', (error) => errors.push(`${theme} ${size}: ${error.stack ?? error.message}`));
                await page.goto('/');
                await page.waitForLoadState('networkidle');
                await expect(page.getByRole('heading', { level: 1 })).toContainText('كل أمبير');
                assert.equal(await page.evaluate(() => document.documentElement.classList.contains('dark')), theme === 'dark');
                assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), `${theme} ${size}: the page scrolls sideways`);
                const { violations } = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();
                const serious = violations.filter((violation) => ['serious', 'critical'].includes(violation.impact));
                assert.deepEqual(serious.map((violation) => `${violation.id}: ${violation.nodes.map((node) => node.target.join(' ')).join(', ')}`), [], `${theme} ${size}: accessibility findings`);
                await page.screenshot({ path: `${process.env.OUT_DIR}/landing-${theme}-${size}.png`, fullPage: true });
                await context.close();
            }
        }

        const context = await browser.newContext({ baseURL: process.env.BASE_URL, viewport: { width: 1440, height: 900 }, locale: 'ar' });
        const page = await context.newPage();
        page.on('pageerror', (error) => errors.push(`form: ${error.stack ?? error.message}`));
        await page.goto('/');
        await page.getByRole('button', { name: 'English' }).click();
        await expect(page.locator('html')).toHaveAttribute('dir', 'ltr');
        await expect(page.getByRole('heading', { level: 1 })).toContainText('Every ampere');
        await page.getByRole('button', { name: 'العربية' }).click();
        await expect(page.locator('html')).toHaveAttribute('dir', 'rtl');

        await page.getByRole('button', { name: 'اطلب هذه الخطة' }).nth(1).click();
        await page.getByLabel('اسم الشركة').fill('مولدات النور');
        await page.getByLabel('اسم المسؤول').fill('أحمد');
        await page.getByLabel('رقم الهاتف').fill('0599123456');
        await page.getByLabel('عدد المشتركين التقريبي').fill('350');
        await page.getByRole('button', { name: 'أرسل الطلب' }).click();
        await expect(page.getByText('وصل طلبك')).toBeVisible();
        await expect(page.getByLabel('اسم الشركة')).toHaveValue('');
        await context.close();

        for (const [device, profile] of [['iphone', 'iPhone 13'], ['android', 'Pixel 7']]) {
            const { defaultBrowserType: _browser, ...descriptor } = devices[profile];
            const phone = await browser.newContext({ ...descriptor, baseURL: process.env.BASE_URL, locale: 'ar', reducedMotion: 'reduce' });
            const phonePage = await phone.newPage();
            phonePage.on('pageerror', (error) => errors.push(`${device}: ${error.stack ?? error.message}`));
            for (const [where, url] of [['landing', '/'], ['sign-in', '/login']]) {
                await phonePage.goto(url);
                await phonePage.waitForLoadState('networkidle');
                const open = phonePage.getByRole('link', { name: device === 'iphone' ? 'افتح التطبيق' : 'افتح التطبيق من المتصفح', exact: true });
                await expect(open).toHaveAttribute('href', '/app/company');
                await expect(phonePage.getByText('إضافة إلى الشاشة الرئيسية', { exact: false })).toHaveCount(device === 'iphone' ? 1 : 0);
                assert.equal(await phonePage.locator('a[href$="/app/download"]').count(), 0, `${device} ${where}: the APK is offered without a release`);
                assert.ok(await phonePage.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), `${device} ${where}: the page scrolls sideways`);
                await open.scrollIntoViewIfNeeded();
                await phonePage.screenshot({ path: `${process.env.OUT_DIR}/app-links-${device}-${where}.png` });
            }
            await phone.close();
        }

        assert.deepEqual(errors, []);
        console.log('Landing page: light and dark, desktop and phone, accessible, bilingual, request sent, app links by device.');
    } finally {
        await browser.close();
    }
})().catch((error) => {
    console.error(error);
    process.exitCode = 1;
});
