<?php

namespace App\Http\Controllers;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Inertia\Inertia;
use Inertia\Response;

class MobileAppDownloadController extends Controller
{
    private const REPOSITORY = 'MohammedWadee2898/super-powers';

    private const ASSET = 'powercollect.apk';

    public function index(): Response
    {
        $release = $this->release();

        return Inertia::render('Settings/MobileApp', [
            'release' => $release === null ? null : [
                'version' => $release['version'],
                'sizeMb' => round($release['size'] / 1048576, 1),
                'sha256' => $release['sha256'],
                'downloadUrl' => route('settings.mobile-app.download'),
            ],
        ]);
    }

    public function download(): RedirectResponse
    {
        $release = $this->release();
        abort_if($release === null, 404);

        $token = config('powercollect.mobile_app.github_token');
        $target = blank($token) ? $release['download_url'] : $this->signedAssetUrl($release['tag'], $token);

        return redirect()->away($target, 302, [
            'Cache-Control' => 'private, no-store',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }

    /**
     * Asks GitHub for the short-lived signed link to the APK attached to the private release.
     */
    private function signedAssetUrl(string $tag, string $token): string
    {
        $github = Http::baseUrl('https://api.github.com/repos/'.self::REPOSITORY)
            ->withToken($token)
            ->withHeaders(['X-GitHub-Api-Version' => '2022-11-28'])
            ->timeout(15);

        try {
            // The asset's id is looked up once in 10 minutes, so visitors do not spend the token's quota; the signed link itself is short-lived and asked for each time.
            $assetId = Cache::remember("mobile-app-asset:{$tag}", now()->addMinutes(10), function () use ($github, $tag): ?int {
                $assets = $github->acceptJson()->get('releases/tags/'.$tag)->throw()->json('assets');
                $asset = collect(is_array($assets) ? $assets : [])->firstWhere('name', self::ASSET);

                return is_array($asset) && is_int($asset['id'] ?? null) ? $asset['id'] : null;
            });
            abort_if($assetId === null, 404);
            $asset = ['id' => $assetId];

            $location = $github->withOptions(['allow_redirects' => false])->accept('application/octet-stream')
                ->get('releases/assets/'.$asset['id'])->throw()->header('Location');
        } catch (ConnectionException|RequestException) {
            abort(503);
        }

        abort_unless(is_string($location) && str_starts_with($location, 'https://'), 503);

        return $location;
    }

    /**
     * The release resources/mobile/release.json describes, when it is a
     * release build attached to this repository's GitHub release of that
     * version, tagged `mobile-v<version>` (the app, made by
     * .github/workflows/mobile-release.yml). Until the first one exists
     * there is none, and the pages offer no download.
     *
     * @return array{version: string, tag: string, size: int, sha256: string, download_url: string}|null
     */
    public function release(): ?array
    {
        $metadata = $this->directory().'/release.json';
        if (! is_file($metadata)) {
            return null;
        }
        $release = json_decode(file_get_contents($metadata), true);
        if (! is_array($release) || ($release['type'] ?? null) !== 'release'
            || ! is_string($release['version'] ?? null) || ! preg_match('/^\d+\.\d+\.\d+$/', $release['version'])
            || ! is_string($release['sha256'] ?? null) || ! preg_match('/^[a-f0-9]{64}$/', $release['sha256'])
            || ! is_int($release['size'] ?? null) || $release['size'] <= 0
            || ! is_string($release['download_url'] ?? null)
            || ! preg_match('#^https://github\.com/'.preg_quote(self::REPOSITORY, '#').'/releases/download/(mobile-v'.preg_quote($release['version'], '#').')/'.preg_quote(self::ASSET, '#').'$#D', $release['download_url'], $match)) {
            return null;
        }

        return ['version' => $release['version'], 'tag' => $match[1], 'size' => $release['size'], 'sha256' => $release['sha256'], 'download_url' => $release['download_url']];
    }

    private function directory(): string
    {
        return config('powercollect.mobile_app.directory');
    }
}
