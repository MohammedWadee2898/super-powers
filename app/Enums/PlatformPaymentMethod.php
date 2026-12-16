<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * How a company paid the platform, recorded by hand in the panel (no
 * payment gateway): a bank transfer or a wallet.
 */
enum PlatformPaymentMethod: string
{
    use HasOptions;

    case BankTransfer = 'bank_transfer';
    case Wallet = 'wallet';

    public function label(): string
    {
        return match ($this) {
            self::BankTransfer => 'Platform payment by bank transfer',
            self::Wallet => 'Platform payment by wallet',
        };
    }
}
