import { Link, usePage } from '@inertiajs/react';
import { Notice } from '@/Components/UI';
import { daysPhrase } from '@/lib/format';

/**
 * The company's subscription to the platform, for its Super Admins
 * (`platformSubscription`, shared by HandleInertiaRequests): a banner while it ends
 * soon, and «انتهى الاشتراك — فترة سماح» after its end until it is suspended.
 */
export default function SubscriptionBanner() {
    const { platformSubscription: subscription } = usePage().props;

    const grace = subscription?.state === 'grace';

    // Anything but a complete platform subscription (e.g. a page prop of another shape) shows nothing.
    if (!grace && !(subscription?.state === 'ending_soon' && Number.isFinite(subscription.days_left))) {
        return null;
    }

    const what = subscription.on_trial ? 'الفترة التجريبية' : 'اشتراك الشركة';

    return (
        <div className="mb-4" data-testid="subscription-banner">
            <Notice tone={grace ? 'danger' : 'warn'} role={grace ? 'alert' : 'status'} title={grace ? 'انتهى الاشتراك — فترة سماح' : `ينتهي ${what} ${daysPhrase(subscription.days_left)}`}>
                {grace
                    ? <>انتهى يوم <bdi dir="ltr">{subscription.ends_on}</bdi>. تعمل الشركة حتى <bdi dir="ltr">{subscription.grace_ends_on}</bdi> ثم يُوقَف الحساب وتبقى البيانات محفوظة. </>
                    : <>آخر يوم <bdi dir="ltr">{subscription.ends_on}</bdi>. </>}
                جدّده بالتواصل مع إدارة Super Powers. <Link href="/settings/billing" className="font-bold underline">الاشتراك والدفعات</Link>
            </Notice>
        </div>
    );
}
