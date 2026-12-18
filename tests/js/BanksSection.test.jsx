import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import BanksSection from '@/Pages/Settings/BanksSection';
import { submissions } from './inertia.jsx';

describe('the banks settings', () => {
    it("guesses a new one's kind from its name until the kind is chosen, and saves the choice", async () => {
        const user = userEvent.setup();
        render(<BanksSection banks={[]} storeUrl="/settings/banks" />);

        await user.click(screen.getByRole('button', { name: /إضافة بنك أو محفظة/ }));
        await user.type(screen.getByRole('textbox', { name: /الاسم/ }), 'محفظة النور');
        expect(screen.getByRole('radio', { name: 'محفظة إلكترونية' }).getAttribute('aria-checked')).toBe('true');

        await user.click(screen.getByRole('radio', { name: 'بنك' }));
        await user.type(screen.getByRole('textbox', { name: /الاسم/ }), ' باي');
        expect(screen.getByRole('radio', { name: 'بنك' }).getAttribute('aria-checked')).toBe('true');

        await user.click(screen.getByRole('button', { name: /^حفظ/ }));
        await user.click(screen.getByRole('button', { name: 'نعم، أضف' }));
        expect(submissions.at(-1)).toMatchObject({ method: 'post', url: '/settings/banks', data: { name: 'محفظة النور باي', kind: 'bank' } });
    });

    it('lists each bank with its kind', () => {
        render(<BanksSection storeUrl="/settings/banks" banks={[{ id: 1, name: 'وطني موبايل', kind: 'wallet', is_receiver: true, is_sender: true, is_active: true, updateUrl: '/settings/banks/1' }]} />);

        expect(screen.getByText('محفظة إلكترونية')).toBeTruthy();
        expect(document.querySelector('.gl-kind-icon').dataset.kind).toBe('wallet');
    });
});
