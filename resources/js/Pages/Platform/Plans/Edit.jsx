import { useForm } from '@inertiajs/react';
import PlatformLayout, { standalone } from '@/Components/Platform/PlatformLayout';
import { CheckBox, ChoiceSelect, PrimaryKey, SecondaryKey, Switch, TextArea, TextInput } from '@/Components/UI';

/**
 * A plan's form (a new plan when `plan` is null): name, description, price
 * and period, the limits (empty for none), the features, the order, and
 * whether the landing page shows it as «most requested».
 */
export default function PlanEdit({ plan, features, periods }) {
    const form = useForm({
        name: plan?.name ?? '',
        description: plan?.description ?? '',
        price: plan?.price ?? '',
        currency: plan?.currency ?? '',
        billing_period: plan?.billing_period ?? 'monthly',
        max_subscriptions: plan?.max_subscriptions ?? '',
        max_branches: plan?.max_branches ?? '',
        max_users: plan?.max_users ?? '',
        features: plan?.features ?? [],
        sort_order: plan?.sort_order ?? 1,
        show_on_landing: plan?.show_on_landing ?? false,
        highlighted: plan?.highlighted ?? false,
    });

    function submit(event) {
        event.preventDefault();
        form.transform((data) => ({ ...data, price: data.price === '' ? null : data.price }));
        plan ? form.put(`/panel/plans/${plan.id}`) : form.post('/panel/plans');
    }

    function toggleFeature(value, on) {
        form.setData('features', on ? [...form.data.features, value] : form.data.features.filter((feature) => feature !== value));
    }

    const error = (name) => form.errors[name] && <p className="sp-error" role="alert">{form.errors[name]}</p>;
    const field = (name, label, props = {}, hint = null) => (
        <div className="sp-field">
            <label htmlFor={name}>{label}</label>
            <TextInput id={name} name={name} value={form.data[name] ?? ''} onChange={(event) => form.setData(name, event.target.value)} {...props} />
            {hint && <small>{hint}</small>}
            {error(name)}
        </div>
    );

    return (
        <PlatformLayout title={plan ? `تعديل ${plan.name}` : 'خطة جديدة'}>
            <form onSubmit={submit} className="sp-stack">
                <section className="sp-card" aria-labelledby="plan-offer">
                    <h2 id="plan-offer">العرض</h2>
                    <div className="sp-grid">
                        {field('name', 'اسم الخطة', { required: true })}
                        <div className="sp-field">
                            <label htmlFor="billing_period">مدة الفوترة</label>
                            <ChoiceSelect id="billing_period" name="billing_period" value={form.data.billing_period} onChange={(event) => form.setData('billing_period', event.target.value)}>
                                {periods.map((period) => <option key={period.value} value={period.value}>{period.label}</option>)}
                            </ChoiceSelect>
                            {error('billing_period')}
                        </div>
                        {field('price', 'السعر', { type: 'number', min: 0, step: '0.01', dir: 'ltr' }, 'اتركه فارغاً ليظهر «السعر عند الطلب».')}
                        {field('currency', 'العملة', { dir: 'ltr', maxLength: 8 })}
                    </div>
                    <div className="sp-field mt-4">
                        <label htmlFor="description">الوصف</label>
                        <TextArea id="description" name="description" rows={2} value={form.data.description} onChange={(event) => form.setData('description', event.target.value)} />
                        {error('description')}
                    </div>
                </section>

                <section className="sp-card" aria-labelledby="plan-limits">
                    <h2 id="plan-limits">الحدود</h2>
                    <p className="sp-muted mb-3">تُفحص عند إضافة مشترك أو فرع أو مستخدم، ولا تُعطّل ما هو موجود. اترك الحد فارغاً ليكون غير محدود.</p>
                    <div className="sp-grid sp-grid-3">
                        {field('max_subscriptions', 'المشتركون (العدادات)', { type: 'number', min: 1, dir: 'ltr' })}
                        {field('max_branches', 'الفروع', { type: 'number', min: 1, dir: 'ltr' })}
                        {field('max_users', 'المستخدمون', { type: 'number', min: 1, dir: 'ltr' })}
                    </div>
                </section>

                <section className="sp-card" aria-labelledby="plan-features">
                    <h2 id="plan-features">الميزات</h2>
                    <div className="sp-grid">
                        {features.map((feature) => (
                            <CheckBox key={feature.value} name="features[]" value={feature.value} checked={form.data.features.includes(feature.value)} onChange={(event) => toggleFeature(feature.value, event.target.checked)}>
                                {feature.label}
                            </CheckBox>
                        ))}
                    </div>
                    {error('features')}
                </section>

                <section className="sp-card" aria-labelledby="plan-landing">
                    <h2 id="plan-landing">صفحة الهبوط</h2>
                    <div className="sp-grid sp-grid-3">
                        <Switch id="show_on_landing" label="تظهر في صفحة الهبوط" checked={form.data.show_on_landing} onChange={(value) => form.setData('show_on_landing', value)} />
                        <Switch id="highlighted" label="الأكثر طلباً" checked={form.data.highlighted} onChange={(value) => form.setData('highlighted', value)} />
                        {field('sort_order', 'الترتيب', { type: 'number', min: 0, dir: 'ltr', required: true })}
                    </div>
                    {error('show_on_landing')}
                </section>

                <div className="sp-actions">
                    <PrimaryKey disabled={form.processing}>{plan ? 'حفظ الخطة' : 'إضافة الخطة'}</PrimaryKey>
                    <SecondaryKey onClick={() => window.history.back()}>إلغاء</SecondaryKey>
                </div>
            </form>
        </PlatformLayout>
    );
}

PlanEdit.layout = standalone;
