import { useState } from 'react';
import { router } from '@inertiajs/react';
import FormField from '@/Components/Form/FormField';
import FormSection from '@/Components/Form/FormSection';
import { ChoiceSelect, ConfirmDialog, SecondaryKey } from '@/Components/UI';

/**
 * «تطبيق صلاحيات النوع»: gives the employee a built-in permission set (the one
 * their user type stands for, or another picked here). It adds to what they
 * hold. «استبدال» also takes back what the set lacks, after a window that
 * lists exactly what goes (and warns that staff who received it from them lose
 * it too); managing permissions and audit access are never taken. Everything
 * stays editable in Settings → Permissions.
 */
export default function UserPresetSection({ userId, presets, typePreset, removals = {} }) {
    const [preset, setPreset] = useState(typePreset ?? presets[0]?.value ?? '');
    const [confirming, setConfirming] = useState(null);
    const [busy, setBusy] = useState(false);
    const label = presets.find((option) => option.value === preset)?.label;
    const removed = removals[preset] ?? [];

    if (presets.length === 0) {
        return null;
    }

    function apply(mode) {
        router.post(`/users/${userId}/apply-preset`, { preset, mode }, {
            preserveScroll: true,
            onStart: () => setBusy(true),
            onFinish: () => { setBusy(false); setConfirming(null); },
        });
    }

    return (
        <FormSection icon="shield" title="صلاحيات النوع" description="مجموعة صلاحيات جاهزة تناسب نوع الموظف، تُعدَّل بعدها من الإعدادات ← الصلاحيات" columns={2}>
            <FormField id="permission_preset" label="المجموعة" hint={typePreset ? 'اخترنا المجموعة المطابقة لنوع المستخدم، ويمكنك اختيار غيرها.' : 'لا توجد مجموعة مطابقة لاسم النوع؛ اختر واحدة.'}>
                <ChoiceSelect id="permission_preset" className="block w-full" value={preset} onChange={(event) => setPreset(event.target.value)}>
                    {presets.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
                </ChoiceSelect>
            </FormField>
            <div className="flex flex-wrap items-end gap-2">
                <SecondaryKey type="button" onClick={() => setConfirming('merge')} disabled={busy || !preset}>تطبيق صلاحيات النوع</SecondaryKey>
                <SecondaryKey type="button" onClick={() => setConfirming('replace')} disabled={busy || !preset}>استبدال</SecondaryKey>
            </div>
            <ConfirmDialog
                show={confirming === 'merge'}
                onConfirm={() => apply('merge')}
                onCancel={() => setConfirming(null)}
                title="تطبيق صلاحيات النوع؟"
                message={`ستُضاف صلاحيات مجموعة «${label}» إلى ما يملكه الموظف الآن، دون سحب أي صلاحية منه.`}
                confirmLabel="نعم، أضف"
                icon="shield"
            />
            <ConfirmDialog
                show={confirming === 'replace'}
                onConfirm={() => apply('replace')}
                onCancel={() => setConfirming(null)}
                title="استبدال الصلاحيات؟"
                message={removed.length > 0
                    ? `ستحل مجموعة «${label}» محل صلاحياته الحالية، وستُسحب منه هذه الصلاحيات، ومن الموظفين الذين حصلوا عليها عن طريقه:`
                    : `ستُطبَّق مجموعة «${label}»، ولا توجد صلاحيات ستُسحب منه.`}
                confirmLabel="نعم، استبدل"
                icon="shield"
                tone="danger"
            >
                {removed.length > 0 && <ul className="list-disc ps-4 text-start">{removed.map((name) => <li key={name}>{name}</li>)}</ul>}
            </ConfirmDialog>
        </FormSection>
    );
}
