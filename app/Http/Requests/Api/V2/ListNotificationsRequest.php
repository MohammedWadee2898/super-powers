<?php

namespace App\Http\Requests\Api\V2;

use App\Support\Api\Paginated;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The user's own notifications, a page at a time.
 */
class ListNotificationsRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return Paginated::rules();
    }
}
