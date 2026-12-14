<?php

namespace App\Http\Requests\Api\V2;

use App\Http\Requests\SwitchBranchViewRequest;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * The website's branch switch (Super Admin only, outside a branch domain),
 * with the choice sent explicitly: a branch id, or null for all branches.
 */
class SetWorkBranchRequest extends SwitchBranchViewRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return ['branch_id' => ['present', 'nullable', 'integer', 'exists:branches,id']];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'branch_id.present' => 'اختر الفرع، أو كل الفروع.',
            'branch_id.integer' => 'الفرع المختار غير موجود.',
            'branch_id.exists' => 'الفرع المختار غير موجود.',
        ];
    }
}
