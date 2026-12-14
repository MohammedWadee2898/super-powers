<?php

namespace App\Http\Requests\Api\V2;

use App\Enums\DisconnectionItemStatus;
use App\Http\Requests\PreviewDisconnectionItemsRequest as WebPreviewDisconnectionItemsRequest;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * Previewing a list's items (the website's rules, DisconnectionListPolicy::view).
 * With `all`, the same `status`, `timing` and `search` as
 * `GET /disconnection-lists/{list}` narrow the items, so a preview never
 * reaches an item that list did not show.
 */
class PreviewDisconnectionItemsRequest extends WebPreviewDisconnectionItemsRequest
{
    use MapsWebFilters;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'status' => ['sometimes', Rule::enum(DisconnectionItemStatus::class)],
            'timing' => ['sometimes', Rule::in(['overdue', 'today', 'upcoming'])],
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->mapWebFilters(['status' => 'status', 'timing' => 'timing']);
    }
}
