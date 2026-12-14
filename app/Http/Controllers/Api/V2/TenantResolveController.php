<?php

namespace App\Http\Controllers\Api\V2;

use App\Enums\TenantStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V2\ResolveTenantRequest;
use App\Models\Tenant;
use App\Support\Api\ApiError;
use Illuminate\Http\JsonResponse;

/**
 * The company code the app asks for once, turned into the company's own
 * address. Served on the platform's domains only: every later request goes
 * to that address, where the company is found by the host, never by a code
 * the app sends.
 */
class TenantResolveController extends Controller
{
    public function __invoke(ResolveTenantRequest $request): JsonResponse
    {
        $tenant = Tenant::query()->find($request->validated('code'));
        $domain = $tenant?->primaryDomain();
        if ($tenant === null || $domain === null) {
            throw ApiError::notFound();
        }

        // A stopped company says only that it is stopped, for the app to say "contact your company".
        if ($tenant->status === TenantStatus::Suspended) {
            return response()->json(['code' => $tenant->id, 'status' => 'suspended']);
        }

        // From configuration, never the request: behind a TLS proxy the request reads as plain http on an inner port.
        $scheme = app()->isProduction() ? 'https' : (parse_url((string) config('app.url'), PHP_URL_SCHEME) ?: 'https');
        $base = $scheme.'://'.$domain;

        return response()->json([
            'code' => $tenant->id,
            'name' => $tenant->name,
            'status' => $tenant->status->value,
            'api_base_url' => $base.'/api/v2',
            'web_url' => $base,
            'brand_url' => $base.'/api/v2/brand',
        ]);
    }
}
