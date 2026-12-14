<?php

namespace App\Http\Requests\Api\V2;

use App\Support\Closing\BranchBoxes;
use App\Support\Closing\BranchClosingAccess;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A branch's boxes, for whoever receives, manages or audits boxes
 * (BranchClosingAccess::view, as the website's ViewCashBoxesRequest).
 */
class ListBranchCashBoxesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return BranchClosingAccess::view($this->user());
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'week' => ['sometimes', 'date_format:Y-m-d'],
            'place' => ['sometimes', Rule::in(BranchBoxes::PLACES)],
        ];
    }
}
