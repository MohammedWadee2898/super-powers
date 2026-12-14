<?php

use App\Models\Plan;
use Illuminate\Database\Migrations\Migration;

/**
 * Every plan has the company's name and logo and none has its colours, so
 * the old "brand" feature is taken out of the plans that list it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Plan::query()->whereJsonContains('features', 'brand')->each(function (Plan $plan): void {
            $plan->update(['features' => array_values(array_diff($plan->features, ['brand']))]);
        });
    }

    public function down(): void
    {
        //
    }
};
