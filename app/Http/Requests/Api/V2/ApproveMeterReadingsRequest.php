<?php

namespace App\Http\Requests\Api\V2;

use App\Http\Requests\ApproveMeterReadingsRequest as WebApproveMeterReadingsRequest;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * Approving readings (the website's rules, MeterReadingPolicy::approveAny).
 * With `all`, the week's pending readings matching the same filters as
 * `GET /meter-readings` are approved.
 */
class ApproveMeterReadingsRequest extends WebApproveMeterReadingsRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'subscription_status' => ['sometimes', Rule::in(['all', 'active', 'suspended', 'disconnected'])],
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'branch' => ['sometimes', 'integer'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['filter' => array_filter([
            'subscription_status' => $this->input('subscription_status'),
            'branch_id' => $this->input('branch'),
        ], fn (mixed $value): bool => $value !== null)]);
    }
}
