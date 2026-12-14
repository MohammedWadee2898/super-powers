<?php

namespace App\Http\Requests\Api\V2;

use App\Enums\SubscriptionStatus;
use App\Models\SubscriptionTransaction;
use App\Support\Api\Paginated;
use App\Support\Reports\ReceivablesPage;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Debt aging (SubscriptionTransactionPolicy::viewDebtAging, as the
 * website's ReceivableController), with its filters.
 */
class ListReceivablesRequest extends FormRequest
{
    use MapsWebFilters;

    public function authorize(): bool
    {
        return $this->user()->can('viewDebtAging', SubscriptionTransaction::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...Paginated::rules(),
            'age' => ['sometimes', Rule::in(array_keys(ReceivablesPage::AGE_FILTERS))],
            'status' => ['sometimes', Rule::enum(SubscriptionStatus::class)],
            'branch' => ['sometimes', 'integer'],
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->mapWebFilters(['age' => 'age', 'status' => 'status', 'branch' => 'branch_id']);
    }
}
