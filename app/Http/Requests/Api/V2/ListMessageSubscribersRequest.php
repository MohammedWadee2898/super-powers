<?php

namespace App\Http\Requests\Api\V2;

use App\Http\Requests\ListMobileSubscriberMessagesRequest;
use App\Support\Api\Paginated;
use Illuminate\Contracts\Validation\ValidationRule;

class ListMessageSubscribersRequest extends ListMobileSubscriberMessagesRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [...parent::rules(), ...Paginated::rules()];
    }
}
