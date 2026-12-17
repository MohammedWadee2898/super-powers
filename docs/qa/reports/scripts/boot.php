<?php

/**
 * QA harness: boots the app against the demo company and sends requests
 * through the real HTTP kernel (as a feature test would), so every write
 * goes through the app's own controllers, requests and services.
 * Run from the repository root: php docs/qa/reports/scripts/<script>.php
 */

use App\Models\Tenant;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\Concerns\InteractsWithAuthentication;
use Illuminate\Foundation\Testing\Concerns\InteractsWithContainer;
use Illuminate\Foundation\Testing\Concerns\MakesHttpRequests;
use Illuminate\Support\Carbon;

require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['session.driver' => 'array', 'inertia.ssr.enabled' => false]);
tenancy()->initialize(Tenant::findOrFail(getenv('QA_TENANT') ?: 'demo'));

final class Qa
{
    use InteractsWithAuthentication;
    use InteractsWithContainer;
    use MakesHttpRequests;

    public $app;

    public function __construct($app)
    {
        $this->app = $app;
        $this->withoutMiddleware([ValidateCsrfToken::class, PreventRequestForgery::class]);
        $this->withoutVite();
        $this->withHeader('Host', getenv('QA_HOST') ?: 'demo.localhost');
    }

    public function url(string $path): string
    {
        return 'http://'.(getenv('QA_HOST') ?: 'demo.localhost').$path;
    }

    /** Inertia JSON of a page. */
    public function page(string $path, $user): array
    {
        $this->app['auth']->forgetGuards();
        $response = $this->actingAs($user)->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => \Inertia\Inertia::getVersion()])->get($this->url($path));
        if ($response->status() !== 200) {
            return ['__status' => $response->status(), '__body' => substr((string) $response->getContent(), 0, 400)];
        }

        return $response->json();
    }
}

function at(string $gazaTime): void
{
    Carbon::setTestNow(Carbon::parse($gazaTime, 'Asia/Gaza')->utc());
    \Carbon\CarbonImmutable::setTestNow(\Carbon\CarbonImmutable::parse($gazaTime, 'Asia/Gaza')->utc());
}

return new Qa($app);
