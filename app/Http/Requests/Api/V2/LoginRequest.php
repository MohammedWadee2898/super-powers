<?php

namespace App\Http\Requests\Api\V2;

use App\Http\Requests\StoreMobileSessionRequest;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * The field app's sign-in, with the name the device shows in "my devices".
 */
class LoginRequest extends StoreMobileSessionRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [...parent::rules(), 'device_name' => ['nullable', 'string', 'max:100'], 'client' => ['nullable', 'in:web']];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'username.required' => 'اكتب اسم المستخدم.',
            'password.required' => 'اكتب كلمة المرور.',
            'device_name.max' => 'اسم الجهاز طويل جدًا.',
        ];
    }
}
