<?php

namespace App\Http\Requests\Platform;

use App\Enums\TenantStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * A company's new status: trial, active, suspended or cancelled. Archived
 * is the scheduler's alone (platform:archive-companies, after a final backup).
 */
class UpdateCompanyStatusRequest extends FormRequest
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
        return ['status' => ['required', Rule::enum(TenantStatus::class)->except([TenantStatus::Archived])]];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            // A permanent delete under way: nothing reopens the company meanwhile.
            if ($this->route('tenant')?->isBeingDeleted()) {
                $validator->errors()->add('status', 'الشركة قيد الحذف النهائي.');
            }
        }];
    }

    public function attributes(): array
    {
        return ['status' => 'الحالة'];
    }
}
