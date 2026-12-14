<?php

namespace Database\Factories;

use App\Enums\BillingPeriod;
use App\Models\Plan;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A plan with no limits and no features, hidden from the landing page.
 *
 * @extends Factory<Plan>
 */
class PlanFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->word(),
            'description' => null,
            'price' => null,
            'currency' => null,
            'billing_period' => BillingPeriod::Monthly,
            'max_subscriptions' => null,
            'max_branches' => null,
            'max_users' => null,
            'features' => [],
            'sort_order' => 10,
            'show_on_landing' => false,
            'highlighted' => false,
        ];
    }
}
