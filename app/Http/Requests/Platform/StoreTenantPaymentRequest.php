<?php

namespace App\Http\Requests\Platform;

use App\Enums\PlatformPaymentMethod;
use App\Models\Plan;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A company's payment recorded by hand: what it paid, how and when, and the
 * plan and months it buys.
 */
class StoreTenantPaymentRequest extends FormRequest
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
            'plan_id' => ['required', 'integer', Rule::exists(Plan::class, 'id')],
            'months' => ['required', 'integer', 'min:1', 'max:36'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999999'],
            'currency' => ['required', 'string', 'max:8'],
            'method' => ['required', Rule::enum(PlatformPaymentMethod::class)],
            'paid_on' => ['required', 'date', 'before_or_equal:today'],
            'reference' => ['nullable', 'string', 'max:120'],
        ];
    }

    public function attributes(): array
    {
        return [
            'plan_id' => 'الخطة',
            'months' => 'المدة بالأشهر',
            'amount' => 'المبلغ',
            'currency' => 'العملة',
            'method' => 'طريقة الدفع',
            'paid_on' => 'تاريخ الدفع',
            'reference' => 'المرجع',
        ];
    }
}
