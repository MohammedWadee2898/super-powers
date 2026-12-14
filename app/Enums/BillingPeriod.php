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
}
