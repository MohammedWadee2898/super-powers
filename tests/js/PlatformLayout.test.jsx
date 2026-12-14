import { render, screen, within } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import PlatformLayout from '@/Components/Platform/PlatformLayout';
import LandingFooter from '@/Components/Landing/LandingFooter';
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

describe('the landing footer', () => {
    it('offers the field app only when a release is out', () => {
        const { rerender } = render(<LandingFooter copy={LANDING_COPY.ar} platform={platform} />);
        expect(screen.queryByRole('link', { name: /حمّل تطبيق الهاتف/ })).toBeNull();

        rerender(<LandingFooter copy={LANDING_COPY.ar} platform={platform} appDownloadUrl="/app/download" />);
        expect(screen.getByRole('link', { name: /حمّل تطبيق الهاتف/ }).getAttribute('href')).toBe('/app/download');
    });
});
