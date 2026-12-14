<?php

namespace App\Http\Requests\Api\V2;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ResolveTenantRequest extends FormRequest
{
    /**
     * Anyone may look a company code up: the answer is only where to sign in.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return ['code' => ['required', 'string', 'min:2', 'max:40', 'regex:/^[a-z0-9-]+$/']];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'code.required' => 'اكتب رمز الشركة.',
            'code.min' => 'رمز الشركة غير صحيح.',
            'code.max' => 'رمز الشركة غير صحيح.',
            'code.regex' => 'رمز الشركة غير صحيح.',
        ];
    }
}
