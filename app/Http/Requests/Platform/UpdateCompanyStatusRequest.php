<?php

namespace App\Http\Requests\Platform;

use App\Enums\TenantStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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

    public function attributes(): array
    {
        return ['status' => 'الحالة'];
    }
}
