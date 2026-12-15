import { render } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { BankMark, PaymentKindIcon, bankKind } from '@/Components/Finance/Banks';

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

    it("marks a bank by its kind and names it in the tile's title", () => {
        const { container } = render(<BankMark bank="جوال باي" />);

        expect(container.firstChild.dataset.kind).toBe('wallet');
        expect(container.firstChild.getAttribute('title')).toBe('محفظة إلكترونية');
    });
});
