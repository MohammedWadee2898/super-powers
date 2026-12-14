<?php

namespace App\Support\Tenancy;

use Illuminate\Cache\RateLimiter;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter as RateLimiterFacade;
use Stancl\Tenancy\Contracts\TenancyBootstrapper;
use Stancl\Tenancy\Contracts\Tenant;

/**
 * Gives each company its own cache: every key carries the company's
 * prefix (a file store, which has none, gets a folder of the company's),
 * and the stores (and the rate limiter, which holds one) are made again, so
 * a database store also reads the company's own database. Works with every
 * store, unlike the package's tag-based bootstrapper, which the database
 * and file stores cannot serve.
 */
class CacheTenancyBootstrapper implements TenancyBootstrapper
{
    private ?string $centralPrefix = null;

    /** @var array<string, string> the file stores' own folders, by store */
    private array $centralFolders = [];

    public function __construct(private Application $app) {}

    public function bootstrap(Tenant $tenant): void
    {
        $config = $this->app['config'];
        $this->centralPrefix ??= (string) $config['cache.prefix'];
        $suffix = $config['tenancy.cache.tag_base'].$tenant->getTenantKey();

        foreach ($config['cache.stores'] as $name => $store) {
            if (($store['driver'] ?? null) === 'file') {
                $this->centralFolders[$name] ??= $store['path'];
                $config["cache.stores.{$name}.path"] = $this->centralFolders[$name].'/'.$suffix;
            }
        }

        // Ended by a character no company code has, so company "a" can never read company "a-b"'s keys.
        $this->usePrefix($this->centralPrefix.$suffix.':');
    }

    public function revert(): void
    {
        foreach ($this->centralFolders as $name => $folder) {
            $this->app['config']["cache.stores.{$name}.path"] = $folder;
        }

        $this->centralFolders = [];

        if ($this->centralPrefix !== null) {
            $this->usePrefix($this->centralPrefix);
            $this->centralPrefix = null;
        }
    }

    private function usePrefix(string $prefix): void
    {
        $this->app['config']['cache.prefix'] = $prefix;
        $this->app['cache']->forgetDriver(array_keys($this->app['config']['cache.stores']));
        $this->app->forgetInstance('cache.store');
        $this->app->forgetInstance(RateLimiter::class);
        Cache::clearResolvedInstances();
        RateLimiterFacade::clearResolvedInstances();
    }
}
