import { useEffect, useMemo, useRef } from 'react';
import { Head, useForm, usePage } from '@inertiajs/react';
import SettingsLayout from '@/Layouts/SettingsLayout';
import PageHeader from '@/Components/PageHeader';
import InputError from '@/Components/UI/InputError';
import Icon from '@/Components/UI/Icon';
import { SaveButton, SettingRow, SettingsSection } from '@/Components/Settings/SettingsKit';
import { SecondaryKey, TextInput } from '@/Components/UI';
import './Appearance.css';

/** A chosen file as an address the page can show, released when it changes. */
function useFileUrl(file) {
    const url = useMemo(() => (file ? URL.createObjectURL(file) : null), [file]);

    useEffect(() => () => url && URL.revokeObjectURL(url), [url]);

    return url;
}

/**
 * The company's name and logo (Super Admin): the only part of the look a
 * company sets. They show in the top bar, on the sign-in page, on receipts
 * and on printouts. Colours, fonts and the design are Super Powers' own,
 * the same for every company.
 */
export default function Appearance({ profile, logoRules }) {
    const { brand } = usePage().props;
    const form = useForm({ name: profile.name ?? '', nameEnglish: profile.nameEnglish ?? '', logo: null, remove_logo: false });
    const { data } = form;
    const fileInput = useRef(null);
    const chosen = useFileUrl(data.logo);
    const shown = chosen ?? (data.remove_logo ? null : brand.logo);
    const types = logoRules.types.filter((type) => type !== 'jpeg').map((type) => type.toUpperCase()).join(' أو ');

    function pickFile(file) {
        form.setData({ ...data, logo: file ?? null, remove_logo: false });
    }

    function undoFile() {
        pickFile(null);
        fileInput.current.value = '';
    }

    function save(event) {
        event.preventDefault();
        form.post('/settings/appearance', {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                form.setDefaults({ name: data.name, nameEnglish: data.nameEnglish, logo: null, remove_logo: false });
                form.reset('logo', 'remove_logo');
                fileInput.current.value = '';
            },
        });
    }

    return (
        <SettingsLayout header={<PageHeader title="اسم الشركة وشعارها" info="يظهران في الشريط العلوي وشاشة الدخول والإيصالات والمطبوعات، ليعرف المشترك لمن يدفع. ألوان الواجهة وخطوطها وتصميمها هوية Super Powers الثابتة لكل الشركات." />}>
            <Head title="اسم الشركة وشعارها" />
            <form onSubmit={save} className="gl-set-page">
                <SettingsSection id="company-name" icon="building" title="اسم الشركة" description="كما يراه المشتركون في الإيصالات والمطبوعات وشاشة الدخول.">
                    <SettingRow label="اسم الشركة" htmlFor="brand-name">
                        <TextInput id="brand-name" className="w-full" value={data.name} onChange={(event) => form.setData('name', event.target.value)} maxLength={150} required />
                        <InputError message={form.errors.name} className="mt-2" />
                    </SettingRow>
                    <SettingRow label="الاسم بالإنجليزية" hint="اختياري، يظهر تحت الاسم." htmlFor="brand-name-en">
                        <TextInput id="brand-name-en" dir="ltr" className="w-full" value={data.nameEnglish} onChange={(event) => form.setData('nameEnglish', event.target.value)} maxLength={150} />
                        <InputError message={form.errors.nameEnglish} className="mt-2" />
                    </SettingRow>
                </SettingsSection>

                <SettingsSection id="company-logo" icon="camera" tone="clr" title="الشعار" description={`صورة واحدة صغيرة: ${types}، حتى ${logoRules.maxKilobytes} كيلوبايت و${logoRules.maxPixels}×${logoRules.maxPixels} بكسل. في الوضع الداكن يظهر على خلفية فاتحة.`}>
                    <div className="ap-logo">
                        <div className="ap-logo-previews">
                            <figure className="ap-logo-figure">
                                <div className="ap-logo-frame">{shown ? <img src={shown} alt="الشعار على خلفية فاتحة" /> : <span className="ap-logo-empty">الشعار الافتراضي</span>}</div>
                                <figcaption>فاتح</figcaption>
                            </figure>
                            <figure className="ap-logo-figure">
                                <div className="ap-logo-frame dark">{shown ? <img src={shown} alt="الشعار على خلفية داكنة" className="brand-logo" /> : <span className="ap-logo-empty">الشعار الافتراضي</span>}</div>
                                <figcaption>داكن</figcaption>
                            </figure>
                        </div>
                        <div className="ap-logo-actions">
                            <input ref={fileInput} type="file" accept="image/png,image/jpeg,image/webp" className="sr-only" aria-label="ملف الشعار" onChange={(event) => pickFile(event.target.files?.[0])} />
                            <SecondaryKey onClick={() => fileInput.current?.click()}>
                                <Icon name="arrow-up" className="h-4 w-4" />
                                {profile.hasOwnLogo || data.logo ? 'تغيير الشعار' : 'رفع شعار'}
                            </SecondaryKey>
                            {data.logo && <SecondaryKey onClick={undoFile}>تراجع</SecondaryKey>}
                            {profile.hasOwnLogo && !data.logo && (
                                <SecondaryKey onClick={() => form.setData('remove_logo', !data.remove_logo)}>
                                    {data.remove_logo ? 'إبقاء الشعار' : 'إزالة الشعار'}
                                </SecondaryKey>
                            )}
                        </div>
                        <InputError message={form.errors.logo} />
                    </div>
                </SettingsSection>

                <div className="gl-set-actions">
                    <SaveButton processing={form.processing} isDisabled={!form.isDirty}>حفظ الاسم والشعار</SaveButton>
                </div>
            </form>
        </SettingsLayout>
    );
}
