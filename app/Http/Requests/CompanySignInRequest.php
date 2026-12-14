<?php

namespace App\Http\Requests;

use App\Support\Tenancy\TenantProvisioner;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The company code a visitor types on the platform's sign-in step, to be
 * sent on to that company's own sign-in.
 */
class CompanySignInRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['code' => strtolower(trim((string) $this->input('code')))]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return ['code' => ['required', 'string', 'max:32', 'regex:'.TenantProvisioner::ID_PATTERN]];
    }

    public function messages(): array
    {
        return ['code.regex' => 'رمز الشركة حروف إنجليزية صغيرة وأرقام وشرطات.'];
    }

    public function attributes(): array
    {
        return ['code' => 'رمز الشركة'];
    }
}
