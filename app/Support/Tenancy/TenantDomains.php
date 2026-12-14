<?php

namespace App\Support\Tenancy;

use App\Models\Branch;
use Closure;
use Throwable;

/**
 * A branch's own domain is one of its company's addresses: the platform
 * finds the company by it (IdentifyTenant) before the branch is looked up
 * inside it. Kept in step with the branch as it is saved and deleted.
 */
class TenantDomains
{
    /**
     * Save the branch with its address claimed first: the new address is
     * the company's before the branch stores it (a company that took it in
     * the meantime makes the save fail, the branch unchanged), it is let go
     * again when the branch is not saved, and the old address is let go
     * only once both are done.
     *
     * @param  Closure(): bool  $save
     */
    public static function saveBranch(Branch $branch, Closure $save): bool
    {
        $from = $branch->getOriginal('domain');
        $to = $branch->domain;

        if (! tenancy()->initialized || $from === $to) {
            return $save();
        }

        $claimed = $to !== null ? tenant()->domains()->create(['domain' => $to]) : null;

        try {
            $saved = $save();
        } catch (Throwable $exception) {
            $claimed?->delete();

            throw $exception;
        }

        if (! $saved) {
            $claimed?->delete();

            return false;
        }

        if ($from !== null) {
            tenant()->domains()->where('domain', $from)->delete();
        }

        return true;
    }

    public static function forgetBranch(Branch $branch): void
    {
        if (tenancy()->initialized && $branch->getOriginal('domain') !== null) {
            tenant()->domains()->where('domain', $branch->getOriginal('domain'))->delete();
        }
    }
}
