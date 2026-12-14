<?php

namespace App\Http\Requests\Api\V2;

use App\Http\Requests\StoreMobileMeterReadingRequest;

/**
 * A reading without an assignment upload (v1's rules and service), keyed by `operation_id`.
 */
class RecordReadingRequest extends StoreMobileMeterReadingRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['mobile_operation_id' => $this->input('operation_id')]);

        parent::prepareForValidation();
    }
}
