<?php

namespace App\Support\Api;

use Illuminate\Contracts\Support\Arrayable;

/**
 * API v2 names every field in snake_case, while the website's report
 * builders (DashboardOverview, BranchReport, ...) name theirs in camelCase
 * for its pages. This turns one of those payloads into v2's naming, every
 * level of it, without touching the figures. Only camelCase keys change:
 * currency codes (`ILS`) and number keys stay as they are.
 */
class SnakeKeys
{
    public static function of(mixed $value): mixed
    {
        if ($value instanceof Arrayable) {
            $value = $value->toArray();
        }
        if (! is_array($value)) {
            return $value;
        }

        $converted = [];
        foreach ($value as $key => $item) {
            $key = is_string($key) && preg_match('/[a-z0-9][A-Z]/', $key) === 1 ? strtolower((string) preg_replace('/(?<=[a-z0-9])([A-Z])/', '_$1', $key)) : $key;
            $converted[$key] = self::of($item);
        }

        return $converted;
    }
}
