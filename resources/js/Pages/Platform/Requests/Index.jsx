import { router, usePage } from '@inertiajs/react';
import PlatformLayout, { standalone } from '@/Components/Platform/PlatformLayout';
import Pager from '@/Components/Platform/Pager';
import { AddKey, ChoiceSelect, ListBody, ListCell, ListColumn, ListHeader, ListRow, ListTable, SegmentedChoice } from '@/Components/UI';

/**
 * The requests sent from the landing page, by status (new first). Each is
 * moved on as it is handled, or made into a company with the form filled from it.
 */
export default function RequestsIndex({ filter, statuses, counts, requests }) {
    const { admin } = usePage().props;

    function setStatus(request, next) {
        router.put(`/panel/requests/${request.id}`, { status: next }, { preserveScroll: true });
    }

    return (
        <PlatformLayout title="طلبات الاشتراك" description="ما يصل من نموذج صفحة الهبوط.">
            <SegmentedChoice
                label="حالة الطلبات"
                value={filter}
                onChange={(value) => router.get('/panel/requests', { status: value }, { preserveScroll: true })}
                options={statuses.map((option) => ({ value: option.value, label: `${option.label} (${counts[option.value] ?? 0})` }))}
                className="sp-seg-scroll mb-4"
            />
            <div className="sp-card sp-table-wrap">
                <ListTable aria-label="طلبات الاشتراك">
                    <ListHeader>
                        <ListColumn id="company" isRowHeader>الشركة</ListColumn>
                        <ListColumn id="phone">الهاتف</ListColumn>
                        <ListColumn id="subscribers">المشتركون</ListColumn>
                        <ListColumn id="plan">الخطة</ListColumn>
                        <ListColumn id="note">ملاحظة</ListColumn>
                        <ListColumn id="at">وصل</ListColumn>
                        <ListColumn id="status">الحالة</ListColumn>
                        {admin.can.companies && <ListColumn actions />}
                    </ListHeader>
                    <ListBody empty="لا توجد طلبات بهذه الحالة.">
                        {requests.data.map((request) => (
                            <ListRow key={request.id} id={request.id}>
                                <ListCell>
                                    <b>{request.company_name}</b>
                                    <div className="sp-muted">{request.contact_name}</div>
                                </ListCell>
                                <ListCell><a href={`tel:${request.phone.replace(/[\s-]/g, '')}`}><bdi dir="ltr">{request.phone}</bdi></a></ListCell>
                                <ListCell><bdi dir="ltr">{request.subscriber_count ?? '—'}</bdi></ListCell>
                                <ListCell>{request.plan ?? '—'}</ListCell>
                                <ListCell>{request.note ?? '—'}</ListCell>
                                <ListCell><bdi dir="ltr">{request.createdAt}</bdi></ListCell>
                                <ListCell>
                                    <ChoiceSelect aria-label={`حالة طلب ${request.company_name}`} value={request.status} onChange={(event) => setStatus(request, event.target.value)}>
                                        {statuses.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
                                    </ChoiceSelect>
                                </ListCell>
                                {admin.can.companies && (
                                    <ListCell className="is-end">
                                        {request.tenant_id ? <bdi dir="ltr">{request.tenant_id}</bdi> : <AddKey href={`/panel/companies/create?request=${request.id}`}>إنشاء الشركة</AddKey>}
                                    </ListCell>
                                )}
                            </ListRow>
                        ))}
                    </ListBody>
                </ListTable>
                <Pager page={requests} />
            </div>
        </PlatformLayout>
    );
}

RequestsIndex.layout = standalone;
