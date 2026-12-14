import { useState } from 'react';
import { useForm, usePage } from '@inertiajs/react';
import PlatformLayout, { standalone } from '@/Components/Platform/PlatformLayout';
import AuditLines from '@/Components/Platform/AuditLines';
import { ChoiceSelect, ConfirmDialog, Notice, PrimaryKey, StatusPill, TextInput } from '@/Components/UI';
import { STATUS_TONES } from './Index';

/**
 * One company: its addresses and dates, its status (suspend, resume,
 * cancel) and its plan, and what the panel did to it lately.
 */
export default function CompanyShow({ company, plans, statuses, audit }) {
    const { admin } = usePage().props;
    const statusForm = useForm({ status: company.status });
    const planForm = useForm({
        plan_id: company.plan?.id ? String(company.plan.id) : '',
        starts_at: company.startsAt ?? new Date().toISOString().slice(0, 10),
        ends_at: company.endsAt ?? '',
        trial_ends_at: company.trialEndsAt ?? '',
    });
    const [confirming, setConfirming] = useState(false);
    const closes = ['suspended', 'cancelled'].includes(statusForm.data.status) && statusForm.data.status !== company.status;

    function saveStatus() {
        setConfirming(false);
        statusForm.put(`/panel/companies/${company.id}/status`, { preserveScroll: true });
    }

    return (
        <PlatformLayout title={company.name} description={<bdi dir="ltr">{company.id}</bdi>} actions={<StatusPill tone={STATUS_TONES[company.status]} label={company.statusLabel} />}>
            {company.installDefaults && (
                <Notice tone="info" className="mb-4">هذه هي النسخة المنقولة (install_defaults): تعمل دون حدود خطة مهما كانت خطتها.</Notice>
            )}
            <div className="sp-grid">
                <section className="sp-card" aria-labelledby="company-facts">
                    <h2 id="company-facts">البيانات</h2>
                    <dl className="sp-facts">
                        <div><dt>العناوين</dt><dd>{company.domains.map((domain) => <bdi key={domain} dir="ltr" className="block">{domain}</bdi>)}</dd></div>
                        <div><dt>أُنشئت</dt><dd><bdi dir="ltr">{company.createdAt ?? '—'}</bdi></dd></div>
                        <div><dt>الخطة</dt><dd>{company.plan?.name ?? 'دون خطة (دون حدود)'}</dd></div>
                        <div><dt>تنتهي</dt><dd><bdi dir="ltr">{company.endsAt ?? '—'}</bdi></dd></div>
                        <div><dt>نهاية التجربة</dt><dd><bdi dir="ltr">{company.trialEndsAt ?? '—'}</bdi></dd></div>
                    </dl>
                </section>

                {admin.can.companies && (
                    <section className="sp-card" aria-labelledby="company-status">
                        <h2 id="company-status">الحالة</h2>
                        <p className="sp-muted mb-3">الشركة الموقوفة أو الملغاة لا تُفتح عناوينها ولا تعمل مهامها، وتبقى بياناتها كما هي.</p>
                        <div className="sp-field">
                            <label htmlFor="status">حالة الشركة</label>
                            <ChoiceSelect id="status" name="status" value={statusForm.data.status} onChange={(event) => statusForm.setData('status', event.target.value)}>
                                {statuses.map((status) => <option key={status.value} value={status.value}>{status.label}</option>)}
                            </ChoiceSelect>
                        </div>
                        <div className="sp-actions">
                            <PrimaryKey type="button" disabled={statusForm.processing || statusForm.data.status === company.status} onClick={() => (closes ? setConfirming(true) : saveStatus())}>
                                حفظ الحالة
                            </PrimaryKey>
                        </div>
                    </section>
                )}

                {admin.can.billing && (
                    <section className="sp-card" aria-labelledby="company-plan">
                        <h2 id="company-plan">الخطة</h2>
                        <form
                            onSubmit={(event) => {
                                event.preventDefault();
                                planForm.put(`/panel/companies/${company.id}/plan`, { preserveScroll: true });
                            }}
                            className="sp-stack"
                        >
                            <div className="sp-field">
                                <label htmlFor="plan_id">الخطة</label>
                                <ChoiceSelect id="plan_id" name="plan_id" value={planForm.data.plan_id} onChange={(event) => planForm.setData('plan_id', event.target.value)}>
                                    <option value="">دون خطة (دون حدود)</option>
                                    {plans.map((plan) => <option key={plan.id} value={String(plan.id)}>{plan.name}</option>)}
                                </ChoiceSelect>
                                {planForm.errors.plan_id && <p className="sp-error">{planForm.errors.plan_id}</p>}
                            </div>
                            <div className="sp-grid sp-grid-3">
                                <DateField form={planForm} name="starts_at" label="تبدأ" />
                                <DateField form={planForm} name="ends_at" label="تنتهي" />
                                <DateField form={planForm} name="trial_ends_at" label="نهاية التجربة" />
                            </div>
                            <div className="sp-actions">
                                <PrimaryKey disabled={planForm.processing}>حفظ الخطة</PrimaryKey>
                            </div>
                        </form>
                    </section>
                )}

                {audit && (
                    <section className="sp-card sp-table-wrap" aria-labelledby="company-audit">
                        <h2 id="company-audit">آخر ما جرى</h2>
                        <AuditLines lines={audit} compact />
                    </section>
                )}
            </div>

            <ConfirmDialog
                show={confirming}
                tone="danger"
                icon="lock"
                title={`إغلاق ${company.name}؟`}
                message="لن يستطيع أحد من الشركة الدخول، ولن تعمل مهامها حتى تُعاد نشطة. بياناتها تبقى."
                confirmLabel="نعم، أغلق الشركة"
                onConfirm={saveStatus}
                onCancel={() => setConfirming(false)}
            />
        </PlatformLayout>
    );
}

function DateField({ form, name, label }) {
    return (
        <div className="sp-field">
            <label htmlFor={name}>{label}</label>
            <TextInput id={name} name={name} type="date" dir="ltr" value={form.data[name]} onChange={(event) => form.setData(name, event.target.value)} />
            {form.errors[name] && <p className="sp-error">{form.errors[name]}</p>}
        </div>
    );
}

CompanyShow.layout = standalone;
