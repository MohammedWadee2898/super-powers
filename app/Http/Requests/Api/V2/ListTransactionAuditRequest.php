<?php

namespace App\Http\Requests\Api\V2;

use App\Http\Controllers\TransactionAuditController;
use App\Models\SubscriptionTransaction;
use App\Support\Api\Paginated;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The transaction audit log (SubscriptionTransactionPolicy::viewTransactionAudit,
 * as the website's TransactionAuditController), with its filters.
 */
class ListTransactionAuditRequest extends FormRequest
{
    use MapsWebFilters;

    public function authorize(): bool
    {
        return $this->user()->can('viewTransactionAudit', SubscriptionTransaction::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...Paginated::rules(),
            'period' => ['sometimes', Rule::in(array_keys(TransactionAuditController::PERIODS))],
            'kind' => ['sometimes', Rule::in(array_keys(TransactionAuditController::KINDS))],
            'branch' => ['sometimes', 'integer'],
            'user_id' => ['sometimes', 'integer'],
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->mapWebFilters(['branch' => 'branch_id', 'user_id' => 'user_id']);
    }
}
