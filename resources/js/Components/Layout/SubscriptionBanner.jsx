import { Link, usePage } from '@inertiajs/react';
import { Notice } from '@/Components/UI';

/** «بعد 3 أيام», «اليوم», «غداً». */
function inDays(days) {
    if (days <= 0) {
        return 'اليوم';
    }

    return days === 1 ? 'غداً' : days === 2 ? 'بعد يومين' : days <= 10 ? `بعد ${days} أيام` : `بعد ${days} يومًا`;
}

/**
 * The company's subscription to the platform, for its Super Admins
 * (`subscription`, shared by HandleInertiaRequests): a banner while it ends
 * soon, and «انتهى الاشتراك — فترة سماح» after its end until it is suspended.
 */
export default function SubscriptionBanner() {
    const { subscription } = usePage().props;

    if (!subscription || subscription.state === 'active') {
        return null;
    }

    const grace = subscription.state === 'grace';
    const what = subscription.on_trial ? 'الفترة التجريبية' : 'اشتراك الشركة';

    return (
        <div className="mb-4" data-testid="subscription-banner">
            <Notice tone={grace ? 'danger' : 'warn'} role={grace ? 'alert' : 'status'} title={grace ? 'انتهى الاشتراك — فترة سماح' : `ينتهي ${what} ${inDays(subscription.days_left)}`}>
                {grace
                    ? <>انتهى يوم <bdi dir="ltr">{subscription.ends_on}</bdi>. تعمل الشركة حتى <bdi dir="ltr">{subscription.grace_ends_on}</bdi> ثم يُوقَف الحساب وتبقى البيانات محفوظة. </>
                    : <>آخر يوم <bdi dir="ltr">{subscription.ends_on}</bdi>. </>}
                جدّده بالتواصل مع إدارة Super Powers. <Link href="/settings/billing" className="font-bold underline">الاشتراك والدفعات</Link>
            </Notice>
        </div>
    );
}
