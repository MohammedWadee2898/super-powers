<?php

namespace App\Support\Tenancy;

use App\Models\Branch;

/**
 * A branch's own domain is one of its company's addresses: the platform
 * finds the company by it (IdentifyTenant) before the branch is looked up
 * inside it. Kept in step with the branch from its model events.
 */
class TenantDomains
{
    public static function syncBranch(Branch $branch): void
    {
        $from = $branch->getOriginal('domain');
        $to = $branch->exists ? $branch->domain : null;

        if (! tenancy()->initialized || $from === $to) {
            return;
        }

        if ($from !== null) {
            tenant()->domains()->where('domain', $from)->delete();
        }

        if ($to !== null) {
            tenant()->domains()->create(['domain' => $to]);
        }
    }
}
