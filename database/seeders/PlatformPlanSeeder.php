<?php

namespace Database\Seeders;

use App\Enums\BillingPeriod;
use App\Enums\PlanFeature;
use App\Models\Plan;
use Illuminate\Database\Seeder;

/**
 * Three example plans (SYSTEM-DESIGN.md, section 8) for the owner to edit
 * in the panel: the prices are left for the owner to set, and the limits
 * are examples. Added only to an empty plans table.
 */
class PlatformPlanSeeder extends Seeder
{
    public function run(): void
    {
        if (Plan::query()->exists()) {
            return;
        }

        $plans = [
            ['name' => 'الأساسية', 'description' => 'لمولّد واحد يبدأ بتنظيم قراءاته وتحصيله.', 'max_subscriptions' => 300, 'max_branches' => 1, 'max_users' => 3, 'features' => [PlanFeature::MobileApp]],
            ['name' => 'المتقدمة', 'description' => 'لشركة بعدة فروع وفريق تحصيل في الميدان.', 'max_subscriptions' => 1500, 'max_branches' => 5, 'max_users' => 15, 'features' => [PlanFeature::MobileApp, PlanFeature::Messages, PlanFeature::AdvancedReports, PlanFeature::Brand], 'highlighted' => true],
            ['name' => 'الشركات', 'description' => 'لشبكة مولدات كبيرة تحتاج نطاقها الخاص.', 'max_subscriptions' => null, 'max_branches' => null, 'max_users' => null, 'features' => PlanFeature::cases()],
        ];

        foreach ($plans as $order => $plan) {
            Plan::query()->create([
                ...$plan,
                'features' => array_map(fn (PlanFeature $feature): string => $feature->value, $plan['features']),
                'billing_period' => BillingPeriod::Monthly,
                'sort_order' => $order + 1,
                'show_on_landing' => true,
                'highlighted' => $plan['highlighted'] ?? false,
            ]);
        }
    }
}
