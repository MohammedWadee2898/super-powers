<?php

namespace App\Support\Tenancy;

use App\Models\Tenant as TenantModel;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Storage;
use Stancl\Tenancy\Contracts\TenancyBootstrapper;
use Stancl\Tenancy\Contracts\Tenant;

/**
 * Inside a company, `app.url` is the company's own address (its first
 * domain, with the central URL's scheme and port), and a local disk's
 * public files are addressed under the company's folder, by path only
 * (`/storage/tenant<id>/...`), so a logo loads from whichever of the
 * company's domains shows it. An S3-compatible disk already addresses its
 * files under the company's prefix.
 */
class TenantUrlBootstrapper implements TenancyBootstrapper
{
    /** @var array<string, mixed> */
    private array $central = [];

    public function __construct(private Application $app) {}

    public function bootstrap(Tenant $tenant): void
    {
        $config = $this->app['config'];
        $this->central = ['app.url' => $config['app.url']];
        $centralUrl = parse_url((string) $config['app.url']);

        /** @var TenantModel $tenant */
        if ($domain = $tenant->primaryDomain()) {
            $port = isset($centralUrl['port']) ? ':'.$centralUrl['port'] : '';
            $config['app.url'] = ($centralUrl['scheme'] ?? 'https').'://'.$domain.$port;
        }

        foreach ($config['tenancy.filesystem.disks'] as $disk) {
            $url = $config["filesystems.disks.{$disk}.url"];

            if ($config["filesystems.disks.{$disk}.driver"] === 'local' && is_string($url)) {
                $this->central["filesystems.disks.{$disk}.url"] = $url;
                $config["filesystems.disks.{$disk}.url"] = rtrim((string) parse_url($url, PHP_URL_PATH), '/').'/'.$config['tenancy.filesystem.suffix_base'].$tenant->getTenantKey();
            }
        }

        Storage::forgetDisk($config['tenancy.filesystem.disks']);
    }

    public function revert(): void
    {
        foreach ($this->central as $key => $value) {
            $this->app['config'][$key] = $value;
        }

        $this->central = [];
        Storage::forgetDisk($this->app['config']['tenancy.filesystem.disks']);
    }
}
