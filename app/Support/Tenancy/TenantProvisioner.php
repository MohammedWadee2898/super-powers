<?php

namespace App\Support\Tenancy;

use App\Enums\TenantStatus;
use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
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

    /** A database name on a server (not a SQLite file): the managers put it into their SQL as it is. */
    public const DATABASE_NAME_PATTERN = '/^[A-Za-z0-9_-]{1,64}$/';

    public function __construct(private DatabaseManager $databases) {}

    /**
     * A new company with an empty database: its tables, the list of
     * permissions and its first Super Admin. Nothing is left behind when a
     * step fails: a database made beforehand is kept, and the tables this
     * attempt made in it are dropped when it was empty to begin with. One
     * an earlier attempt left half-migrated is taken up where it stopped
     * (see ensureUnfinishedSetup()); any other non-empty one is refused.
     *
     * @param  array{name?: ?string, host?: ?string, port?: ?string, username?: ?string, password?: ?string}  $database
     * @param  array<string, mixed>  $internal  kept on the company's record (the provisioning that made it)
     * @return string the first Super Admin's password, shown once
     */
    public function create(string $id, string $name, string $domain, array $database, bool $createDatabase, string $adminUsername, string $adminName, array $internal = []): string
    {
        $tenant = $this->register($id, $name, [$domain], $database, $internal);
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
                $schema = Schema::connection('tenant');
                $tables = $schema->getTableListing($schema->getCurrentSchemaListing(), schemaQualified: false);
                $wasEmpty = $tables === [];
                if (! $wasEmpty) {
                    $this->ensureUnfinishedSetup($tables);
                }

                try {
                    if (Artisan::call('migrate', ['--database' => 'tenant', '--path' => database_path('migrations/tenant'), '--realpath' => true, '--force' => true]) !== 0) {
                        throw new RuntimeException('The migrations failed: '.Artisan::output());
                    }

                    app(PermissionSeeder::class)->run();
                    // The password was made here and sent to the company: it is changed at the first sign-in.
                    User::query()->create(['name' => $adminName, 'username' => $adminUsername, 'password' => $password, 'role' => UserRole::SuperAdmin, 'is_active' => true])
                        ->forceFill(['must_change_password' => true])->save();
                } catch (Throwable $exception) {
                    // Only what this attempt made: the database held no table when it began, so preparing it again starts clean.
                    if ($wasEmpty) {
                        rescue(fn () => $schema->dropAllTables());
                    }

                    throw $exception;
                }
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
     * A database that already has tables is taken up only when it is what a
     * failed setup of a company leaves: a migrations table naming company
     * migrations alone, and no user, branch or subscription. Anything else
     * is refused and left exactly as it is.
     *
     * @param  list<string>  $tables
     */
    private function ensureUnfinishedSetup(array $tables): void
    {
        $holds = fn (string $table): bool => in_array($table, $tables, true) && DB::connection('tenant')->table($table)->exists();

        if ($holds('users')) {
            throw new RuntimeException('This database already holds a company; bring it in with tenants:adopt instead.');
        }

        $companyMigrations = array_map(fn (string $file): string => basename($file, '.php'), File::glob(database_path('migrations/tenant/*.php')));
        $ran = in_array('migrations', $tables, true) ? DB::connection('tenant')->table('migrations')->pluck('migration')->all() : null;

        if ($ran === null || array_diff($ran, $companyMigrations) !== [] || $holds('branches') || $holds('subscriptions')) {
            throw new RuntimeException('This database already holds tables that are not a company setup left unfinished; empty it on the hosting panel first.');
        }
    }

    /**
     * An existing single-company database becomes a company as it is: no
     * migration, no seeding, no row changed. It is the install the server's
     * own SMS account and default identity belong to (install_defaults).
     * It must have a Super Admin to sign in with. Its branches' domains become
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
        $tenant = $this->register($id, $name, $domains, $database, ['tenancy_create_database' => false, 'install_defaults' => true]);

        try {
            $branchDomains = $tenant->run(function (): array {
                if (! Schema::hasTable('migrations') || ! Schema::hasTable('users')) {
                    throw new RuntimeException('This database is not a company database: it has no users or migrations table.');
                }

                if (! DB::table('users')->where('role', UserRole::SuperAdmin->value)->exists()) {
                    throw new RuntimeException('This database has no Super Admin: finish setting it up before bringing it in.');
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

        $base = strtolower((string) config('tenancy.subdomain_base'));

        foreach ($domains as $domain) {
            if (in_array(strtolower($domain), [...config('tenancy.central_domains'), $base], true)) {
                throw new RuntimeException("{$domain} is the platform's own address.");
            }
        }

        $databaseAttributes = collect($database)->filter(fn (?string $value): bool => filled($value))->mapWithKeys(fn (string $value, string $key): array => ["tenancy_db_{$key}" => $value])->all();
        // The name is kept on the company, so a later TENANCY_DATABASE_PREFIX never points it at another database.
        $databaseAttributes['tenancy_db_name'] ??= (new Tenant)->forceFill(['id' => $id])->database()->getName();
        $this->ensureDatabaseIsUsable((new Tenant)->forceFill(['id' => $id, ...$databaseAttributes]));

        $tenant = Tenant::query()->create([
            'id' => $id,
            'name' => $name,
            'status' => TenantStatus::Active,
            ...$databaseAttributes,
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
     * A server database's name is plain (it reaches SQL as it is), and no
     * other company is on the same database (same server, port and name).
     */
    private function ensureDatabaseIsUsable(Tenant $tenant): void
    {
        $connection = $tenant->database()->connection();

        if ($connection['driver'] !== 'sqlite' && ! preg_match(self::DATABASE_NAME_PATTERN, $tenant->database()->getName())) {
            throw new RuntimeException('A database name is 1 to 64 letters, digits, underscores or hyphens.');
        }

        $location = fn (array $config): array => [$config['host'] ?? null, (string) ($config['port'] ?? ''), $config['database']];

        if (Tenant::query()->get()->contains(fn (Tenant $other): bool => $location($other->database()->connection()) === $location($connection))) {
            throw new RuntimeException("Another company already uses the database {$tenant->database()->getName()}.");
        }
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
