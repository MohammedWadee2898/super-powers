<?php

namespace App\Http\Requests\Platform;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * How the platform reaches a company: its phone (WhatsApp links) and email (renewal reminders).
 */
class UpdateCompanyContactRequest extends FormRequest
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
            'contact_phone' => ['nullable', 'string', 'max:20', 'regex:/^\+?[0-9٠-٩\s-]{6,20}$/u'],
            'contact_email' => ['nullable', 'string', 'email', 'max:190'],
        ];
    }

    public function attributes(): array
    {
        return ['contact_phone' => 'هاتف الشركة', 'contact_email' => 'بريد الشركة'];
    }
}
