<?php

namespace App\Http\Requests\Platform;

use App\Enums\PlatformPaymentMethod;
use App\Models\Plan;
use App\Support\Platform\CompanyLifecycle;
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
            // Not after the companies' business day (Gaza), whatever the server's clock says.
            'paid_on' => ['required', 'date', 'before_or_equal:'.CompanyLifecycle::today()->toDateString()],
            'reference' => ['nullable', 'string', 'max:120'],
            // Explicitly asked: the plan stays without an end date, whatever the months.
            'open_ended' => ['sometimes', 'boolean'],
            'operation_id' => ['nullable', 'uuid'],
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
            'open_ended' => 'بلا انتهاء',
        ];
    }
}
