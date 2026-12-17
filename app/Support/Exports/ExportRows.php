<?php

namespace App\Support\Exports;

use Illuminate\Database\Eloquent\Builder;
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
     * @return LazyCollection<int, TModel>
     */
    public static function lazy(Builder $query, int $chunk = self::CHUNK): LazyCollection
    {
        $model = $query->getModel();
        $eagerLoads = $query->getEagerLoads();

        return LazyCollection::make(function () use ($query, $model, $eagerLoads, $chunk) {
            $ids = (clone $query)->setEagerLoads([])->pluck($model->getQualifiedKeyName());

            foreach ($ids->chunk($chunk) as $part) {
                $rows = $model->newQuery()->with($eagerLoads)->whereKey($part->all())->get()->keyBy($model->getKeyName());

                foreach ($part as $id) {
                    if ($rows->has($id)) {
                        yield $rows->get($id);
                    }
                }
            }
        });
    }
}
