import { useState } from 'react';
import { router, useForm, usePage } from '@inertiajs/react';
import PlatformLayout, { standalone } from '@/Components/Platform/PlatformLayout';
import AuditLines from '@/Components/Platform/AuditLines';
import { CheckBox, ChoiceSelect, ConfirmDialog, DangerKey, ListBody, ListCell, ListColumn, ListHeader, ListRow, ListTable, Notice, PayKey, PrimaryKey, SecondaryKey, StatusPill, TextInput, ViewKey, WhatsAppKey } from '@/Components/UI';
import DateInput from '@/Components/UI/DateInput';
import { daysPhrase, formatMoney } from '@/lib/format';
import { operationId } from '@/lib/disconnections';
import { StatePill, STATUS_TONES } from './Index';

/**
 * One company: its addresses, dates and where it stands in its subscription,
 * how the platform reaches it, its status (suspend, resume, cancel; an
 * archived one is brought back or deleted for good), its payments (each
 * extending its plan) and its plan, and what the panel did to it lately.
 */
export default function CompanyShow({ company, plans, statuses, paymentMethods, payments, undoHours, today, currency, audit }) {
    const { admin } = usePage().props;
    const archived = company.status === 'archived';
    const statusForm = useForm({ status: archived ? 'active' : company.status });
    const planForm = useForm({
        plan_id: company.plan?.id ? String(company.plan.id) : '',
        starts_at: company.startsAt ?? today,
        ends_at: company.endsAt ?? '',
        trial_ends_at: company.trialEndsAt ?? '',
    });
    const [confirming, setConfirming] = useState(false);
    const [deleting, setDeleting] = useState(false);
    const [archiveAsked, setArchiveAsked] = useState(false);
    const [archiving, setArchiving] = useState(false);
    const deleteForm = useForm({ code: '' });
    const closes = ['suspended', 'cancelled'].includes(statusForm.data.status) && statusForm.data.status !== company.status;
    const subscription = company.subscription;

    function saveStatus() {
        setConfirming(false);
        statusForm.put(`/panel/companies/${company.id}/status`, { preserveScroll: true });
    }

    function deleteCompany() {
        deleteForm.delete(`/panel/companies/${company.id}`, { preserveScroll: true, onFinish: () => setDeleting(false) });
    }

    return (
        <PlatformLayout
            title={company.name}
            description={<bdi dir="ltr">{company.id}</bdi>}
            actions={(
                <span className="sp-pills">
                    <StatusPill tone={STATUS_TONES[company.status]} label={company.statusLabel} />
                    <StatePill state={subscription?.state} />
                </span>
            )}
        >
            {company.installDefaults && (
                <Notice tone="info" className="mb-4">هذه هي النسخة المنقولة (install_defaults): تعمل دون حدود خطة مهما كانت خطتها.</Notice>
            )}
            {subscription && subscription.state !== 'active' && (
                <Notice tone={subscription.state === 'grace' ? 'danger' : 'warn'} className="mb-4" title={subscription.state === 'grace' ? 'انتهى الاشتراك — فترة سماح' : 'ينتهي الاشتراك قريبًا'}>
                    {subscription.state === 'grace'
                        ? <>انتهى يوم <bdi dir="ltr">{subscription.ends_on}</bdi>، وتُوقَف الشركة تلقائياً بعد <bdi dir="ltr">{subscription.grace_ends_on}</bdi> ما لم تُسجَّل دفعتها.</>
                        : <>{subscription.on_trial ? 'تنتهي التجربة' : 'تنتهي الخطة'} يوم <bdi dir="ltr">{subscription.ends_on}</bdi> ({daysPhrase(subscription.days_left)}).</>}
                    {company.whatsapp && <div className="mt-2"><WhatsAppKey href={company.whatsapp}>تذكير بواتساب</WhatsAppKey></div>}
                </Notice>
            )}
            {archived && (
                <Notice tone="warn" className="mb-4" title="شركة مؤرشفة">
                    الدخول إليها موقوف وبياناتها محفوظة، ومعها نسخة احتياطية أخيرة. سجّل دفعتها لإعادتها، أو أعدها نشطة، أو احذفها نهائياً.
                </Notice>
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
                        {company.suspendedAt && <div><dt>موقوفة منذ</dt><dd><bdi dir="ltr">{company.suspendedAt}</bdi></dd></div>}
                    </dl>
                </section>

                {admin.can.companies && <ContactCard company={company} />}

                {admin.can.companies && (
                    <section className="sp-card" aria-labelledby="company-status">
                        <h2 id="company-status">الحالة</h2>
                        <p className="sp-muted mb-3">الشركة الموقوفة أو الملغاة أو المؤرشفة لا تُفتح عناوينها ولا تعمل مهامها، وتبقى بياناتها كما هي.</p>
                        <div className="sp-field">
                            <label htmlFor="status">{archived ? 'إعادتها إلى' : 'حالة الشركة'}</label>
                            <ChoiceSelect id="status" name="status" value={statusForm.data.status} onChange={(event) => statusForm.setData('status', event.target.value)}>
                                {statuses.map((status) => <option key={status.value} value={status.value}>{status.label}</option>)}
                            </ChoiceSelect>
                        </div>
                        <div className="sp-actions">
                            <PrimaryKey type="button" disabled={statusForm.processing || statusForm.data.status === company.status} onClick={() => (closes ? setConfirming(true) : saveStatus())}>
                                {archived ? 'إعادة تفعيل' : 'حفظ الحالة'}
                            </PrimaryKey>
                            {['suspended', 'cancelled'].includes(company.status) && !company.installDefaults && (
                                <SecondaryKey disabled={archiving} onClick={() => setArchiveAsked(true)}>أرشفة الآن</SecondaryKey>
                            )}
                            {archived && !company.installDefaults && (
                                <DangerKey type="button" onClick={() => setDeleting(true)}>حذف نهائي</DangerKey>
                            )}
                        </div>
                        {statusForm.errors.status && <p className="sp-error" role="alert">{statusForm.errors.status}</p>}
                        {deleteForm.errors.code && !deleting && <p className="sp-error" role="alert">{deleteForm.errors.code}</p>}
                    </section>
                )}

                {admin.can.billing && (
                    <section className="sp-card" aria-labelledby="company-plan">
                        <h2 id="company-plan">الخطة (تعديل يدوي)</h2>
                        <p className="sp-muted mb-3">لتمديد الاشتراك سجّل دفعة؛ هنا تُصحَّح التواريخ يدوياً.</p>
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

                {payments && <PaymentCard company={company} plans={plans} paymentMethods={paymentMethods} payments={payments} undoHours={undoHours} today={today} platformCurrency={currency} />}

                {audit && (
                    <section className="sp-card sp-table-wrap sp-wide" aria-labelledby="company-audit">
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

            <ConfirmDialog
                show={archiveAsked}
                tone="warning"
                icon="folder"
                title={`أرشفة ${company.name} الآن؟`}
                message="تُؤخذ نسخة احتياطية أخيرة تُحفظ بعيداً عن الحذف الدوري، ثم تصبح الشركة مؤرشفة: الدخول موقوف وبياناتها محفوظة. تسجيل دفعة يعيدها."
                confirmLabel={archiving ? 'جارٍ النسخ…' : 'نعم، أرشف الآن'}
                confirmDisabled={archiving}
                onConfirm={() => {
                    setArchiving(true);
                    router.post(`/panel/companies/${company.id}/archive`, {}, { preserveScroll: true, onFinish: () => { setArchiving(false); setArchiveAsked(false); } });
                }}
                onCancel={() => setArchiveAsked(false)}
            />

            <ConfirmDialog
                show={deleting}
                tone="danger"
                icon="trash"
                title={`حذف ${company.name} نهائياً؟`}
                message="تُؤخذ نسخة احتياطية جديدة أولاً، ثم تُحذف قاعدة بيانات الشركة وملفاتها وسجلها. تبقى نسخها الاحتياطية ودفعاتها. لا تراجع عن هذا."
                confirmLabel={deleteForm.processing ? 'جارٍ النسخ والحذف…' : 'احذف نهائياً'}
                confirmDisabled={deleteForm.processing || deleteForm.data.code !== company.id}
                onConfirm={deleteCompany}
                onCancel={() => setDeleting(false)}
            >
                <div className="sp-field">
                    <label htmlFor="delete-code">اكتب رمز الشركة <bdi dir="ltr">{company.id}</bdi> للتأكيد</label>
                    <TextInput id="delete-code" dir="ltr" autoComplete="off" spellCheck={false} value={deleteForm.data.code} onChange={(event) => deleteForm.setData('code', event.target.value)} />
                    {deleteForm.errors.code && <p className="sp-error" role="alert">{deleteForm.errors.code}</p>}
                </div>
            </ConfirmDialog>
        </PlatformLayout>
    );
}

/** The phone the WhatsApp links open and the email the renewal reminders go to. */
function ContactCard({ company }) {
    const form = useForm({ contact_phone: company.contactPhone ?? '', contact_email: company.contactEmail ?? '' });

    return (
        <section className="sp-card" aria-labelledby="company-contact">
            <h2 id="company-contact">التواصل</h2>
            <form
                onSubmit={(event) => {
                    event.preventDefault();
                    form.put(`/panel/companies/${company.id}/contact`, { preserveScroll: true });
                }}
                className="sp-stack"
            >
                <div className="sp-field">
                    <label htmlFor="contact_phone">هاتف الشركة (واتساب)</label>
                    <TextInput id="contact_phone" type="tel" dir="ltr" value={form.data.contact_phone} onChange={(event) => form.setData('contact_phone', event.target.value)} />
                    {form.errors.contact_phone && <p className="sp-error" role="alert">{form.errors.contact_phone}</p>}
                </div>
                <div className="sp-field">
                    <label htmlFor="contact_email">بريد الشركة</label>
                    <TextInput id="contact_email" type="email" dir="ltr" value={form.data.contact_email} onChange={(event) => form.setData('contact_email', event.target.value)} />
                    <small>تُرسَل إليه تذكيرات التجديد قبل الانتهاء.</small>
                    {form.errors.contact_email && <p className="sp-error" role="alert">{form.errors.contact_email}</p>}
                </div>
                <div className="sp-actions">
                    <PrimaryKey disabled={form.processing || !form.isDirty}>حفظ التواصل</PrimaryKey>
                </div>
            </form>
        </section>
    );
}

/**
 * A payment recorded by hand: it extends the plan by its months from the
 * later of today and the plan's end and opens a closed company at once.
 * Then the company's payments, each with its receipt.
 */
function PaymentCard({ company, plans, paymentMethods, payments, undoHours, today, platformCurrency }) {
    const first = plans.find((plan) => plan.id === company.plan?.id) ?? plans[0];
    // The form's own token: sent twice (a double press), it records one payment.
    const [operation] = useState(operationId);
    // A company agreed open-ended (no end, not on trial) starts with «بلا انتهاء» ticked; a trial company or one with an end gets its months counted.
    const hasNoEnd = Boolean(company.plan) && !company.endsAt;
    const form = useForm({
        plan_id: first ? String(first.id) : '',
        months: String(first?.months ?? 1),
        amount: first?.price ?? '',
        currency: first?.currency ?? platformCurrency,
        method: paymentMethods[0]?.value ?? 'bank_transfer',
        paid_on: today,
        reference: '',
        open_ended: Boolean(company.openEnded),
        operation_id: operation,
    });
    const openEnded = form.data.open_ended;
    const changesPlan = Boolean(company.plan) && form.data.plan_id !== String(company.plan.id);
    const daysLeft = company.subscription?.days_left ?? 0;

    function choosePlan(id) {
        const plan = plans.find((item) => String(item.id) === id);
        form.setData({ ...form.data, plan_id: id, months: String(plan?.months ?? form.data.months), amount: plan?.price ?? form.data.amount, currency: plan?.currency ?? form.data.currency });
    }

    const field = (name, label, props = {}) => (
        <div className="sp-field">
            <label htmlFor={`pay-${name}`}>{label}</label>
            <TextInput id={`pay-${name}`} name={name} value={form.data[name]} onChange={(event) => form.setData(name, event.target.value)} {...props} />
            {form.errors[name] && <p className="sp-error" role="alert">{form.errors[name]}</p>}
        </div>
    );

    return (
        <section className="sp-card sp-table-wrap sp-wide" aria-labelledby="company-payments">
            <h2 id="company-payments">الدفعات</h2>
            <form
                onSubmit={(event) => {
                    event.preventDefault();
                    form.post(`/panel/companies/${company.id}/payments`, { preserveScroll: true });
                }}
                className="sp-stack mb-4"
            >
                <div className="sp-grid sp-grid-3">
                    <div className="sp-field">
                        <label htmlFor="pay-plan_id">الخطة</label>
                        <ChoiceSelect id="pay-plan_id" value={form.data.plan_id} onChange={(event) => choosePlan(event.target.value)}>
                            {plans.map((plan) => <option key={plan.id} value={String(plan.id)}>{plan.name}</option>)}
                        </ChoiceSelect>
                        {form.errors.plan_id && <p className="sp-error" role="alert">{form.errors.plan_id}</p>}
                    </div>
                    {field('months', 'المدة بالأشهر', { type: 'number', min: 1, max: 36, dir: 'ltr', required: true, disabled: openEnded })}
                    <div className="sp-field">
                        <label htmlFor="pay-method">طريقة الدفع</label>
                        <ChoiceSelect id="pay-method" value={form.data.method} onChange={(event) => form.setData('method', event.target.value)}>
                            {paymentMethods.map((method) => <option key={method.value} value={method.value}>{method.label}</option>)}
                        </ChoiceSelect>
                    </div>
                    {field('amount', 'المبلغ', { type: 'number', min: 0, step: '0.01', dir: 'ltr', required: true })}
                    {field('currency', 'العملة', { dir: 'ltr', required: true, maxLength: 8 })}
                    <div className="sp-field">
                        <label htmlFor="pay-paid_on">تاريخ الدفع</label>
                        <DateInput id="pay-paid_on" name="paid_on" required max={today} value={form.data.paid_on} onChange={(day) => form.setData('paid_on', day)} />
                        {form.errors.paid_on && <p className="sp-error" role="alert">{form.errors.paid_on}</p>}
                    </div>
                    {field('reference', 'المرجع (اختياري)', { dir: 'ltr', maxLength: 120 })}
                </div>
                <CheckBox id="pay-open_ended" checked={form.data.open_ended} onChange={(event) => form.setData('open_ended', event.target.checked)}>
                    بلا انتهاء (يبقى الاشتراك مفتوحاً ولا تُحتسب المدة)
                </CheckBox>
                {openEnded && company.openEnded && <Notice tone="info" title="شركة بلا انتهاء متفق عليه">اشتراك هذه الشركة مفتوح بلا تاريخ انتهاء، فتبقى الدفعة مفتوحة. ألغِ العلامة إن أردت أن تُحسب المدة (<bdi dir="ltr">{form.data.months || 0}</bdi> شهر) ويُحدَّد تاريخ انتهاء.</Notice>}
                {openEnded && !company.openEnded && <Notice tone="warn" title="بلا انتهاء">لن يُحدَّد تاريخ انتهاء للاشتراك: لن تصل الشركة إلى التذكير ولا فترة السماح ولا الإيقاف. استخدمه فقط لشركة متفق على إبقائها مفتوحة.</Notice>}
                {!openEnded && hasNoEnd && <Notice tone="info">اشتراك الشركة الحالي بلا تاريخ انتهاء: ستُحسب المدة (<bdi dir="ltr">{form.data.months || 0}</bdi> شهر) من اليوم <bdi dir="ltr">{today}</bdi> ويُحدَّد تاريخ انتهاء، فتدخل الشركة في دورة التذكير والسماح والإيقاف.</Notice>}
                {!openEnded && !hasNoEnd && changesPlan && (
                    <Notice tone="warn" title="تغيير الخطة">
                        تبدأ الفترة الجديدة من اليوم <bdi dir="ltr">{today}</bdi>، ولا يُنقل ما تبقى من الخطة الحالية{daysLeft > 0 ? <> (<bdi dir="ltr">{daysLeft}</bdi> يوماً)</> : null}. اضبط المبلغ يدوياً إن لزم.
                    </Notice>
                )}
                {form.errors.payment && <p className="sp-error" role="alert">{form.errors.payment}</p>}
                <div className="sp-actions">
                    <PayKey type="submit" isDisabled={form.processing || plans.length === 0}>{openEnded ? 'تسجيل الدفعة دون انتهاء' : 'تسجيل الدفعة وتمديد الاشتراك'}</PayKey>
                </div>
            </form>

            <ListTable aria-label="دفعات الشركة">
                <ListHeader>
                    <ListColumn id="number" isRowHeader>الإيصال</ListColumn>
                    <ListColumn id="paid">الدفع</ListColumn>
                    <ListColumn id="amount">المبلغ</ListColumn>
                    <ListColumn id="period">يمدّد حتى</ListColumn>
                    <ListColumn actions />
                </ListHeader>
                <ListBody empty="لا دفعات بعد.">
                    {payments.map((payment) => (
                        <ListRow key={payment.id} id={payment.id}>
                            <ListCell>
                                <bdi dir="ltr">{payment.number}</bdi>
                                {payment.voided && <div><StatusPill tone="red" label="أُلغيت" /></div>}
                            </ListCell>
                            <ListCell><bdi dir="ltr">{payment.paidOn}</bdi> <span className="sp-muted">{payment.methodLabel}</span></ListCell>
                            <ListCell><bdi dir="ltr">{formatMoney(payment.amount, { cents: true })} {payment.currency}</bdi></ListCell>
                            <ListCell>{payment.plan} · {payment.periodEndsOn ? <bdi dir="ltr">{payment.periodEndsOn}</bdi> : 'مفتوحة'}</ListCell>
                            <ListCell className="is-end">
                                <ViewKey onPress={() => router.visit(`/panel/payments/${payment.id}`)} aria-label={`إيصال ${payment.number}`} />
                            </ListCell>
                        </ListRow>
                    ))}
                </ListBody>
            </ListTable>
            {payments.length > 0 && <p className="sp-muted mt-2">يُلغى خطأ الإدخال من صفحة الإيصال خلال {undoHours} ساعة، لآخر دفعة فقط.</p>}
        </section>
    );
}

function DateField({ form, name, label }) {
    return (
        <div className="sp-field">
            <label htmlFor={name}>{label}</label>
            <DateInput id={name} name={name} value={form.data[name]} onChange={(day) => form.setData(name, day)} />
            {form.errors[name] && <p className="sp-error">{form.errors[name]}</p>}
        </div>
    );
}

CompanyShow.layout = standalone;
