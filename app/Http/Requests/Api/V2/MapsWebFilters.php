<?php

namespace App\Http\Requests\Api\V2;

/**
 * The website's report pages read their filters as `?filter[key]=`. The
 * app sends each as a named field instead; only those named here are
 * handed on, so the app can never set a filter the screen does not offer.
 */
trait MapsWebFilters
{
    /**
     * @param  array<string, string>  $filters  the app's field => the website's filter key
     */
    protected function mapWebFilters(array $filters): void
    {
        $mapped = [];
        foreach ($filters as $field => $key) {
            if ($this->filled($field)) {
                $mapped[$key] = $this->input($field);
            }
        }

        $this->merge(['filter' => $mapped]);
    }
}
