<?php

namespace App\Http\Requests\Api\V2;

use App\Models\ReadingCycle;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The reading round a reviewer works on (the app's "readings to review"
 * screen), open to whoever may see reading cycles (ReadingCyclePolicy::viewAny,
 * the same rule as the screen in ScreenCatalog). The Super Admin may name a
 * branch; everyone else gets their work branch.
 */
class ShowCurrentReadingCycleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('viewAny', ReadingCycle::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'branch' => $this->user()->isSuperAdmin() ? ['sometimes', 'integer', 'exists:branches,id'] : ['prohibited'],
        ];
    }

    public function branchId(): ?int
    {
        return $this->user()->isSuperAdmin() && $this->filled('branch') ? $this->integer('branch') : $this->user()->workBranchId();
    }
}
