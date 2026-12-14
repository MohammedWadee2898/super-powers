<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * A Super Powers account's role in the platform panel. Every role sees the
 * companies and the plans; what each may change is its areas.
 */
enum PlatformRole: string
{
    use HasOptions;

    case Owner = 'owner';
    case Support = 'support';
    case Finance = 'finance';

    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Platform owner',
            self::Support => 'Platform support',
            self::Finance => 'Platform finance',
        };
    }

    /**
     * Whether the role may work in an area of the panel: `plans` (set up the
     * plans), `companies` (create, suspend and resume companies), `billing`
     * (change a company's plan), `requests` (the landing requests),
     * `identity` (the platform's name and logo) and `audit` (the audit log).
     */
    public function may(string $area): bool
    {
        return match ($area) {
            'billing' => $this === self::Owner || $this === self::Finance,
            'requests' => $this === self::Owner || $this === self::Support,
            'plans', 'companies', 'identity', 'audit' => $this === self::Owner,
            default => false,
        };
    }

    /**
     * @return array<string, bool>
     */
    public function abilities(): array
    {
        return collect(['plans', 'companies', 'billing', 'requests', 'identity', 'audit'])->mapWithKeys(fn (string $area): array => [$area => $this->may($area)])->all();
    }
}
