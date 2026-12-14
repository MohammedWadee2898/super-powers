<?php

namespace App\Support\Tenancy;

use App\Enums\TenantStatus;
use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Stancl\Tenancy\Database\DatabaseManager;
use Stancl\Tenancy\Jobs\CreateDatabase;
use Throwable;

/**
 * The one way a company comes onto the platform: its record in the central
 * database, its addresses and its database. The database is either created
 * here (when the database user may CREATE DATABASE) or one made beforehand
 * on the hosting panel, on the central server or on a server of its own.
 */
class TenantProvisioner
{
    /** A company's code: lower-case letters, digits and inner hyphens, usable as a subdomain and in a database name. */
    public const ID_PATTERN = '/^[a-z0-9](?:[a-z0-9-]{0,30}[a-z0-9])?$/';

    public function __construct(private DatabaseManager $databases) {}

    /**
     * A new company with an empty database: its tables, the list of
     * permissions and its first Super Admin. Nothing is left behind when a
     * step fails (a database made beforehand is kept, empty or not).
     *
     * @param  array{name?: ?string, host?: ?string, port?: ?string, username?: ?string, password?: ?string}  $database
     * @return string the first Super Admin's password, shown once
     */
    public function create(string $id, string $name, string $domain, array $database, bool $createDatabase, string $adminUsername, string $adminName): string
    {
        $tenant = $this->register($id, $name, [$domain], $database);
        $created = false;

        try {
            if ($createDatabase) {
                (new CreateDatabase($tenant))->handle($this->databases);
                $created = true;
            } elseif (! $tenant->database()->manager()->databaseExists($tenant->database()->getName())) {
                throw new RuntimeException("The database {$tenant->database()->getName()} does not exist; create it on the hosting panel first.");
            }

            $password = Str::password(16, symbols: false);

            $tenant->run(function () use ($adminUsername, $adminName, $password): void {
                if (Schema::hasTable('users')) {
                    throw new RuntimeException('This database already holds a company; bring it in with tenants:adopt instead.');
                }

                if (Artisan::call('migrate', ['--database' => 'tenant', '--path' => database_path('migrations/tenant'), '--realpath' => true, '--force' => true]) !== 0) {
                    throw new RuntimeException('The migrations failed: '.Artisan::output());
                }

                app(PermissionSeeder::class)->run();
                User::query()->create(['name' => $adminName, 'username' => $adminUsername, 'password' => $password, 'role' => UserRole::SuperAdmin, 'is_active' => true]);
            });

            return $password;
        } catch (Throwable $exception) {
            if ($created) {
                rescue(fn () => $tenant->database()->manager()->deleteDatabase($tenant));
            }

            $tenant->delete();

            throw $exception;
        }
    }

    /**
     * An existing single-company database becomes a company as it is: no
     * migration, no seeding, no row changed. Its branches' domains become
     * the company's addresses after its own, and the files the company kept
     * at the top of each disk move into its folder there (tenant<id>/).
     *
     * @param  list<string>  $domains  the company's own addresses, the main one first
     * @param  array{name?: ?string, host?: ?string, port?: ?string, username?: ?string, password?: ?string}  $database
     * @return array{domains: list<string>, files: int}
     */
    public function adopt(string $id, string $name, array $domains, array $database, bool $moveFiles = true): array
    {
        // The database is the company's already: marked so it is never created for it.
        $tenant = $this->register($id, $name, $domains, $database, ['tenancy_create_database' => false]);

        try {
            $branchDomains = $tenant->run(function (): array {
                if (! Schema::hasTable('migrations') || ! Schema::hasTable('users')) {
                    throw new RuntimeException('This database is not a company database: it has no users or migrations table.');
                }

                return Branch::query()->whereNotNull('domain')->orderBy('id')->pluck('domain')->all();
            });

            foreach ($branchDomains as $domain) {
                $tenant->createDomain($domain);
            }
        } catch (Throwable $exception) {
            $tenant->delete();

            throw $exception;
        }

        return ['domains' => [...$domains, ...$branchDomains], 'files' => $moveFiles ? $this->moveFilesInto($tenant) : 0];
    }

    /**
     * @param  list<string>  $domains
     * @param  array{name?: ?string, host?: ?string, port?: ?string, username?: ?string, password?: ?string}  $database
     * @param  array<string, mixed>  $internal
     */
    private function register(string $id, string $name, array $domains, array $database, array $internal = []): Tenant
    {
        if (! preg_match(self::ID_PATTERN, $id)) {
            throw new RuntimeException('A company code is 1 to 32 lower-case letters, digits or inner hyphens.');
        }

        if (Tenant::query()->whereKey($id)->exists()) {
            throw new RuntimeException("A company with the code {$id} already exists.");
        }

        $tenant = Tenant::query()->create([
            'id' => $id,
            'name' => $name,
            'status' => TenantStatus::Active,
            ...collect($database)->filter(fn (?string $value): bool => filled($value))->mapWithKeys(fn (string $value, string $key): array => ["tenancy_db_{$key}" => $value])->all(),
            ...$internal,
        ]);

        try {
            foreach ($domains as $domain) {
                $tenant->createDomain(strtolower($domain));
            }
        } catch (Throwable $exception) {
            $tenant->delete();

            throw $exception;
        }

        return $tenant;
    }

    /**
     * Move what a single-company install kept at the top of each disk into
     * the company's folder. Other companies' folders and hidden files stay.
     */
    private function moveFilesInto(Tenant $tenant): int
    {
        $prefix = config('tenancy.filesystem.suffix_base');
        $otherFolders = Tenant::query()->pluck('id')->map(fn (string $id): string => $prefix.$id.'/')->all();
        $moved = 0;

        foreach (config('tenancy.filesystem.disks') as $name) {
            $disk = Storage::disk($name);

            foreach ($disk->allFiles() as $path) {
                if (str_starts_with($path, '.') || Str::startsWith($path, $otherFolders)) {
                    continue;
                }

                $disk->move($path, $prefix.$tenant->getTenantKey().'/'.$path);
                $moved++;
            }
        }

        return $moved;
    }
}
