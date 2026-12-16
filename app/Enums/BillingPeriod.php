<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum BillingPeriod: string
{
    use HasOptions;

    case Monthly = 'monthly';
    case Quarterly = 'quarterly';
    case Yearly = 'yearly';

    public function label(): string
    {
        return match ($this) {
            self::Monthly => 'Billed monthly',
            self::Quarterly => 'Billed quarterly',
            self::Yearly => 'Billed yearly',
        };
    }

    /** The months one period covers: what a payment for the plan extends it by, by default. */
    public function months(): int
    {
        return match ($this) {
            self::Monthly => 1,
            self::Quarterly => 3,
            self::Yearly => 12,
        };
    }
}
