<?php

namespace App\Support\Api;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * API v2's one list shape: `{ data, meta: { current_page, last_page,
 * per_page, total } }`, with `?page=` and `?per_page=` (25 by default, at
 * most 100).
 */
class Paginated
{
    public const DEFAULT_PER_PAGE = 25;

    public const MAX_PER_PAGE = 100;

    /** @return array<string, list<string>> */
    public static function rules(): array
    {
        return [
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:'.self::MAX_PER_PAGE],
        ];
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    public static function perPage(array $validated): int
    {
        return (int) ($validated['per_page'] ?? self::DEFAULT_PER_PAGE);
    }

    /**
     * @param  LengthAwarePaginator<int, mixed>  $page
     * @param  array<int, mixed>  $data
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    public static function body(LengthAwarePaginator $page, array $data, array $extra = []): array
    {
        return [...$extra, 'data' => $data, 'meta' => [
            'current_page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
        ]];
    }
}
