<?php

namespace App\Http\Middleware;

use App\Support\Api\ApiError;
use App\Support\Navigation\PlanFeatures;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * An API v2 route open only when the company's plan has its feature.
 */
class EnsurePlanFeature
{
    public function __construct(private PlanFeatures $features) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string $feature): Response
    {
        if (! $this->features->enabled($feature)) {
            throw new ApiError(403, 'plan_feature_missing', __('This feature is not part of your company\'s plan.'));
        }

        return $next($request);
    }
}
