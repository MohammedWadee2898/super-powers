<?php

namespace App\Http\Requests\Api\V2;

use App\Http\Requests\ListMeterReadingsRequest as WebListMeterReadingsRequest;
use App\Support\Api\Paginated;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * The week's readings to approve (MeterReadingPolicy::viewAny, as the
 * website's sheet). The app's filters are handed to the sheet's own query
 * as the website's `filter[...]` (ReadingSheetQuery).
 */
class ListMeterReadingsRequest extends WebListMeterReadingsRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            ...Paginated::rules(),
            'week' => ['sometimes', 'date'],
            'status' => ['sometimes', Rule::in(['all', 'pending', 'approved', 'missing', 'unusual'])],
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
