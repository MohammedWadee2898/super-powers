<?php

namespace App\Http\Requests\Platform;

use App\Enums\PlatformRole;
use App\Enums\TenantStatus;
use App\Models\Tenant;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Deleting a company for good: the platform owner only, an archived company
 * only (never the adopted install), and its code typed to confirm.
 */
class DeleteCompanyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('platform')?->role === PlatformRole::Owner;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return ['code' => ['required', 'string']];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            /** @var Tenant $tenant */
            $tenant = $this->route('tenant');

            if ($tenant->status !== TenantStatus::Archived || $tenant->usesInstallDefaults()) {
                $validator->errors()->add('code', 'لا تُحذف إلا شركة مؤرشفة.');
            } elseif ($this->input('code') !== $tenant->id) {
                $validator->errors()->add('code', 'اكتب رمز الشركة كما هو لتأكيد الحذف.');
            }
        }];
    }

    public function attributes(): array
    {
        return ['code' => 'رمز الشركة'];
    }
}
