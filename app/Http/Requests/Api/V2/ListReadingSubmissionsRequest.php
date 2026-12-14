<?php

namespace App\Http\Requests\Api\V2;

use App\Support\Api\Paginated;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A reading cycle's field readings (ReadingCyclePolicy::view, as the
 * website's ReadingSubmissionController@index).
 */
class ListReadingSubmissionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('view', $this->route('readingCycle'));
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [...Paginated::rules(), 'status' => ['sometimes', Rule::in(['needs_review', 'accepted', 'rejected', 'all'])]];
    }
}
