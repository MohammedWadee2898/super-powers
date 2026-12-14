<?php

namespace App\Http\Requests\Api\V2;

use App\Http\Requests\ViewLedgerRequest as WebViewLedgerRequest;
use App\Support\Api\Paginated;
use App\Support\Ledger\LedgerPage;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * The financial log (the website's rules, SubscriptionTransactionPolicy::viewAny).
 */
class ViewLedgerRequest extends WebViewLedgerRequest
{
    use MapsWebFilters;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            ...Paginated::rules(),
            'period' => ['sometimes', Rule::in(array_keys(LedgerPage::PERIODS))],
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'branch' => ['sometimes', 'integer'],
            'type' => ['sometimes', 'string', 'max:40'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->mapWebFilters(['branch' => 'branch_id', 'type' => 'type']);
    }
}
