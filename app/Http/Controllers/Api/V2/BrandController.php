<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Controllers\Controller;
use App\Support\Branding\MobileBrand;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class BrandController extends Controller
{
    /**
     * The company's names, logos, fonts and colours (the field app's first
     * API's payload), tagged with its fingerprint so an unchanged brand is
     * answered 304.
     */
    public function __invoke(Request $request, MobileBrand $brand): Response
    {
        $payload = $brand->payload();
        $etag = '"'.$payload['fingerprint'].'"';
        $sent = array_map(fn (string $tag): string => '"'.trim($tag, '" ').'"', explode(',', (string) $request->header('If-None-Match')));

        if (in_array($etag, $sent, true)) {
            return response()->noContent(304)->setEtag($payload['fingerprint']);
        }

        return response()->json($payload)->setEtag($payload['fingerprint']);
    }
}
