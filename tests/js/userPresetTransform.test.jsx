import { describe, expect, it } from 'vitest';
import { presetTransform } from '@/Pages/Users/UserForm';

describe('presetTransform', () => {
    const presets = { 7: { value: 'collector', label: 'محصّل', permissions: 3 } };
    const send = presetTransform(presets);

    it('asks for the preset only when its switch was shown and left on', () => {
        expect(send({ user_type_id: '7', apply_preset: true, company_wide: false }).apply_preset).toBe(true);
        expect(send({ user_type_id: '7', apply_preset: false, company_wide: false }).apply_preset).toBe(false);
    });

    it('does not grant a preset for a type whose switch was not shown or a company-wide account', () => {
        expect(send({ user_type_id: '9', apply_preset: true, company_wide: false }).apply_preset).toBe(false);
        expect(send({ user_type_id: '7', apply_preset: true, company_wide: true }).apply_preset).toBe(false);
    });

    it('leaves an edit form (no apply_preset field) untouched', () => {
        const data = { user_type_id: '7' };
        expect(send(data)).toBe(data);
    });
});
