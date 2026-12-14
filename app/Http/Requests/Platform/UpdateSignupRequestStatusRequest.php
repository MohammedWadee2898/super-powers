<?php

namespace App\Http\Requests\Platform;

use App\Enums\SignupRequestStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Where a landing request has got to: new, contacted, converted or rejected.
 */
class UpdateSignupRequestStatusRequest extends FormRequest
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
        return ['status' => ['required', Rule::enum(SignupRequestStatus::class)]];
    }

    public function attributes(): array
    {
        return ['status' => 'الحالة'];
    }
}
