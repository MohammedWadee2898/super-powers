<?php

namespace App\Http\Requests\Api\V2;

use App\Enums\DisconnectionItemStatus;
use App\Support\Api\Paginated;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * One disconnection list's items (DisconnectionListPolicy::view). Its
 * filters are handed to the website's item query as `filter[...]`.
 */
class ShowDisconnectionListRequest extends FormRequest
{
    use MapsWebFilters;

    public function authorize(): bool
    {
        return $this->user()->can('view', $this->route('disconnectionList'));
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...Paginated::rules(),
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
