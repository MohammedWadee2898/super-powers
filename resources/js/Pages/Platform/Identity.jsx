import { useEffect, useMemo, useRef } from 'react';
import { useForm, usePage } from '@inertiajs/react';
import PlatformLayout, { standalone } from '@/Components/Platform/PlatformLayout';
import Icon from '@/Components/UI/Icon';
import { PrimaryKey, SecondaryKey, TextInput } from '@/Components/UI';

const LOGOS = [
    { key: 'main', label: 'الشعار', hint: 'على الخلفيات الفاتحة.' },
    { key: 'light', label: 'الشعار الفاتح', hint: 'على الشريط الكحلي والوضع الداكن.', dark: true },
    { key: 'icon', label: 'الأيقونة', hint: 'أيقونة المتصفح، مربعة.' },
];

/**
 * The platform's own name and logos, as the landing page and this panel
 * show them. Logos are PNG, JPG or WebP up to 1 MB; a logo left empty keeps
 * the current one.
 */
export default function PlatformIdentity() {
    const { platform } = usePage().props;
    const form = useForm({ name: platform.name, nameEnglish: platform.nameEnglish, tagline: platform.tagline ?? '', logos: {} });

    function submit(event) {
        event.preventDefault();
        form.post('/panel/identity', { forceFormData: true, preserveScroll: true, onSuccess: () => form.setData('logos', {}) });
    }

    const field = (name, label, props = {}) => (
        <div className="sp-field">
            <label htmlFor={name}>{label}</label>
            <TextInput id={name} name={name} value={form.data[name]} onChange={(event) => form.setData(name, event.target.value)} {...props} />
            {form.errors[name] && <p className="sp-error" role="alert">{form.errors[name]}</p>}
        </div>
    );

    return (
        <PlatformLayout title="هوية المنصة" description="الاسم والشعار في صفحة الهبوط ولوحة المنصة.">
            <form onSubmit={submit} className="sp-stack">
                <section className="sp-card" aria-labelledby="identity-names">
                    <h2 id="identity-names">الاسم</h2>
                    <div className="sp-grid sp-grid-3">
                        {field('name', 'الاسم', { required: true })}
                        {field('nameEnglish', 'الاسم بالإنجليزية', { required: true, dir: 'ltr' })}
                        {field('tagline', 'السطر التعريفي')}
                    </div>
                </section>
                <section className="sp-card" aria-labelledby="identity-logos">
                    <h2 id="identity-logos">الشعارات</h2>
                    <div className="sp-grid sp-grid-3">
                        {LOGOS.map((logo) => (
                            <LogoSlot
                                key={logo.key}
                                logo={logo}
                                current={platform.logos[logo.key]}
                                file={form.data.logos[logo.key] ?? null}
                                error={form.errors[`logos.${logo.key}`]}
                                onFile={(file) => form.setData('logos', { ...form.data.logos, [logo.key]: file })}
                            />
                        ))}
                    </div>
                </section>
                <div className="sp-actions">
                    <PrimaryKey disabled={form.processing}>حفظ الهوية</PrimaryKey>
                </div>
            </form>
        </PlatformLayout>
    );
}

/** One logo: the current one (or the file chosen, before it is saved) and the key to choose another. */
function LogoSlot({ logo, current, file, error, onFile }) {
    const input = useRef(null);
    const chosen = useMemo(() => (file ? URL.createObjectURL(file) : null), [file]);

    useEffect(() => () => chosen && URL.revokeObjectURL(chosen), [chosen]);

    return (
        <div className="sp-field">
            <span>{logo.label}</span>
            <div className="sp-logo-preview" data-dark={logo.dark || undefined}>
                <img src={chosen ?? current} alt={logo.label} />
            </div>
            <input ref={input} type="file" accept="image/png,image/jpeg,image/webp" className="sr-only" aria-label={`ملف ${logo.label}`} onChange={(event) => onFile(event.target.files?.[0] ?? null)} />
            <SecondaryKey onClick={() => input.current?.click()}>
                <Icon name="arrow-up" className="h-4 w-4" />
                {file ? 'تغيير' : 'رفع صورة'}
            </SecondaryKey>
            <small>{logo.hint}</small>
            {error && <p className="sp-error" role="alert">{error}</p>}
        </div>
    );
}

PlatformIdentity.layout = standalone;
