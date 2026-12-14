<?php

namespace App\Http\Requests\Api\V2;

use App\Http\Requests\StoreMobileAdjustmentRequest;

/**
 * A charge, discount or clearing (v1's rules and service), the kind named
 * by the route (`charges`, `discounts`, `clearings`) and keyed by
 * `operation_id`.
 */
class StoreAdjustmentRequest extends StoreMobileAdjustmentRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['mobile_operation_id' => $this->input('operation_id'), 'action' => $this->route()->defaults['adjustment']]);

        parent::prepareForValidation();
    }
}
