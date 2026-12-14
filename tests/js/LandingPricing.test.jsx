import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';
import PricingSection from '@/Components/Landing/PricingSection';
import { LANDING_COPY } from '@/Components/Landing/content';
import { whatsappLink } from '@/Components/Landing/whatsappLink';

const copy = LANDING_COPY.ar.pricing;
const plan = (id, order, extra = {}) => ({ id, name: `خطة ${id}`, description: '', price: null, currency: null, period: 'شهرياً', limits: [], features: [], featured: false, order, ...extra });

describe('the landing page plans', () => {
    it('shows the plans in their order, the featured one marked, a set price left to right', () => {
        render(<PricingSection copy={copy} onChoosePlan={() => {}} plans={[plan('d', 4), plan('a', 1, { price: '25', currency: '₪' }), plan('c', 3), plan('b', 2, { featured: true })]} />);

        const names = screen.getAllByText(/^خطة [a-d]$/).map((node) => node.textContent);
        expect(names).toEqual(['خطة a', 'خطة b', 'خطة c', 'خطة d']);
        expect(document.querySelector('.sp-plans').dataset.count).toBe('4');
        expect(screen.getAllByText(copy.featured)).toHaveLength(1);
        expect(screen.getByText('25 ₪').closest('bdi').getAttribute('dir')).toBe('ltr');
        expect(screen.getAllByText(copy.priceOnRequest)).toHaveLength(3);
    });

    it('fills the request with a plan chosen from its card', async () => {
        const choose = vi.fn();
        render(<PricingSection copy={copy} onChoosePlan={choose} plans={[plan('basic', 1), plan('advanced', 2)]} />);

        await userEvent.setup().click(screen.getAllByRole('button', { name: copy.choose })[1]);

        expect(choose).toHaveBeenCalledWith('advanced');
    });

    it('invites a request when no plan is published', () => {
        render(<PricingSection copy={copy} onChoosePlan={() => {}} plans={[]} />);

        expect(screen.getByText(copy.emptyTitle)).toBeTruthy();
        expect(screen.getByRole('button', { name: copy.emptyCta })).toBeTruthy();
        expect(document.querySelector('.sp-plans')).toBeNull();
    });
});

describe('the WhatsApp link', () => {
    const contact = LANDING_COPY.ar.contact;

    it('opens a chat with the configured number, prefilled with what was typed', () => {
        const link = whatsappLink('+970 599-000000', { company_name: 'مولدات النور', contact_name: '', phone: '0599', subscriber_count: '', note: '' }, { intro: contact.whatsappIntro, fields: contact.fields }, 'المتقدمة');
        const url = new URL(link);

        expect(url.origin + url.pathname).toBe('https://wa.me/970599000000');
        expect(url.searchParams.get('text')).toBe(`${contact.whatsappIntro}\nاسم الشركة: مولدات النور\nرقم الهاتف: 0599\nالخطة المطلوبة: المتقدمة`);
    });

    it('is absent while no number is configured', () => {
        expect(whatsappLink(null, {}, { intro: '', fields: contact.fields }, '')).toBeNull();
        expect(whatsappLink('', {}, { intro: '', fields: contact.fields }, '')).toBeNull();
    });
});
