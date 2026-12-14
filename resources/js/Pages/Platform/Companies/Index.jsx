import { Link, router, usePage } from '@inertiajs/react';
import PlatformLayout, { standalone } from '@/Components/Platform/PlatformLayout';
import { AddKey, ListBody, ListCell, ListColumn, ListHeader, ListRow, ListTable, Notice, StatusPill, ViewKey } from '@/Components/UI';

export const STATUS_TONES = { trial: 'blue', active: 'green', suspended: 'amber', cancelled: 'red' };

/** The companies on the platform, with those still being prepared (or that failed) above them. */
export default function CompaniesIndex({ companies, provisionings }) {
    const { admin } = usePage().props;

    return (
        <PlatformLayout
            title="الشركات"
            description="كل شركة مشتركة بقاعدتها الخاصة، وحالتها وخطتها."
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
                    <ListBody empty="لا توجد شركات بعد.">
                        {companies.map((company) => (
                            <ListRow key={company.id} id={company.id} onOpen={() => router.visit(`/panel/companies/${company.id}`)}>
                                <ListCell>
                                    <b>{company.name}</b>
                                    <div className="sp-muted"><bdi dir="ltr">{company.id}</bdi></div>
                                </ListCell>
                                <ListCell><bdi dir="ltr">{company.domain ?? '—'}</bdi></ListCell>
                                <ListCell>{company.plan?.name ?? <span className="sp-muted">دون خطة</span>}</ListCell>
                                <ListCell><StatusPill tone={STATUS_TONES[company.status]} label={company.statusLabel} /></ListCell>
                                <ListCell><bdi dir="ltr">{company.endsAt ?? '—'}</bdi></ListCell>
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

CompaniesIndex.layout = standalone;
