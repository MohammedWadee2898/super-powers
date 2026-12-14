<?php

namespace App\Support\Landing;

/**
 * The plans the landing page shows until the platform's `plans` table exists.
 *
 * Seam: a later phase replaces every use of this class with the plans the
 * owner manages from the platform dashboard (SYSTEM-DESIGN.md, section 8),
 * in the same shape. Nothing here is a real offer: the prices are left out
 * on purpose and the limits are examples.
 */
final class PlaceholderPlans
{
    /**
     * The plans in the order the page shows them.
     *
     * @return list<array{id: string, name: string, description: string, price: ?string, currency: ?string, period: string, limits: list<array{label: string, value: string}>, features: list<string>, featured: bool, order: int}>
     */
    public static function all(): array
    {
        $plans = [
            [
                'id' => 'basic',
                'name' => 'الأساسية',
                'description' => 'لمولّد واحد يبدأ بتنظيم قراءاته وتحصيله.',
                'price' => null,
                'currency' => null,
                'period' => 'شهرياً',
                'limits' => [
                    ['label' => 'المشتركون', 'value' => 'حتى حدّ صغير'],
                    ['label' => 'الفروع', 'value' => '1'],
                    ['label' => 'المستخدمون', 'value' => 'محدود'],
                ],
                'features' => ['القراءات والفواتير', 'التحصيل والصناديق', 'تطبيق الهاتف', 'شعار ولون الشركة', 'دعم بالبريد'],
                'featured' => false,
                'order' => 1,
            ],
            [
                'id' => 'advanced',
                'name' => 'المتقدمة',
                'description' => 'لشركة بعدة فروع وفريق تحصيل في الميدان.',
                'price' => null,
                'currency' => null,
                'period' => 'شهرياً',
                'limits' => [
                    ['label' => 'المشتركون', 'value' => 'حدّ متوسط'],
                    ['label' => 'الفروع', 'value' => 'عدة فروع'],
                    ['label' => 'المستخدمون', 'value' => 'أكثر'],
                ],
                'features' => ['كل ما في الأساسية', 'رسائل SMS وواتساب', 'هوية الشركة كاملة', 'التقارير المتقدمة والتدقيق', 'دعم بأولوية'],
                'featured' => true,
                'order' => 2,
            ],
            [
                'id' => 'enterprise',
                'name' => 'الشركات',
                'description' => 'لشبكة مولدات كبيرة تحتاج نطاقها الخاص.',
                'price' => null,
                'currency' => null,
                'period' => 'شهرياً',
                'limits' => [
                    ['label' => 'المشتركون', 'value' => 'غير محدود'],
                    ['label' => 'الفروع', 'value' => 'غير محدود'],
                    ['label' => 'المستخدمون', 'value' => 'غير محدود'],
                ],
                'features' => ['كل ما في المتقدمة', 'نطاق خاص بالشركة', 'صلاحيات مفصّلة لكل موظف', 'دعم مخصص'],
                'featured' => false,
                'order' => 3,
            ],
        ];

        usort($plans, fn (array $first, array $second): int => $first['order'] <=> $second['order']);

        return $plans;
    }
}
