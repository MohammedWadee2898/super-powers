<?php

namespace App\Http\Requests\Api\V2;

use App\Http\Requests\BranchClosingActionRequest;
use App\Support\Closing\BranchClosingActions;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * An action on the branch's boxes (the website's rules), for the branch in
 * the address. Who may do it is checked before it runs
 * (BranchClosingActions::allowed); a branch outside the user's own is not
 * found.
 */
class BranchCashBoxActionRequest extends BranchClosingActionRequest
{
    public function authorize(): bool
    {
        return BranchClosingActions::allowed($this->user(), (string) $this->route('action'), (int) $this->route('branch'));
    }

    /**
     * The box (`receive`) or box entry (`electronic`) acted on, besides the website's fields.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'record' => in_array($this->route('action'), ['receive', 'electronic'], true) ? ['required', 'integer'] : ['prohibited'],
        ];
    }

    protected function prepareForValidation(): void
    {
        // A collector confirms their own box on /cash-boxes/{box}/confirm, not here.
        abort_unless(in_array($this->route('action'), ['receive', 'receive-type', 'electronic', 'start'], true), 404);
        $branchId = (int) $this->route('branch');
        abort_unless($this->user()->isSuperAdmin() || $this->user()->workBranchId() === $branchId, 404);
        $this->merge(['branch_id' => $branchId]);
    }
}
