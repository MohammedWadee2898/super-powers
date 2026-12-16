import { formatMoney } from '@/lib/format';
import { Head } from '@inertiajs/react';
import SettingsLayout from '@/Layouts/SettingsLayout';
import PageHeader from '@/Components/PageHeader';
import { SettingsSection } from '@/Components/Settings/SettingsKit';
import { Figure, ListBody, ListCell, ListColumn, ListHeader, ListRow, ListTable, StatusPill } from '@/Components/UI';

const STATES = { active: ['pay', 'سارٍ'], ending_soon: ['warn', 'ينتهي قريبًا'], grace: ['owe', 'فترة سماح'] };

/**
 * The company's subscription to Super Powers, for its Super Admins: its
 * plan and end, and the payments the platform recorded (read only).
 */
export default function Billing({ plan, subscription, payments }) {
    const [tone, label] = STATES[subscription?.state] ?? [null, 'دون تاريخ انتهاء'];

    return (
        <SettingsLayout header={<PageHeader title="الاشتراك والدفعات" info="اشتراك الشركة في Super Powers ودفعاتها المسجّلة. تُسجّل الدفعات إدارة المنصة." />}>
            <Head title="الاشتراك والدفعات" />
            <div className="ma-form-page">
                <section className="gl-rp-figs mb-4" aria-label="الاشتراك">
                    <Figure label="الخطة">{plan ?? '—'}</Figure>
                    <Figure tone={tone} label={subscription?.on_trial ? 'نهاية التجربة' : 'ينتهي'}>{subscription ? <bdi dir="ltr">{subscription.ends_on}</bdi> : '—'}</Figure>
                    <Figure tone={tone} label="الحال">{label}</Figure>
                </section>
                <SettingsSection id="billing-payments" icon="banknotes" tone="pay" title="الدفعات" description="كل دفعة تمدّد الاشتراك، ولها رقم إيصال.">
                    <ListTable aria-label="دفعات الاشتراك">
                        <ListHeader>
                            <ListColumn id="number" isRowHeader>الإيصال</ListColumn>
                            <ListColumn id="paid">تاريخ الدفع</ListColumn>
                            <ListColumn id="amount">المبلغ</ListColumn>
                            <ListColumn id="method">الطريقة</ListColumn>
                            <ListColumn id="period">الفترة</ListColumn>
                        </ListHeader>
                        <ListBody empty="لا دفعات مسجّلة بعد.">
                            {payments.map((payment) => (
                                <ListRow key={payment.id} id={payment.id}>
                                    <ListCell>
                                        <bdi dir="ltr">{payment.number}</bdi>
                                        {payment.voided && <div><StatusPill tone="red" label="ملغاة" /></div>}
                                    </ListCell>
                                    <ListCell><bdi dir="ltr">{payment.paidOn}</bdi></ListCell>
                                    <ListCell><bdi dir="ltr">{formatMoney(payment.amount, { cents: true })} {payment.currency}</bdi></ListCell>
                                    <ListCell>{payment.methodLabel}</ListCell>
                                    <ListCell>{payment.plan} · {payment.periodEndsOn ? <bdi dir="ltr">{payment.periodStartsOn} → {payment.periodEndsOn}</bdi> : 'مفتوحة'}</ListCell>
                                </ListRow>
                            ))}
                        </ListBody>
                    </ListTable>
                </SettingsSection>
            </div>
        </SettingsLayout>
    );
}
