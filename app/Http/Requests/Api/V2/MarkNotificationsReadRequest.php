<?php

namespace App\Http\Requests\Api\V2;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Marks the user's own notifications read: the given ones, or all.
 */
class MarkNotificationsReadRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return ['ids' => ['sometimes', 'array', 'max:100'], 'ids.*' => ['string', 'uuid']];
    }
}
