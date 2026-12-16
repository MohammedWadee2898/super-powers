import { Link, router, usePage } from '@inertiajs/react';
import PlatformLayout, { standalone } from '@/Components/Platform/PlatformLayout';
import { AddKey, Figure, ListBody, ListCell, ListColumn, ListHeader, ListRow, ListTable, Notice, SegmentedChoice, StatusPill, ViewKey, WhatsAppKey } from '@/Components/UI';

export const STATUS_TONES = { trial: 'blue', active: 'green', suspended: 'amber', cancelled: 'red', archived: 'gray' };

/** The subscription states the lifecycle adds to a company's status (CompanyLifecycle). */
export const STATE_LABELS = { ending_soon: 'تنتهي قريبًا', grace: 'فترة سماح' };

const FILTERS = [
    { value: 'all', label: 'الكل' },
    { value: 'trial', label: 'تجربة' },
    { value: 'active', label: 'نشطة' },
    { value: 'ending_soon', label: 'تنتهي قريبًا' },
    { value: 'grace', label: 'فترة سماح' },
    { value: 'suspended', label: 'موقوفة' },
    { value: 'archived', label: 'مؤرشفة' },
    { value: 'cancelled', label: 'ملغاة' },
];

/** «بعد 3 أيام», «اليوم», «منذ يومين» — the days left (negative in grace). */
export function daysPhrase(days) {
    if (days === 0) {
        return 'اليوم';
    }

    const count = Math.abs(days);
    const span = count === 1 ? 'يوم' : count === 2 ? 'يومين' : count <= 10 ? `${count} أيام` : `${count} يومًا`;

    return days > 0 ? `بعد ${span}` : `منذ ${span}`;
}

/**
 * The panel's home: the platform at a glance (companies by state, this
 * month's revenue, new requests, the latest daily digest), the companies
 * ending soon or in their grace with a WhatsApp reminder each, and the
 * companies by status, with those still being prepared (or that failed) above.
 */
export default function CompaniesIndex({ companies, provisionings, endingSoon = [], overview, filter = 'all' }) {
    const { admin } = usePage().props;
    const counts = overview?.counts ?? {};

    return (
        <PlatformLayout
            title="الشركات"
            description="حال الشركات واشتراكاتها، وما يحتاج تدخّلك اليوم."
            actions={admin.can.companies && <AddKey href="/panel/companies/create">شركة جديدة</AddKey>}
        >
            {provisionings.length > 0 && (
                <div className="sp-stack mb-4">
                    {provisionings.map((item) => (
                        <Notice key={item.id} tone={item.status === 'failed' ? 'danger' : 'info'} title={`${item.name} (${item.tenant_id})`}>
                            {item.status === 'failed' ? `تعذّر التجهيز: ${item.error ?? ''}` : 'قيد التجهيز… '}
                            <Link href={`/panel/provisionings/${item.id}`} className="font-bold underline">التفاصيل</Link>
                        </Notice>
                    ))}
                </div>
            )}

            {overview && (
                <section className="sp-overview mb-4" aria-label="نظرة عامة">
                    <Figure tone="clr" label="تجربة">{counts.trial}</Figure>
                    <Figure tone="pay" label="نشطة">{counts.active}</Figure>
                    <Figure tone="warn" label="تنتهي قريبًا">{counts.ending_soon}</Figure>
                    <Figure tone="late" label="فترة سماح">{counts.grace}</Figure>
                    <Figure tone="owe" label="موقوفة">{counts.suspended}</Figure>
                    <Figure label="مؤرشفة">{counts.archived}</Figure>
                    {overview.revenue && (
                        <Figure tone="pay" label="إيراد هذا الشهر" hint="من الدفعات المسجّلة">
                            {Object.keys(overview.revenue).length === 0 ? <bdi dir="ltr">0</bdi> : Object.entries(overview.revenue).map(([currency, total]) => <bdi key={currency} dir="ltr" className="block">{total} {currency}</bdi>)}
                        </Figure>
                    )}
                    <Figure tone="brand" label="طلبات جديدة" hint={admin.can.requests ? <Link href="/panel/requests" className="underline">صندوق الطلبات</Link> : null}>{overview.newRequests}</Figure>
                </section>
            )}

            {endingSoon.length > 0 && (
                <section className="sp-card sp-table-wrap mb-4" aria-labelledby="ending-soon">
                    <h2 id="ending-soon">تنتهي قريبًا</h2>
                    <p className="sp-muted mb-3">تعمل الشركة بعد انتهائها فترة السماح، ثم تُوقَف تلقائياً ما لم تُسجَّل دفعتها. أرسل لها تذكيراً بواتساب.</p>
                    <ListTable aria-label="تنتهي قريبًا">
                        <ListHeader>
                            <ListColumn id="name" isRowHeader>الشركة</ListColumn>
                            <ListColumn id="ends">تنتهي</ListColumn>
                            <ListColumn id="state">الحال</ListColumn>
                            <ListColumn actions />
                        </ListHeader>
                        <ListBody>
                            {endingSoon.map((company) => (
                                <ListRow key={company.id} id={company.id}>
                                    <ListCell>
                                        <Link href={`/panel/companies/${company.id}`} className="font-bold">{company.name}</Link>
                                        <div className="sp-muted">{company.onTrial ? 'نهاية التجربة' : 'نهاية الخطة'}</div>
                                    </ListCell>
                                    <ListCell><bdi dir="ltr">{company.endsOn}</bdi> <span className="sp-muted">({daysPhrase(company.daysLeft)})</span></ListCell>
                                    <ListCell><StatusPill tone={company.state === 'grace' ? 'red' : 'amber'} label={STATE_LABELS[company.state]} /></ListCell>
                                    <ListCell className="is-end"><WhatsAppKey href={company.whatsapp} aria-label={`تذكير ${company.name} بواتساب`}>تذكير</WhatsAppKey></ListCell>
                                </ListRow>
                            ))}
                        </ListBody>
                    </ListTable>
                </section>
            )}

            {overview?.digest && <Digest digest={overview.digest} />}

            <SegmentedChoice
                label="عرض الشركات"
                value={filter}
                onChange={(value) => router.get('/panel', value === 'all' ? {} : { filter: value }, { preserveScroll: true, preserveState: true })}
                options={FILTERS.map((option) => ({ ...option, label: option.value === 'all' ? option.label : `${option.label} (${counts[option.value] ?? 0})` }))}
                className="sp-seg-scroll mb-4"
            />
            <div className="sp-card sp-table-wrap">
                <ListTable aria-label="الشركات">
                    <ListHeader>
                        <ListColumn id="name" isRowHeader>الشركة</ListColumn>
                        <ListColumn id="domain">العنوان</ListColumn>
                        <ListColumn id="plan">الخطة</ListColumn>
                        <ListColumn id="status">الحالة</ListColumn>
                        <ListColumn id="ends">تنتهي</ListColumn>
                        <ListColumn actions />
                    </ListHeader>
                    <ListBody empty={filter === 'all' ? 'لا توجد شركات بعد.' : 'لا توجد شركات بهذه الحال.'}>
                        {companies.map((company) => (
                            <ListRow key={company.id} id={company.id} onOpen={() => router.visit(`/panel/companies/${company.id}`)}>
                                <ListCell>
                                    <b>{company.name}</b>
                                    <div className="sp-muted"><bdi dir="ltr">{company.id}</bdi></div>
                                </ListCell>
                                <ListCell><bdi dir="ltr">{company.domain ?? '—'}</bdi></ListCell>
                                <ListCell>{company.plan?.name ?? <span className="sp-muted">دون خطة</span>}</ListCell>
                                <ListCell>
                                    <span className="sp-pills">
                                        <StatusPill tone={STATUS_TONES[company.status]} label={company.statusLabel} />
                                        {STATE_LABELS[company.state] && <StatusPill tone={company.state === 'grace' ? 'red' : 'amber'} label={STATE_LABELS[company.state]} />}
                                    </span>
                                </ListCell>
                                <ListCell><bdi dir="ltr">{company.endsOn ?? '—'}</bdi></ListCell>
                                <ListCell className="is-end">
                                    <ViewKey onPress={() => router.visit(`/panel/companies/${company.id}`)} />
                                </ListCell>
                            </ListRow>
                        ))}
                    </ListBody>
                </ListTable>
            </div>
        </PlatformLayout>
    );
}

/** The latest daily digest (platform:daily-digest), as it was emailed to the owners. */
function Digest({ digest }) {
    const { summary } = digest;
    const backup = summary.backup?.at ? <>{summary.backup.ok ? 'نجحت' : 'فشلت'} — <bdi dir="ltr">{summary.backup.at.slice(0, 16).replace('T', ' ')}</bdi></> : 'لم تُسجَّل بعد';

    return (
        <section className="sp-card mb-4" aria-labelledby="digest">
            <h2 id="digest">ملخص يوم <bdi dir="ltr">{digest.day}</bdi></h2>
            <dl className="sp-facts">
                <div><dt>طلبات جديدة</dt><dd>{summary.new_requests.length === 0 ? 'لا شيء' : summary.new_requests.map((request) => request.company).join('، ')}</dd></div>
                <div><dt>تنتهي هذا الأسبوع</dt><dd>{summary.ending.length === 0 ? 'لا شيء' : summary.ending.map((company) => `${company.name} (${company.ends_on})`).join('، ')}</dd></div>
                <div><dt>أُوقفت</dt><dd>{summary.suspended.length === 0 ? 'لا شيء' : <bdi dir="ltr">{summary.suspended.join(', ')}</bdi>}</dd></div>
                <div><dt>أُرشفت</dt><dd>{summary.archived.length === 0 ? 'لا شيء' : <bdi dir="ltr">{summary.archived.join(', ')}</bdi>}</dd></div>
                <div><dt>مهام فشلت (24 ساعة)</dt><dd><bdi dir="ltr">{summary.failed_jobs}</bdi></dd></div>
                <div><dt>آخر نسخة احتياطية</dt><dd>{backup}</dd></div>
            </dl>
        </section>
    );
}

CompaniesIndex.layout = standalone;
