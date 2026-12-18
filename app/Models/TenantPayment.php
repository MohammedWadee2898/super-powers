<?php

namespace App\Models;

use App\Enums\PlatformPaymentMethod;
use App\Enums\TenantStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/**
 * A payment a company made to the platform, recorded by hand in the panel:
 * it extended the company's plan by `months` (period_starts_on to
 * period_ends_on; none on an open-ended plan) and is its receipt (number()). `previous` holds the plan
 * and status it replaced, put back if it is undone (voided) within the
 * allowed hours. A voided payment is kept, never counted.
 *
 * @property PlatformPaymentMethod $method
 * @property array{status: string, suspended_at?: ?string, plan: array{plan_id: int, starts_at: string, ends_at: ?string, trial_ends_at: ?string}|null} $previous
 */
#[Fillable([
    'tenant_id', 'company_name', 'plan_id', 'plan_name', 'amount', 'currency', 'method', 'paid_on', 'reference',
    'months', 'period_starts_on', 'period_ends_on', 'anchor_day', 'previous', 'operation_id', 'platform_admin_id',
])]
class TenantPayment extends Model
{
    use CentralConnection;

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'method' => PlatformPaymentMethod::class,
            'paid_on' => 'date',
            'months' => 'integer',
            'period_starts_on' => 'date',
            'period_ends_on' => 'date',
            'previous' => 'array',
            'voided_at' => 'datetime',
        ];
    }

    /** The receipt's number, from its id: SP-000042. */
    public function number(): string
    {
        return sprintf('SP-%06d', $this->id);
    }

    public function isVoided(): bool
    {
        return $this->voided_at !== null;
    }

    /**
     * Whether it can still be undone: not voided, recorded within the allowed
     * hours, the company's latest payment (a later one was built on it), and
     * its company still as the payment left it (open, on the plan and end it
     * set), so a correction made in the panel since is never thrown away.
     */
    public function canBeUndone(): bool
    {
        return ! $this->isVoided()
            && $this->created_at->gt(now()->subHours((int) config('platform.payment_undo_hours')))
            && ! self::query()->counted()->where('tenant_id', $this->tenant_id)->where('id', '>', $this->id)->exists()
            && Tenant::query()->whereKey($this->tenant_id)->where('status', TenantStatus::Active)->exists()
            && TenantPlan::query()->where('tenant_id', $this->tenant_id)->where('plan_id', $this->plan_id)->whereNull('trial_ends_at')
                ->when($this->period_ends_on, fn ($query) => $query->whereDate('ends_at', $this->period_ends_on), fn ($query) => $query->whereNull('ends_at'))->exists();
    }

    /**
     * The payments that count (not undone).
     *
     * @param  Builder<self>  $query
     */
    public function scopeCounted(Builder $query): void
    {
        $query->whereNull('voided_at');
    }

    /**
     * The payment as the panel and the company's billing page show it.
     *
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number(),
            'tenantId' => $this->tenant_id,
            'companyName' => $this->company_name,
            'plan' => $this->plan_name,
            'amount' => $this->amount,
            'currency' => $this->currency,
            'method' => $this->method->value,
            'methodLabel' => __($this->method->label()),
            'paidOn' => $this->paid_on->toDateString(),
            'reference' => $this->reference,
            'months' => $this->months,
            'periodStartsOn' => $this->period_starts_on->toDateString(),
            // None on an open-ended plan (it stays open-ended).
            'periodEndsOn' => $this->period_ends_on?->toDateString(),
            'voided' => $this->isVoided(),
            'recordedAt' => $this->created_at->toDateTimeString(),
        ];
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * @return BelongsTo<PlatformAdmin, $this>
     */
    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(PlatformAdmin::class, 'platform_admin_id');
    }
}
