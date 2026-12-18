import { ListBody, ListCell, ListColumn, ListHeader, ListRow, ListTable } from '@/Components/UI';

/** What each audit action is called. */
export const ACTIONS = {
    'admin.login': 'دخول إلى اللوحة',
    'company.created': 'إنشاء شركة',
    'company.status': 'تغيير حالة شركة',
    'company.plan': 'تغيير خطة شركة',
    'company.expired': 'إيقاف شركة بعد فترة السماح',
    'company.archived': 'أرشفة شركة (بعد نسخة أخيرة)',
    'company.deleted': 'حذف شركة نهائياً',
    'company.delete_failed': 'تعذّر حذف شركة',
    'company.contact': 'تعديل تواصل شركة',
    'payment.recorded': 'تسجيل دفعة وتمديد الاشتراك',
    'payment.voided': 'التراجع عن دفعة',
    'company.failed': 'تعذّر تجهيز شركة',
    'credentials.viewed': 'نسخ بيانات دخول مدير شركة',
    'request.status': 'تغيير حالة طلب اشتراك',
    'plan.created': 'إضافة خطة',
    'plan.updated': 'تعديل خطة',
    'plan.deleted': 'حذف خطة',
    'identity.updated': 'تعديل هوية المنصة',
};

/** What each fact in a line's details is called. */
const FACTS = {
    domain: 'النطاق',
    status: 'الحالة',
    plan: 'الخطة',
    name: 'الاسم',
    database: 'قاعدة البيانات',
    number: 'رقم الدفعة',
    amount: 'المبلغ',
    phone: 'الجوال',
    email: 'البريد',
    request: 'الطلب',
    username: 'المستخدم',
    before: 'قبل',
    error: 'الخطأ',
    logos: 'الشعارات',
    ended_on: 'انتهى في',
    grace_days: 'أيام السماح',
    suspended_at: 'أُوقفت في',
};

/** A line's details in a few words: from → to, else the key facts. */
function describe(details) {
    if (!details) {
        return '';
    }
    if ('from' in details || 'to' in details) {
        return `${details.from ?? '—'} ← ${details.to ?? '—'}`;
    }

    return Object.entries(details)
        .filter(([, value]) => value !== null && typeof value !== 'object')
        .map(([key, value]) => `${FACTS[key] ?? key}: ${value}`)
        .join('، ');
}

/** The platform audit log's lines: when, who, what, to which company. `compact` leaves out the company and the address. */
export default function AuditLines({ lines, compact = false }) {
    return (
        <ListTable aria-label="سجل المنصة">
            <ListHeader>
                <ListColumn id="at" isRowHeader>الوقت</ListColumn>
                <ListColumn id="action">الإجراء</ListColumn>
                <ListColumn id="admin">الحساب</ListColumn>
                {!compact && <ListColumn id="tenant">الشركة</ListColumn>}
                <ListColumn id="details">التفاصيل</ListColumn>
                {!compact && <ListColumn id="ip">العنوان</ListColumn>}
            </ListHeader>
            <ListBody empty="لا شيء بعد.">
                {lines.map((line) => (
                    <ListRow key={line.id} id={line.id}>
                        <ListCell><bdi dir="ltr">{line.at}</bdi></ListCell>
                        <ListCell>{ACTIONS[line.action] ?? line.action}</ListCell>
                        <ListCell>{line.admin ?? '—'}</ListCell>
                        {!compact && <ListCell><bdi dir="ltr">{line.tenantId ?? '—'}</bdi></ListCell>}
                        <ListCell>{describe(line.details)}</ListCell>
                        {!compact && <ListCell><bdi dir="ltr">{line.ip ?? '—'}</bdi></ListCell>}
                    </ListRow>
                ))}
            </ListBody>
        </ListTable>
    );
}
