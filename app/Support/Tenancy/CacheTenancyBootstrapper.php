<?php

namespace App\Support\Tenancy;

use Illuminate\Cache\RateLimiter;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Cache;
use Stancl\Tenancy\Contracts\TenancyBootstrapper;
use Stancl\Tenancy\Contracts\Tenant;

/**
 * Gives each company its own cache: every key carries the company's
 * prefix (a file store, which has none, gets a folder of the company's,
 * its locks too), and the stores are made again, so a database store also
 * reads the company's own database; the rate limiter keeps its named
 * limits and counts in the company's store. Works with every
 * store, unlike the package's tag-based bootstrapper, which the database
 * and file stores cannot serve.
 */
class CacheTenancyBootstrapper implements TenancyBootstrapper
{
    private ?string $centralPrefix = null;

    /** @var array<string, string> the file stores' own folders, by config key (`cache.stores.<store>.path` or `.lock_path`) */
    private array $centralFolders = [];

    public function __construct(private Application $app) {}

    public function bootstrap(Tenant $tenant): void
    {
        $config = $this->app['config'];
        $this->centralPrefix ??= (string) $config['cache.prefix'];
        $suffix = $config['tenancy.cache.tag_base'].$tenant->getTenantKey();

        foreach ($config['cache.stores'] as $name => $store) {
            foreach (['path', 'lock_path'] as $folder) {
                if (($store['driver'] ?? null) === 'file' && isset($store[$folder])) {
                    $key = "cache.stores.{$name}.{$folder}";
                    $this->centralFolders[$key] ??= $store[$folder];
                    $config[$key] = $this->centralFolders[$key].'/'.$suffix;
                }
            }
        }

        // Ended by a character no company code has, so company "a" can never read company "a-b"'s keys.
        $this->usePrefix($this->centralPrefix.$suffix.':');
    }

    public function revert(): void
    {
        foreach ($this->centralFolders as $key => $folder) {
            $this->app['config'][$key] = $folder;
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
        Cache::clearResolvedInstances();

        // Made again, the limiter would lose the limits named with RateLimiter::for(): only its store changes.
        if ($this->app->resolved(RateLimiter::class)) {
            $store = $this->app['cache']->driver($this->app['config']['cache.limiter']);
            (fn () => $this->cache = $store)->call($this->app->make(RateLimiter::class));
        }
    }
}
