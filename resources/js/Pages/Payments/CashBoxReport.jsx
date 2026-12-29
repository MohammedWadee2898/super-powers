import BankReceivedDate from '@/Components/Finance/BankReceivedDate';
import TableExportActions from '@/Components/DataTable/TableExportActions';
import { Head, Link } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { reportColumns, reportCurrency, reportFilters, reportMoney, reportRowTotals, reportDetails, reportDateTime } from '@/lib/cashBoxReport';
import PageHeader from '@/Components/PageHeader';
import { ListBody, ListCell, ListColumn, ListHeader, ListRow, ListTable } from '@/Components/UI';

export default function CashBoxReport({ report }) {
    const details = reportDetails(report);
    const summary = Object.entries(report.totals).map(([currency, total]) => [
        `الصندوق: ${reportMoney(total.amount, currency)}`,
        ...(report.isBank ? [`وصل البنك: ${reportMoney(total.bankAmount, currency)}`, `الفرق: ${reportMoney(total.difference, currency)}`, `غير مدقّقة: ${total.unknown}`] : []),
    ].join('، ')).join(' | ');

    return <AuthenticatedLayout header={<PageHeader title="تقرير تفاصيل الصندوق" />}>
        <Head title="تقرير تفاصيل الصندوق" />
        <section data-excel-source="custom" className="space-y-6 rounded-panel border border-gray-100 bg-surface p-6 shadow-card">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <Link href="/payments/cash-boxes" className="text-sm font-semibold text-brand-600">العودة إلى الصناديق</Link>
                <TableExportActions title="تقرير تفاصيل الصندوق" />
            </div>
            <div className="flex flex-wrap gap-2" role="group" aria-label="تصفية الحركات">
                {Object.entries(reportFilters).map(([key, label]) => <Link key={key} aria-current={key === report.filter ? 'true' : undefined} href={`/payments/cash-boxes/report?box=${report.boxId ?? ''}&filter=${key}`} className={`rounded-control border px-3 py-2 text-sm ${key === report.filter ? 'bg-gray-900 text-white' : 'text-gray-600'}`}>{label}، {report.counts[key]}</Link>)}
            </div>
            {!report.boxId && <p className="text-sm text-gray-500">لا توجد صناديق متاحة. يمكنك تجهيز القالب الآن واستخدامه لاحقًا.</p>}
            <dl className="grid grid-cols-2 gap-4 rounded-card border border-gray-100 p-4 lg:grid-cols-3">
                {details.map((field) => <div key={field.key}><dt className="text-xs text-gray-500">{field.label}</dt><dd className="mt-1 font-semibold">{field.value}</dd></div>)}
            </dl>
            <div className="overflow-x-auto">
                <ListTable aria-label="تقرير تفاصيل الصندوق" className="w-full text-sm">
                    <ListHeader>{reportColumns.map((label, index) => <ListColumn key={label} id={label} isRowHeader={index === 0} className="whitespace-nowrap bg-gray-50 p-3 text-start">{label}</ListColumn>)}</ListHeader>
                    <ListBody>{report.rows.map((row) => <ListRow key={row.id} id={row.id} data-print-totals={JSON.stringify(reportRowTotals(row))} data-print-currency={reportCurrency[row.currency] ?? row.currency} className="border-b border-gray-100">
                        <ListCell className="p-3">{row.subscriber ?? '—'}</ListCell>
                        <ListCell className="p-3">{reportDateTime(row.date)}<BankReceivedDate value={row.bankReceivedOn} />{row.paidOn && <div className="mt-1 whitespace-normal text-xs leading-5">تسجيل متأخر، الدفع الفعلي: <bdi dir="ltr">{row.paidOn}</bdi><span className="block">سبب التأخير: {row.lateReason}</span></div>}</ListCell>
                        <ListCell className="p-3"><bdi dir="ltr">{row.reference ?? '—'}</bdi></ListCell>
                        <ListCell className="p-3">{reportMoney(row.amount, row.currency)}</ListCell>
                        <ListCell className="p-3">{report.isBank ? row.bankAmount == null ? 'لم تُدقّق' : Number(row.bankAmount) === 0 ? `${reportMoney(0, row.currency)}، لم يصل شيء` : reportMoney(row.bankAmount, row.currency) : 'لا ينطبق'}</ListCell>
                        <ListCell className="p-3">{reportMoney(row.difference, row.currency)}</ListCell>
                        <ListCell className={`p-3 ${row.status === 'غير موجودة' ? 'text-red-700' : ''}`}>{row.status}{row.bankAmount != null && !row.auditFinal ? '، مبدئي' : ''}</ListCell>
                        <ListCell className="p-3">{row.reason || '—'}</ListCell>
                    </ListRow>)}</ListBody>
                </ListTable>
            </div>
            <p className="data-table-totals whitespace-pre-line text-sm font-semibold">{summary ? `${summary}\n` : ''}الإجماليات للحركات السارية المعروضة فقط، ولا تشمل المستردّة أو الملغاة.{report.isBank ? ' مبالغ البنك والفرق للحركات المدقّقة فقط. قرارات التدقيق غير المعتمدة مبدئية.' : ''}</p>
        </section>
    </AuthenticatedLayout>;
}
