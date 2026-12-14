<?php

namespace App\Http\Requests;

use App\Support\Landing\PlaceholderPlans;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A generator company's request to join the platform, sent from the landing
 * page. Anyone may send one; the route limits how often.
 */
class StoreSignupRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'company_name' => ['required', 'string', 'max:120'],
            'contact_name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:20', 'regex:/^\+?[0-9][0-9\s-]{6,18}$/'],
            'subscriber_count' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'plan' => ['nullable', 'string', Rule::in(array_column(PlaceholderPlans::all(), 'id'))],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * Get custom attributes for validator errors.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'company_name' => 'اسم الشركة',
            'contact_name' => 'اسم المسؤول',
            'phone' => 'رقم الهاتف',
            'subscriber_count' => 'عدد المشتركين',
            'plan' => 'الخطة',
            'note' => 'الملاحظة',
        ];
    }
}
