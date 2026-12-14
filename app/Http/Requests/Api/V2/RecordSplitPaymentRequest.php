<?php

namespace App\Http\Requests\Api\V2;

use App\Http\Requests\StoreMobileSplitPaymentRequest;

/**
 * The field app's split transfer (v1's rules and service), keyed by `operation_id`.
 */
class RecordSplitPaymentRequest extends StoreMobileSplitPaymentRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['mobile_operation_id' => $this->input('operation_id')]);

        parent::prepareForValidation();
    }
}
