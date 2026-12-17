<?php

namespace App\Support\Exports;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\LazyCollection;

/**
 * Walks a large ordered query for a download without OFFSET paging, which
 * rescans every earlier row for each chunk: the matching ids are read once in
 * the query's order, then the rows are loaded a chunk at a time by id, with the
 * query's eager loads, and handed out in that order. The query count grows by
 * one batch per chunk, never per row, and works with any ordering.
 */
class ExportRows
{
    public const CHUNK = 2000;

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  (Closure(EloquentCollection<int, TModel>): void)|null  $prepare  loads more for each chunk once it is read
     * @return LazyCollection<int, TModel>
     */
    public static function lazy(Builder $query, int $chunk = self::CHUNK, ?Closure $prepare = null): LazyCollection
    {
        $model = $query->getModel();
        $eagerLoads = $query->getEagerLoads();

        return LazyCollection::make(function () use ($query, $model, $eagerLoads, $chunk, $prepare) {
            $ids = (clone $query)->setEagerLoads([])->pluck($model->getQualifiedKeyName());

            foreach ($ids->chunk($chunk) as $part) {
                $read = $model->newQuery()->with($eagerLoads)->whereKey($part->all())->get();
                if ($prepare !== null) {
                    $prepare($read);
                }
                $rows = $read->keyBy($model->getKeyName());

                foreach ($part as $id) {
                    if ($rows->has($id)) {
                        yield $rows->get($id);
                    }
                }
            }
        });
    }
}
