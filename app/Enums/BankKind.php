<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * What a transfer account is, which picks its icon: a bank, or an e-wallet.
 */
enum BankKind: string
{
    use HasOptions;

    case Bank = 'bank';
    case Wallet = 'wallet';

    public function label(): string
    {
        return match ($this) {
            self::Bank => 'Bank',
            self::Wallet => 'E-Wallet',
        };
    }
}
