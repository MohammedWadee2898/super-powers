import { render } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { BankMark, PaymentKindIcon, bankKind } from '@/Components/Finance/Banks';
import { setPage } from './inertia.jsx';

describe('payment method icons', () => {
    it.each([
        ['بنك فلسطين', 'bank'],
        ['البنك الإسلامي العربي', 'bank'],
        ['جوال باي', 'wallet'],
        ['محفظة بالباي', 'wallet'],
        ['PalPay', 'wallet'],
        ['', 'bank'],
    ])('treats %j as a %s', (name, kind) => {
        expect(bankKind(name)).toBe(kind);
    });

    it('draws each kind with its own icon and no image', () => {
        const drawn = ['cash', 'bank', 'wallet'].map((kind) => {
            const { container } = render(<PaymentKindIcon kind={kind} />);
            const tile = container.firstChild;
            expect(tile.dataset.kind).toBe(kind);
            expect(container.querySelector('img')).toBeNull();

            return tile.querySelector('svg').innerHTML;
        });

        expect(new Set(drawn).size).toBe(3);
    });

    it("marks a bank by the kind the company set, over its name's guess, and names it in the tile's title", () => {
        setPage({ props: { paymentOptions: { banks: [{ name: 'وطني موبايل', kind: 'wallet' }, { name: 'جوال باي', kind: 'bank' }] } } });

        const wallet = render(<BankMark bank="وطني موبايل" />).container.firstChild;
        const bank = render(<BankMark bank="جوال باي" />).container.firstChild;
        const unknown = render(<BankMark bank="محفظة قديمة" />).container.firstChild;

        expect([wallet.dataset.kind, bank.dataset.kind, unknown.dataset.kind]).toEqual(['wallet', 'bank', 'wallet']);
        expect(wallet.getAttribute('title')).toBe('محفظة إلكترونية');
    });
});
