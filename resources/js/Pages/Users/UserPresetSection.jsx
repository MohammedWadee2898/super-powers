import { useState } from 'react';
import { router } from '@inertiajs/react';
import FormField from '@/Components/Form/FormField';
import FormSection from '@/Components/Form/FormSection';
import { ChoiceSelect, ConfirmDialog, SecondaryKey } from '@/Components/UI';

/**
 * «تطبيق صلاحيات النوع»: gives the employee a built-in permission set (the one
 * their user type stands for, or another picked here). It replaces the
 * permissions the signed-in user may hand on; the rest stay, and everything
 * remains editable in Settings → Permissions.
 */
export default function UserPresetSection({ userId, presets, typePreset }) {
    const [preset, setPreset] = useState(typePreset ?? presets[0]?.value ?? '');
    const [confirming, setConfirming] = useState(false);
    const [busy, setBusy] = useState(false);
    const label = presets.find((option) => option.value === preset)?.label;

    if (presets.length === 0) {
        return null;
    }

    function apply() {
        router.post(`/users/${userId}/apply-preset`, { preset }, {
            preserveScroll: true,
            onStart: () => setBusy(true),
            onFinish: () => { setBusy(false); setConfirming(false); },
        });
    }

    return (
        <FormSection icon="shield" title="صلاحيات النوع" description="مجموعة صلاحيات جاهزة تناسب نوع الموظف، تُعدَّل بعدها من الإعدادات ← الصلاحيات" columns={2}>
            <FormField id="permission_preset" label="المجموعة" hint={typePreset ? 'اخترنا المجموعة المطابقة لنوع المستخدم، ويمكنك اختيار غيرها.' : 'لا توجد مجموعة مطابقة لاسم النوع؛ اختر واحدة.'}>
                <ChoiceSelect id="permission_preset" className="block w-full" value={preset} onChange={(event) => setPreset(event.target.value)}>
                    {presets.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
                </ChoiceSelect>
            </FormField>
            <div className="flex items-end">
                <SecondaryKey type="button" onClick={() => setConfirming(true)} disabled={busy || !preset}>تطبيق صلاحيات النوع</SecondaryKey>
            </div>
            <ConfirmDialog
                show={confirming}
                onConfirm={apply}
                onCancel={() => setConfirming(false)}
                title="تطبيق صلاحيات النوع؟"
                message={`ستحل مجموعة «${label}» محل الصلاحيات التي يمكنك منحها لهذا الموظف الآن. يمكنك تعديلها بعد ذلك.`}
                confirmLabel="نعم، طبّق"
                icon="shield"
                tone="warning"
            />
        </FormSection>
    );
}
