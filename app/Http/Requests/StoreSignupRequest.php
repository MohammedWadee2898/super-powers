<?php

namespace App\Http\Requests;

use App\Support\Landing\PlaceholderPlans;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * A generator company's request to join the platform, sent from the landing
 * page. Anyone may send one, up to MAX_ATTEMPTS from one address in
 * DECAY_SECONDS; past that the form says to wait, and the visitor stays on
 * the landing page (a plain 429 would show the app's error page instead).
 */
class StoreSignupRequest extends FormRequest
{
    /** The requests one address may send in DECAY_SECONDS. */
    public const MAX_ATTEMPTS = 10;

    public const DECAY_SECONDS = 600;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Count the attempt, and refuse it once the address has sent too many.
     *
     * @throws ValidationException
     */
    protected function prepareForValidation(): void
    {
        $key = 'landing-request:'.$this->ip();

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            throw ValidationException::withMessages([
                'form' => 'أُرسلت طلبات كثيرة من هذا الجهاز. حاول بعد '.ceil(RateLimiter::availableIn($key) / 60).' دقيقة، أو تواصل عبر واتساب.',
            ]);
        }

        RateLimiter::hit($key, self::DECAY_SECONDS);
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
