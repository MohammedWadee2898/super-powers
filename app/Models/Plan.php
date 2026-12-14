<?php

namespace App\Models;

use App\Enums\BillingPeriod;
use App\Enums\PlanFeature;
use App\Enums\PlanLimit;
use Database\Factories\PlanFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/**
 * A plan the owner offers, set up in the platform panel: its price and
 * period, its limits (empty for none) and the features it turns on. The
 * landing page shows those marked `show_on_landing`, in `sort_order`.
 *
 * @property list<string> $features
 * @property BillingPeriod $billing_period
 */
#[Fillable([
    'name', 'description', 'price', 'currency', 'billing_period',
    'max_subscriptions', 'max_branches', 'max_users', 'features',
    'sort_order', 'show_on_landing', 'highlighted',
])]
class Plan extends Model
{
    /** @use HasFactory<PlanFactory> */
    use CentralConnection, HasFactory;

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'billing_period' => BillingPeriod::class,
            'max_subscriptions' => 'integer',
            'max_branches' => 'integer',
            'max_users' => 'integer',
            'features' => 'array',
            'sort_order' => 'integer',
            'show_on_landing' => 'boolean',
            'highlighted' => 'boolean',
        ];
    }

    /**
     * @return HasMany<TenantPlan, $this>
     */
    public function tenantPlans(): HasMany
    {
        return $this->hasMany(TenantPlan::class);
    }

    public function allows(PlanFeature $feature): bool
    {
        return in_array($feature->value, $this->features, true);
    }

    /** The most the plan allows; null for no limit. */
    public function limit(PlanLimit $limit): ?int
    {
        return $this->getAttribute($limit->value);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('id');
    }

    /**
     * The plan as the landing page's pricing shows it.
     *
     * @return array{id: string, name: string, description: ?string, price: ?string, currency: ?string, period: string, limits: list<array{label: string, value: string}>, features: list<string>, featured: bool, order: int}
     */
    public function forLanding(): array
    {
        $limit = fn (PlanLimit $limit, string $label): array => ['label' => $label, 'value' => $this->limit($limit) === null ? __('Unlimited') : (string) $this->limit($limit)];

        return [
            // A string, as the request form's choice sends it back.
            'id' => (string) $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'price' => $this->price === null ? null : rtrim(rtrim($this->price, '0'), '.'),
            'currency' => $this->currency,
            'period' => __($this->billing_period->label()),
            'limits' => [
                $limit(PlanLimit::Subscriptions, __('Subscribers')),
                $limit(PlanLimit::Branches, __('Branches')),
                $limit(PlanLimit::Users, __('Users')),
            ],
            'features' => array_values(array_map(fn (PlanFeature $feature): string => __($feature->label()), array_filter(PlanFeature::cases(), $this->allows(...)))),
            'featured' => $this->highlighted,
            'order' => $this->sort_order,
        ];
    }
}
