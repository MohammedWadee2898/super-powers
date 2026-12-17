<?php

namespace App\Http\Requests\Api\V2;

use App\Support\Api\PasswordChangeTicket;
use App\Support\NotCommonPassword;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/**
 * A temporary password replaced from the app: the sign-in's change ticket,
 * the temporary password, and the new one with its confirmation, under the
 * website's own rules (PasswordController). The device's details are the
 * sign-in's (LoginRequest): it signs in once the password is changed.
 */
class ChangeTemporaryPasswordRequest extends FormRequest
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
            'change_ticket' => ['required', 'string', 'max:2000'],
            'current_password' => ['required', 'string'],
            'password' => [
                'required', Password::defaults(),
                // The ticket's account has no username in this form: checked against it here.
                new NotCommonPassword(array_values(array_filter([PasswordChangeTicket::user((string) $this->input('change_ticket'))?->username]))),
                'confirmed', 'different:current_password',
            ],
            'remember' => ['nullable', 'boolean'],
            'device_name' => ['nullable', 'string', 'max:100'],
            'client' => ['nullable', 'in:web'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'current_password.required' => 'اكتب كلمة المرور المؤقتة.',
            'password.required' => 'اكتب كلمة المرور الجديدة.',
            'password.different' => 'اختر كلمة مرور جديدة غير المؤقتة.',
        ];
    }

    public function attributes(): array
    {
        return ['password' => 'كلمة المرور الجديدة', 'current_password' => 'كلمة المرور المؤقتة'];
    }
}
