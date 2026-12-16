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

    /** The contact's rules, shared with a new company's form (StoreCompanyRequest). */
    public const RULES = [
        'contact_phone' => ['nullable', 'string', 'max:20', 'regex:/^\+?[0-9٠-٩\s-]{6,20}$/u'],
        'contact_email' => ['nullable', 'string', 'email', 'max:190'],
    ];

    public const ATTRIBUTES = ['contact_phone' => 'هاتف الشركة', 'contact_email' => 'بريد الشركة'];

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return self::RULES;
    }

    public function attributes(): array
    {
        return self::ATTRIBUTES;
    }
}
