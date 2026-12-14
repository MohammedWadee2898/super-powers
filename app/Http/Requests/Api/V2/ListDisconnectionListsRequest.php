<?php

namespace App\Http\Requests\Api\V2;

use App\Models\DisconnectionList;
use App\Support\Api\Paginated;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The disconnection lists (DisconnectionListPolicy::viewAny).
 */
class ListDisconnectionListsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('viewAny', DisconnectionList::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [...Paginated::rules(), 'state' => ['sometimes', Rule::in(['open', 'closed'])]];
    }
}
