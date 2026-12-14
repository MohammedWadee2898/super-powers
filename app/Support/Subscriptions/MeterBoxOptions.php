<?php

namespace App\Support\Subscriptions;

use App\Models\MeterBox;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The meter boxes a subscription form offers, found as the user types
 * instead of every box being sent with the form, so it stays as quick with
 * thousands of boxes as with a few. The website's drop-down
 * (MeterBoxOptionController) and API v2 search the same way.
 */
class MeterBoxOptions
{
    /** The most boxes one search offers; typing narrows them down. */
    public const LIMIT = 30;

    /**
     * The boxes the user may see that match, best match first, and whether
     * there are more than LIMIT.
     *
     * @param  array{search?: ?string, branch_id?: ?int, sub_area_id?: ?int}  $filters
     * @return array{boxes: Collection<int, MeterBox>, has_more: bool}
     */
    public static function search(User $user, array $filters): array
    {
        $search = trim((string) ($filters['search'] ?? ''));

        $boxes = MeterBox::query()
            ->visibleTo($user)
            ->with(['branch', 'subArea'])
            ->when($filters['branch_id'] ?? null, fn (Builder $query, int $branchId) => $query->where('branch_id', $branchId))
            ->when($filters['sub_area_id'] ?? null, fn (Builder $query, int $subAreaId) => $query->where('sub_area_id', $subAreaId))
            ->when($search !== '', fn (Builder $query) => $query->matchingLabel($search)->orderByRaw('box_number = ? desc', [$search]))
            ->orderBy('box_number')
            ->limit(self::LIMIT + 1)
            ->get();

        return ['boxes' => $boxes->take(self::LIMIT)->values(), 'has_more' => $boxes->count() > self::LIMIT];
    }

    /** Where a box is, under its label: its branch and sub-area. */
    public static function hint(MeterBox $box): string
    {
        return collect([$box->branch?->name, $box->subArea?->name])->filter()->implode(' · ');
    }
}
