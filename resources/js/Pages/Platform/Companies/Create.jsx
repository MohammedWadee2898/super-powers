import { useForm } from '@inertiajs/react';
import PlatformLayout, { standalone } from '@/Components/Platform/PlatformLayout';
import { ChoiceSelect, Notice, PrimaryKey, SecondaryKey, SegmentedChoice, TextInput } from '@/Components/UI';

/**
 * A new company: its name, code and address, its first Super Admin, then
 * its plan, status and duration. It is prepared in the background; the
 * next page shows how it goes and, once ready, the sign-in to send it.
 */
export default function CompanyCreate({ plans, subdomainBase, fromRequest }) {
    const form = useForm({
        name: fromRequest?.company_name ?? '',
        code: '',
        domain: '',
        database_name: '',
        admin_username: 'admin',
        admin_name: fromRequest?.contact_name ?? '',
        plan_id: fromRequest?.plan_id ? String(fromRequest.plan_id) : '',
        status: 'trial',
        trial_days: '14',
        months: '',
        signup_request_id: fromRequest?.id ?? '',
    });

    function submit(event) {
        event.preventDefault();
        form.post('/panel/companies');
    }

    const field = (name, label, props = {}, hint = null) => (
        <div className="sp-field">
            <label htmlFor={name}>{label}</label>
            <TextInput id={name} name={name} value={form.data[name]} onChange={(event) => form.setData(name, event.target.value)} {...props} />
            {hint && <small>{hint}</small>}
            {form.errors[name] && <p className="sp-error" role="alert">{form.errors[name]}</p>}
        </div>
    );

    return (
        <PlatformLayout title="شركة جديدة" description="تُجهَّز الشركة في الخلفية، ثم تظهر بيانات دخول مديرها مرة واحدة.">
            {fromRequest && <Notice tone="info" className="mb-4">من طلب الاشتراك رقم <bdi dir="ltr">{fromRequest.id}</bdi>: يُعلَّم الطلب «أصبح شركة» حين تجهز.</Notice>}
            <form onSubmit={submit} className="sp-stack">
                <section className="sp-card" aria-labelledby="company-data">
                    <h2 id="company-data">الشركة وعنوانها</h2>
                    <div className="sp-grid">
                        {field('name', 'اسم الشركة', { required: true })}
                        {field('code', 'رمز الشركة', { required: true, dir: 'ltr', spellCheck: false }, subdomainBase ? <>حروف إنجليزية صغيرة وأرقام وشرطات. عنوانها: <bdi dir="ltr">{form.data.code || 'code'}.{subdomainBase}</bdi></> : 'حروف إنجليزية صغيرة وأرقام وشرطات.')}
                        {field('domain', subdomainBase ? 'نطاق خاص (اختياري)' : 'النطاق', { dir: 'ltr', spellCheck: false, required: !subdomainBase }, subdomainBase ? 'اتركه فارغاً لاستخدام النطاق الفرعي.' : null)}
                        {field('database_name', 'قاعدة بيانات جاهزة (اختياري)', { dir: 'ltr', spellCheck: false }, 'اسم قاعدة فارغة أُنشئت من لوحة الاستضافة. اتركه فارغاً لتُنشأ تلقائياً.')}
                    </div>
                </section>

                <section className="sp-card" aria-labelledby="company-admin">
                    <h2 id="company-admin">مدير الشركة</h2>
                    <div className="sp-grid">
                        {field('admin_name', 'الاسم', { required: true })}
                        {field('admin_username', 'اسم المستخدم', { required: true, dir: 'ltr', spellCheck: false }, 'تُولَّد كلمة المرور وتظهر مرة واحدة بعد التجهيز.')}
                    </div>
                </section>

                <section className="sp-card" aria-labelledby="company-plan">
                    <h2 id="company-plan">الخطة والمدة</h2>
                    <div className="sp-grid">
                        <div className="sp-field">
                            <label htmlFor="plan_id">الخطة</label>
                            <ChoiceSelect id="plan_id" name="plan_id" value={form.data.plan_id} onChange={(event) => form.setData('plan_id', event.target.value)}>
                                <option value="">دون خطة (دون حدود)</option>
                                {plans.map((plan) => <option key={plan.id} value={String(plan.id)}>{plan.name}</option>)}
                            </ChoiceSelect>
                            {form.errors.plan_id && <p className="sp-error" role="alert">{form.errors.plan_id}</p>}
                        </div>
                        <div className="sp-field">
                            <span>الحالة</span>
                            <SegmentedChoice label="الحالة" value={form.data.status} onChange={(value) => form.setData('status', value)} options={[{ value: 'trial', label: 'تجربة' }, { value: 'active', label: 'نشطة' }]} />
                        </div>
                        {form.data.status === 'trial' && field('trial_days', 'أيام التجربة', { type: 'number', min: 1, max: 365, dir: 'ltr' })}
                        {field('months', 'المدة بالأشهر (اختياري)', { type: 'number', min: 1, max: 120, dir: 'ltr' }, 'اتركها فارغة لاشتراك مفتوح.')}
                    </div>
                </section>

                <div className="sp-actions">
                    <PrimaryKey disabled={form.processing}>إنشاء الشركة</PrimaryKey>
                    <SecondaryKey onClick={() => window.history.back()}>إلغاء</SecondaryKey>
                </div>
            </form>
        </PlatformLayout>
    );
}

CompanyCreate.layout = standalone;
