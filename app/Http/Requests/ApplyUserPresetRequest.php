<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Giving an employee a built-in permission set: which one (the user type's
 * when none is named) and whether it is added (merge) or swapped in (replace).
 * The controller authorizes; an unknown set is refused there.
 */
class ApplyUserPresetRequest extends FormRequest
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
            'preset' => ['nullable', 'string', 'max:40'],
            'mode' => ['nullable', Rule::in(['merge', 'replace'])],
        ];
    }

    public function attributes(): array
    {
        return ['preset' => 'مجموعة الصلاحيات', 'mode' => 'طريقة التطبيق'];
    }
}
