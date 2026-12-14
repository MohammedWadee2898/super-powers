<?php

use App\Models\Tenant;
use App\Support\Tenancy\CacheTenancyBootstrapper;
use App\Support\Tenancy\SQLiteDatabaseManager;
use App\Support\Tenancy\TenantUrlBootstrapper;
use Stancl\Tenancy\Bootstrappers\DatabaseTenancyBootstrapper;
use Stancl\Tenancy\Bootstrappers\FilesystemTenancyBootstrapper;
use Stancl\Tenancy\Bootstrappers\QueueTenancyBootstrapper;
use Stancl\Tenancy\Database\Models\Domain;
use Stancl\Tenancy\TenantDatabaseManagers\MySQLDatabaseManager;

/*
|--------------------------------------------------------------------------
| Companies (tenants)
|--------------------------------------------------------------------------
|
| Every company has its own database and is found by the address it is
| opened on (the `domains` table: a subdomain of the platform or a domain
| of its own). The platform's own database is the default connection
| (DB_CONNECTION); a company's database is on the same server unless its
| record names another one (see App\Models\Tenant).
|
*/

return [
    'tenant_model' => Tenant::class,

    // A company's id is its short code (e.g. "ma"), given when it is created.
    'id_generator' => null,

    'domain_model' => Domain::class,

    /*
    | The platform's own addresses (comma separated), e.g. "superpowers.app".
    | No company is looked up on them; their routes are in routes/central.php.
    */
    'central_domains' => array_values(array_filter(array_map(fn (string $domain): string => strtolower(trim($domain)), explode(',', (string) env('TENANCY_CENTRAL_DOMAINS', ''))))),

    /*
    | The domain a new company's subdomain is made under: "ma" becomes
    | "ma.superpowers.app". Empty: every company is given its domain in full.
    */
    'subdomain_base' => env('TENANCY_SUBDOMAIN_BASE'),

    'bootstrappers' => [
        DatabaseTenancyBootstrapper::class,
        CacheTenancyBootstrapper::class,
        FilesystemTenancyBootstrapper::class,
        TenantUrlBootstrapper::class,
        QueueTenancyBootstrapper::class,
    ],

    'database' => [
        'central_connection' => env('DB_CONNECTION', 'sqlite'),

        // A company's connection starts from the central one; its record may change the server and credentials.
        'template_tenant_connection' => null,

        // A new company's database is named prefix + id + suffix, unless one is given.
        'prefix' => env('TENANCY_DATABASE_PREFIX', 'tenant'),
        'suffix' => '',

        'managers' => [
            'sqlite' => SQLiteDatabaseManager::class,
            'mysql' => MySQLDatabaseManager::class,
            'mariadb' => MySQLDatabaseManager::class,
        ],
    ],

    // Each company's cache keys carry its own prefix (App\Support\Tenancy\CacheTenancyBootstrapper).
    'cache' => [
        'tag_base' => 'tenant',
    ],

    /*
    | Each disk below is moved under "tenant<id>/" inside a company: a local
    | disk into that folder, an S3-compatible one under that key prefix. The
    | backup disk (BACKUP_DISK) is included so each company's off-server
    | backups stay apart.
    */
    'filesystem' => [
        'suffix_base' => 'tenant',
        // Every disk the application writes a company's files to: its own two, the default one (company forms) and the backups'.
        'disks' => array_values(array_unique(array_filter(['local', 'public', env('FILESYSTEM_DISK'), env('BACKUP_DISK')]))),
        'root_override' => [],
        'suffix_storage_path' => false,
        'asset_helper_tenancy' => false,
    ],

    'redis' => [
        'prefix_base' => 'tenant',
        'prefixed_connections' => [],
    ],

    'features' => [],

    // The package's /tenancy/assets route is not used: public files are served from each company's folder of the public disk.
    'routes' => false,

    'migration_parameters' => [
        '--force' => true,
        '--path' => [database_path('migrations/tenant')],
        '--realpath' => true,
    ],

    'seeder_parameters' => [
        '--class' => 'Database\Seeders\PermissionSeeder',
        '--force' => true,
    ],
];
