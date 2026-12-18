<?php

namespace App\Models;

use App\Enums\ClosingDifferenceReason;
use App\Enums\ClosingStatus;
use App\Enums\ClosingType;
use App\Support\Ledger\Money;
use Database\Factories\ClosingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Historical closing records retained for transaction protection and audit references. */
#[Fillable([
    'number', 'type', 'branch_id', 'period_start', 'period_end', 'status', 'opening_cash',
    'difference_reason', 'difference_notes', 'prepared_by', 'submitted_at', 'reviewed_by', 'reviewed_at', 'return_reason',
    'book', 'is_manual', 'coverage_from', 'coverage_until', 'branch_approved_by', 'branch_approved_at', 'branch_notes', 'submitted_snapshot', 'workflow_settings', 'scheduled_until',
])]
class Closing extends Model
{
    /** @use HasFactory<ClosingFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'type' => ClosingType::class,
            'status' => ClosingStatus::class,
            'period_start' => 'date',
            'period_end' => 'date',
            'opening_cash' => 'decimal:2',
            'difference_reason' => ClosingDifferenceReason::class,
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'coverage_from' => 'immutable_datetime',
            'coverage_until' => 'immutable_datetime',
            'is_manual' => 'boolean',
            'branch_approved_at' => 'datetime',
            'submitted_snapshot' => 'array',
            'workflow_settings' => 'array',
            'scheduled_until' => 'immutable_datetime',
        ];
    }

    /** @see Money::cents() */
    public static function cents(string|float|int|null $amount): int
    {
        return Money::cents($amount);
    }

    /** @see Money::fromCents() */
    public static function money(int $cents): string
    {
        return Money::fromCents($cents);
    }

    /**
     * The branch's closing week running now, of the given book or the
     * combined one.
     */
    public static function currentFor(int $branchId, ?string $book = null): self
    {
        return self::query()->where('branch_id', $branchId)->whereNotNull('workflow_settings')
            ->where('coverage_from', '<=', now())->where('coverage_until', '>', now())
            ->when($book, fn ($query) => $query->whereIn('book', [$book, 'combined']))
            ->orderByDesc('coverage_from')->orderBy('id')->firstOrFail();
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(ClosingPayment::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(ClosingEvent::class);
    }

    public function auditNotes(): HasMany
    {
        return $this->hasMany(AuditNote::class);
    }

    public function transfers(): HasMany
    {
        return $this->hasMany(CashTransfer::class);
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
