<?php

namespace App\Http\Requests\Api\V2;

use App\Http\Requests\StoreMobileSubscriberMessageRequest;

/**
 * A text message to one subscriber (v1's rules and service), keyed by `operation_id`.
 */
class SendMessageRequest extends StoreMobileSubscriberMessageRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['mobile_operation_id' => $this->input('operation_id')]);

        parent::prepareForValidation();
    }
}
