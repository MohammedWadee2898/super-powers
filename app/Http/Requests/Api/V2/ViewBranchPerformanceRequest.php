<?php

namespace App\Http\Requests\Api\V2;

use App\Http\Controllers\BranchPerformanceController;
use App\Models\SubscriptionTransaction;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The branch ranking (SubscriptionTransactionPolicy::viewBranchPerformance).
 */
class ViewBranchPerformanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('viewBranchPerformance', SubscriptionTransaction::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return ['sort' => ['sometimes', Rule::in(array_keys(BranchPerformanceController::SORTS))]];
    }
}
