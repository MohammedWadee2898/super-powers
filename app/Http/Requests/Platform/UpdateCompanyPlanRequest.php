<?php

namespace App\Http\Requests\Platform;

use App\Models\Plan;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A company's plan and its dates. No plan leaves the company without limits.
 */
class UpdateCompanyPlanRequest extends FormRequest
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
        return [
            'plan_id' => ['nullable', 'integer', Rule::exists(Plan::class, 'id')],
            'starts_at' => ['required_with:plan_id', 'nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'trial_ends_at' => ['nullable', 'date'],
        ];
    }

    public function attributes(): array
    {
        return [
            'plan_id' => 'الخطة',
            'starts_at' => 'تاريخ البدء',
            'ends_at' => 'تاريخ الانتهاء',
            'trial_ends_at' => 'نهاية التجربة',
        ];
    }
}
