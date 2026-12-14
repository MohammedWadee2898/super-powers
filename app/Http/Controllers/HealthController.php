<?php

namespace App\Http\Controllers;

use App\Support\Operations\HealthCheck;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * /health, for an uptime monitor: 200 while the platform works, 503 when
 * something stopped. The checks and their figures are given only to a
 * caller sending the health token (config powercollect.health.token) in
 * the X-Health-Token header.
 */
class HealthController extends Controller
{
    public function __invoke(Request $request, HealthCheck $health): JsonResponse
    {
        $checks = $health->run();
        $healthy = HealthCheck::healthy($checks);
        $token = (string) config('powercollect.health.token');
        // A header, not the address: an address ends up in access logs.
        $given = (string) $request->header('X-Health-Token');

        return response()->json(
            ['status' => $healthy ? 'ok' : 'fail', ...($token !== '' && hash_equals($token, $given) ? ['checks' => $checks] : [])],
            $healthy ? 200 : 503,
            ['Cache-Control' => 'no-store'],
        );
    }
}
