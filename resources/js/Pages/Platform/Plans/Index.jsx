import { useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import { Chip } from '@heroui/react';
import PlatformLayout, { standalone } from '@/Components/Platform/PlatformLayout';
import { AddKey, ConfirmDialog, DeleteKey, EditKey, ListBody, ListCell, ListColumn, ListHeader, ListRow, ListTable } from '@/Components/UI';

const limit = (value) => (value === null ? 'غير محدود' : <bdi dir="ltr">{value}</bdi>);

/**
 * The plans the owner offers, in their order: price and period, limits,
 * features, whether the landing page shows them, and how many companies are on each.
 */
export default function PlansIndex({ plans, features }) {
    const { admin } = usePage().props;
    const [deleting, setDeleting] = useState(null);
    const featureLabel = Object.fromEntries(features.map((feature) => [feature.value, feature.label]));

    return (
        <PlatformLayout
            title="الخطط"
            description="ما تحدده هنا تقرؤه صفحة الهبوط وحدود الشركات مباشرة."
            actions={admin.can.plans && <AddKey href="/panel/plans/create">خطة جديدة</AddKey>}
        >
            <div className="sp-card sp-table-wrap">
                <ListTable aria-label="الخطط">
                    <ListHeader>
                        <ListColumn id="name" isRowHeader>الخطة</ListColumn>
                        <ListColumn id="price">السعر</ListColumn>
                        <ListColumn id="limits">المشتركون / الفروع / المستخدمون</ListColumn>
                        <ListColumn id="features">الميزات</ListColumn>
                        <ListColumn id="landing">صفحة الهبوط</ListColumn>
                        <ListColumn id="companies">الشركات</ListColumn>
                        {admin.can.plans && <ListColumn actions />}
                    </ListHeader>
                    <ListBody empty="لا توجد خطط بعد.">
                        {plans.map((plan) => (
                            <ListRow key={plan.id} id={plan.id}>
                                <ListCell>
                                    <b>{plan.name}</b>
                                    {plan.highlighted && <Chip size="sm" className="ms-2" color="warning">الأكثر طلباً</Chip>}
                                </ListCell>
                                <ListCell>
                                    {plan.price === null ? <span className="sp-muted">عند الطلب</span> : <bdi dir="ltr">{plan.price} {plan.currency ?? ''}</bdi>} <span className="sp-muted">{plan.period}</span>
                                </ListCell>
                                <ListCell>{limit(plan.max_subscriptions)} / {limit(plan.max_branches)} / {limit(plan.max_users)}</ListCell>
                                <ListCell>{plan.features.length ? plan.features.map((feature) => featureLabel[feature]).join('، ') : '—'}</ListCell>
                                <ListCell>{plan.show_on_landing ? `تظهر (${plan.sort_order})` : <span className="sp-muted">مخفية</span>}</ListCell>
                                <ListCell><bdi dir="ltr">{plan.companies}</bdi></ListCell>
                                {admin.can.plans && (
                                    <ListCell className="is-end">
                                        <EditKey onPress={() => router.visit(`/panel/plans/${plan.id}/edit`)} />
                                        <DeleteKey isDisabled={plan.companies > 0} onPress={() => setDeleting(plan)} />
                                    </ListCell>
                                )}
                            </ListRow>
                        ))}
                    </ListBody>
                </ListTable>
            </div>
            <ConfirmDialog
                show={deleting !== null}
                tone="danger"
                icon="trash"
                title={`حذف خطة ${deleting?.name ?? ''}؟`}
                message="تختفي من صفحة الهبوط ومن قائمة الخطط."
                confirmLabel="نعم، احذف"
                onConfirm={() => {
                    router.delete(`/panel/plans/${deleting.id}`, { preserveScroll: true });
                    setDeleting(null);
                }}
                onCancel={() => setDeleting(null)}
            />
        </PlatformLayout>
    );
}

PlansIndex.layout = standalone;
