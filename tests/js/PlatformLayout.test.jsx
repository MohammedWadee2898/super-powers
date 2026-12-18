import { render, screen, within } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import PlatformLayout from '@/Components/Platform/PlatformLayout';
import { deviceKind } from '@/Components/Landing/AppLinks';
import AppSection from '@/Components/Landing/AppSection';
import { LANDING_COPY } from '@/Components/Landing/content';
import { setPage } from './inertia.jsx';

const platform = { name: 'سوبر باورز', nameEnglish: 'Super Powers', tagline: 'منصة', logos: { main: '/main.svg', light: '/light.svg' } };
const can = (areas) => Object.fromEntries(['plans', 'companies', 'billing', 'requests', 'identity', 'audit'].map((area) => [area, areas.includes(area)]));

function renderPanel(areas, newRequests = 0, url = '/panel/plans') {
    setPage({ props: { platform, admin: { name: 'سامي', roleLabel: 'الدعم', can: can(areas) }, newRequests }, url });
    return render(<PlatformLayout title="الخطط"><p>المحتوى</p></PlatformLayout>);
}

describe('the platform panel frame', () => {
    it('shows each role only the sections it works in, the current one marked', () => {
        renderPanel(['requests'], 3);

        const nav = screen.getByRole('navigation', { name: 'أقسام لوحة المنصة' });
        expect(within(nav).getAllByRole('link').map((link) => link.textContent)).toEqual(['الشركات', 'الخطط', 'الطلبات3']);
        expect(within(nav).getByRole('link', { name: /الخطط/ }).getAttribute('aria-current')).toBe('page');
        expect(screen.getByLabelText('3 جديد')).toBeTruthy();
    });

    it('gives the owner every section and hides a count of nothing', () => {
        renderPanel(['plans', 'companies', 'billing', 'requests', 'identity', 'audit'], 0, '/panel/companies/ma');

        const nav = screen.getByRole('navigation', { name: 'أقسام لوحة المنصة' });
        expect(within(nav).getAllByRole('link')).toHaveLength(5);
        expect(within(nav).getByRole('link', { name: /الشركات/ }).getAttribute('aria-current')).toBe('page');
        expect(screen.queryByLabelText(/جديد$/)).toBeNull();
    });
});

const IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1';
const ANDROID = 'Mozilla/5.0 (Linux; Android 14; SM-S918B) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Mobile Safari/537.36';
const MAC = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Safari/605.1.15';

function onDevice(userAgent, maxTouchPoints = 0) {
    vi.stubGlobal('navigator', { ...navigator, userAgent, maxTouchPoints });
}

const links = () => screen.queryAllByRole('link').map((link) => [link.textContent, link.getAttribute('href')]);

describe('the field app on the landing page, by device', () => {
    afterEach(() => vi.unstubAllGlobals());

    it('tells an iPhone, an iPad (a Mac with touch), Android and a computer apart', () => {
        expect(deviceKind(IPHONE)).toBe('ios');
        expect(deviceKind(MAC, 5)).toBe('ios');
        expect(deviceKind(MAC, 0)).toBe('desktop');
        expect(deviceKind(ANDROID)).toBe('android');
    });

    it('gives Android the APK first and the web app second', () => {
        onDevice(ANDROID);
        render(<AppSection copy={LANDING_COPY.ar.appSection} appLabels={LANDING_COPY.ar.app} appDownloadUrl="/app/download" />);

        expect(links().slice(0, 2)).toEqual([['تحميل التطبيق', '/app/download'], ['افتح التطبيق من المتصفح', '/app/company']]);
    });

    it('never offers an iPhone the APK: only the web app and how to keep it on the home screen', () => {
        onDevice(IPHONE);
        render(<AppSection copy={LANDING_COPY.ar.appSection} appLabels={LANDING_COPY.ar.app} appDownloadUrl="/app/download" />);

        expect(links().map(([, href]) => href)).not.toContain('/app/download');
        expect(screen.getByRole('link', { name: 'افتح التطبيق' }).getAttribute('href')).toBe('/app/company');
        expect(screen.getByText(/إضافة إلى الشاشة الرئيسية/)).toBeTruthy();
    });

    it('gives a computer both, and only the web app while no release is out', () => {
        onDevice(MAC);
        const { rerender } = render(<AppSection copy={LANDING_COPY.ar.appSection} appLabels={LANDING_COPY.ar.app} appDownloadUrl="/app/download" />);
        expect(links().slice(0, 2).map(([, href]) => href)).toEqual(['/app/download', '/app/company']);

        rerender(<AppSection copy={LANDING_COPY.ar.appSection} appLabels={LANDING_COPY.ar.app} />);
        expect(links().map(([, href]) => href)).not.toContain('/app/download');
        expect(screen.getByRole('link', { name: 'افتح التطبيق من المتصفح' }).getAttribute('href')).toBe('/app/company');
    });
});
