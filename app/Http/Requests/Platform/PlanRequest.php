<?php

namespace App\Http\Requests\Platform;

use App\Enums\BillingPeriod;
use App\Enums\PlanFeature;
use App\Http\Controllers\LandingController;
use App\Models\Plan;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * A plan as the owner sets it up. An empty limit is no limit. The landing
 * page shows at most LandingController::MAX_PLANS plans.
 */
class PlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $limit = ['nullable', 'integer', 'min:1', 'max:10000000'];

        return [
            'name' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:500'],
            'price' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'currency' => ['nullable', 'string', 'max:8'],
            'billing_period' => ['required', Rule::enum(BillingPeriod::class)],
            'max_subscriptions' => $limit,
            'max_branches' => $limit,
            'max_users' => $limit,
            'features' => ['present', 'array'],
            'features.*' => ['distinct', Rule::enum(PlanFeature::class)],
            'sort_order' => ['required', 'integer', 'min:0', 'max:1000'],
            'show_on_landing' => ['boolean'],
            'highlighted' => ['boolean'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $plan = $this->route('plan');
            $others = Plan::query()->where('show_on_landing', true)->when($plan instanceof Plan, fn ($query) => $query->whereKeyNot($plan->id))->count();

            if ($this->boolean('show_on_landing') && $others >= LandingController::MAX_PLANS) {
                $validator->errors()->add('show_on_landing', 'تعرض صفحة الهبوط '.LandingController::MAX_PLANS.' خطط على الأكثر. أخفِ خطة أخرى أولاً.');
            }
        }];
    }

    public function attributes(): array
    {
        return [
            'name' => 'اسم الخطة',
            'description' => 'الوصف',
            'price' => 'السعر',
            'currency' => 'العملة',
            'billing_period' => 'مدة الفوترة',
            'max_subscriptions' => 'حد المشتركين',
            'max_branches' => 'حد الفروع',
            'max_users' => 'حد المستخدمين',
            'features' => 'الميزات',
            'sort_order' => 'الترتيب',
        ];
    }
}
