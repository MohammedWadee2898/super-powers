import { useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import PlatformLayout, { standalone } from '@/Components/Platform/PlatformLayout';
import PlatformLogo from '@/Components/Landing/PlatformLogo';
import { ConfirmDialog, Notice, PrintKey, SecondaryKey, StatusPill } from '@/Components/UI';
import { useTheme } from '@/hooks/useTheme';
import { formatMoney } from '@/lib/format';

/**
 * A payment's receipt, printable on its own, and its undo: within the
 * allowed hours of recording it, the company's latest payment only.
 */
export default function PaymentShow({ payment, undoHours }) {
    const { platform, errors } = usePage().props;
    const [undoing, setUndoing] = useState(false);
    const { dark } = useTheme();

    return (
        <PlatformLayout
            title={`إيصال ${payment.number}`}
            description={payment.companyName}
            actions={(
                <span className="sp-pills sp-no-print">
                    <PrintKey onPress={() => window.print()} />
                    {payment.canUndo && <SecondaryKey onClick={() => setUndoing(true)}>تراجع عن الدفعة</SecondaryKey>}
                </span>
            )}
        >
            {payment.voided && <Notice tone="danger" className="mb-4" title="دفعة ملغاة">أُلغيت هذه الدفعة وعادت خطة الشركة كما كانت قبلها. يبقى الإيصال للسجل.</Notice>}
            {errors?.payment && <Notice tone="danger" className="mb-4" role="alert">{errors.payment}</Notice>}
            <section className="sp-card sp-receipt" aria-labelledby="receipt-title">
                <div className="sp-receipt-head">
                    <PlatformLogo platform={platform} dark={dark} className="sp-receipt-logo" />
                    <div>
                        <h2 id="receipt-title">إيصال دفع اشتراك</h2>
                        <bdi dir="ltr" className="sp-muted">{payment.number}</bdi>
                    </div>
                    {payment.voided && <StatusPill tone="red" label="ملغاة" />}
                </div>
                <dl className="sp-facts">
                    <div><dt>الشركة</dt><dd>{payment.companyName}{payment.tenantId && <> (<bdi dir="ltr">{payment.tenantId}</bdi>)</>}</dd></div>
                    <div><dt>المبلغ</dt><dd><bdi dir="ltr">{formatMoney(payment.amount, { cents: true })} {payment.currency}</bdi></dd></div>
                    <div><dt>طريقة الدفع</dt><dd>{payment.methodLabel}</dd></div>
                    <div><dt>تاريخ الدفع</dt><dd><bdi dir="ltr">{payment.paidOn}</bdi></dd></div>
                    {payment.reference && <div><dt>المرجع</dt><dd><bdi dir="ltr">{payment.reference}</bdi></dd></div>}
                    <div><dt>الخطة</dt><dd>{payment.plan} — {payment.months} شهر</dd></div>
                    <div><dt>الفترة</dt><dd>{payment.periodEndsOn ? <bdi dir="ltr">{payment.periodStartsOn} → {payment.periodEndsOn}</bdi> : 'الخطة مفتوحة دون تاريخ انتهاء'}</dd></div>
                    <div><dt>سُجّلت</dt><dd><bdi dir="ltr">{payment.recordedAt}</bdi>{payment.recordedBy && ` — ${payment.recordedBy}`}</dd></div>
                </dl>
            </section>
            {payment.tenantId && (
                <p className="sp-no-print mt-4">
                    <Link href={`/panel/companies/${payment.tenantId}`} className="font-bold underline">صفحة الشركة</Link>
                </p>
            )}

            <ConfirmDialog
                show={undoing}
                tone="danger"
                icon="history"
                title={`التراجع عن ${payment.number}؟`}
                message={`تعود خطة الشركة وحالتها كما كانت قبل هذه الدفعة (فإن كانت موقوفة تعود موقوفة). يُسمح بالتراجع خلال ${undoHours} ساعة من التسجيل، ويُسجَّل في السجل.`}
                confirmLabel="نعم، تراجع"
                onConfirm={() => router.post(`/panel/payments/${payment.id}/undo`, {}, { preserveScroll: true, onFinish: () => setUndoing(false) })}
                onCancel={() => setUndoing(false)}
            />
        </PlatformLayout>
    );
}

PaymentShow.layout = standalone;
