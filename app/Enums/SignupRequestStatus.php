<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum SignupRequestStatus: string
{
    use HasOptions;

    case New = 'new';
    case Contacted = 'contacted';
    case Converted = 'converted';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::New => 'Request new',
            self::Contacted => 'Request contacted',
            self::Converted => 'Request converted',
            self::Rejected => 'Request rejected',
        };
    }
}
