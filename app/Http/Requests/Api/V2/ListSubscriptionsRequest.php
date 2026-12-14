<?php

namespace App\Http\Requests\Api\V2;

use App\Http\Requests\ListMobileSubscriptionsRequest;
use App\Support\Api\Paginated;
use Illuminate\Contracts\Validation\ValidationRule;

class ListSubscriptionsRequest extends ListMobileSubscriptionsRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [...parent::rules(), ...Paginated::rules()];
    }
}
