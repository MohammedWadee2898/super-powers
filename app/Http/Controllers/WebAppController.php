<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The field app on the web (apps/mobile, exported with EXPO_WEB_BUILD=1 into
 * powercollect.web_app.directory at deploy), at /app on each company's own
 * address, so it calls the API on the same origin. Hashed files are cached
 * for a year; the sign-in and company-code screens are pages rendered at
 * build time; every other path is the app's page, which knows its company
 * from a meta tag (none on the platform's domains, where it asks for the
 * company code and moves to the company's own /app).
 */
class WebAppController extends Controller
{
    /** Screens rendered at build time (their .html): they paint before the app's scripts run. */
    private const PRERENDERED = ['login', 'company'];

    /** Files whose name carries their content's hash: never change, cached for good. */
    private const IMMUTABLE = '#^(?:_expo/static/|assets/)#';

    /** The few files the page names itself, by type. */
    private const TYPES = [
        'js' => 'text/javascript', 'css' => 'text/css', 'wasm' => 'application/wasm', 'json' => 'application/json',
        'webmanifest' => 'application/manifest+json', 'png' => 'image/png', 'svg' => 'image/svg+xml', 'ico' => 'image/x-icon',
        'woff2' => 'font/woff2', 'ttf' => 'font/ttf', 'map' => 'application/json', 'txt' => 'text/plain',
    ];

    public function show(Request $request, string $path = ''): Response|BinaryFileResponse|RedirectResponse
    {
        // No address of the app holds a NUL byte (realpath() would throw on one).
        abort_if(str_contains($path, "\0"), 404);
        // The app's own address ends in a slash: its service worker's scope is /app/.
        if ($path === '' && ! str_ends_with($request->getPathInfo(), '/')) {
            $query = $request->getQueryString();

            return redirect('/app/'.($query !== null ? "?{$query}" : ''), 301);
        }
        $root = realpath((string) config('powercollect.web_app.directory'));
        abort_if($root === false || ! is_file($root.'/index.html'), 404);

        $file = $path === '' ? false : realpath($root.'/'.$path);
        if ($file !== false && is_file($file) && str_starts_with($file, $root.DIRECTORY_SEPARATOR) && isset(self::TYPES[pathinfo($file, PATHINFO_EXTENSION)])) {
            return $this->file($file, $path);
        }
        // A file the app asks for that is not there is a 404, not the page.
        abort_if(preg_match(self::IMMUTABLE, $path) === 1 || preg_match('/\.[a-z0-9]{2,11}$/i', $path) === 1, 404);

        $screen = trim($path, '/');
        $page = in_array($screen, self::PRERENDERED, true) && is_file("{$root}/{$screen}.html") ? "{$root}/{$screen}.html" : "{$root}/index.html";

        return $this->page($page, $request);
    }

    private function file(string $file, string $path): BinaryFileResponse
    {
        $immutable = preg_match(self::IMMUTABLE, $path) === 1;

        return response()->file($file, [
            'Content-Type' => self::TYPES[pathinfo($file, PATHINFO_EXTENSION)],
            'Cache-Control' => $immutable ? 'public, max-age=31536000, immutable' : 'no-cache',
            // The page is cross-origin isolated (the offline store's worker needs it), so its own files say they may be used by it.
            'Cross-Origin-Resource-Policy' => 'same-origin',
            // The service worker controls the whole app, not only the folder its file is in.
            ...($path === 'sw.js' ? ['Service-Worker-Allowed' => '/app/'] : []),
        ]);
    }

    /**
     * The app's page, with its company when on a company's address. Cross-origin
     * isolated for the offline store (SharedArrayBuffer), with the site's policy
     * plus what the app needs: its WebAssembly, its worker and its manifest.
     */
    private function page(string $index, Request $request): Response
    {
        $html = (string) file_get_contents($index);
        // A platform domain never names a company, even in a process that served one before.
        $central = in_array($request->getHost(), config('tenancy.central_domains'), true);
        $tenant = ! $central && tenancy()->initialized ? tenant() : null;
        if ($tenant instanceof Tenant) {
            $company = e(json_encode(['code' => $tenant->id, 'name' => $tenant->name, 'status' => $tenant->status->value], JSON_UNESCAPED_UNICODE));
            $html = str_replace('</head>', "<meta name=\"sp-company\" content=\"{$company}\">\n</head>", $html);
        }

        return response($html, 200, [
            'Content-Type' => 'text/html; charset=utf-8',
            'Cache-Control' => 'no-cache',
            'Cross-Origin-Opener-Policy' => 'same-origin',
            'Cross-Origin-Embedder-Policy' => 'require-corp',
            'Content-Security-Policy' => implode('; ', [
                "default-src 'self'",
                "script-src 'self' 'wasm-unsafe-eval'",
                // expo-sqlite starts its worker from a blob: address; only this page's own scripts can make one.
                "worker-src 'self' blob:",
                "style-src 'self' 'unsafe-inline'",
                "font-src 'self'",
                "img-src 'self' data: blob:",
                "connect-src 'self'",
                "manifest-src 'self'",
                "object-src 'none'",
                "base-uri 'self'",
                "form-action 'self'",
                "frame-ancestors 'none'",
            ]),
        ]);
    }
}
