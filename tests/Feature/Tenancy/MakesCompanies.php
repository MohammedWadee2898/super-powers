<?php

namespace Tests\Feature\Tenancy;

use App\Enums\TenantStatus;
use App\Models\Tenant;
use App\Support\Tenancy\TenantProvisioner;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Stancl\Tenancy\Database\Models\Domain;

/**
 * Companies beside the test one, each with a database of its own: its
 * tables, the permissions list and a Super Admin named "admin", reached at
 * "<code>.test". Make them first: entering one drops what the test made in
 * the test company. Their databases are removed when the test ends.
 */
trait MakesCompanies
{
    /** A migrated SQLite company database, copied for each company rather than migrated again. */
    private static ?string $companyTemplate = null;

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function makeCompany(string $id, array $attributes = []): Tenant
    {
        if (! $this->companiesUseSqlite()) {
            app(TenantProvisioner::class)->create($id, "شركة {$id}", "{$id}.test", ['name' => $this->companyDatabaseName($id)], true, 'admin', 'مدير الشركة');
            $tenant = Tenant::query()->findOrFail($id);
            $created = clone $tenant;
            // A test may have deleted it already (a company deleted for good).
            $this->beforeApplicationDestroyed(fn () => rescue(fn () => $created->database()->manager()->deleteDatabase($created), report: false));
            $tenant->forceFill($attributes)->save();

            return $tenant;
        }

        $path = $this->companyDatabaseName($id);
        File::copy(self::companyTemplate(), $path);
        $this->beforeApplicationDestroyed(fn () => File::delete($path));

        $tenant = Tenant::query()->create(['id' => $id, 'name' => "شركة {$id}", 'status' => TenantStatus::Active, 'tenancy_db_name' => $path, ...$attributes]);
        $tenant->createDomain("{$id}.test");

        return $tenant;
    }

    /**
     * A database name no earlier run left behind: a file in the temporary
     * directory on SQLite, a database beside the central one on MySQL.
     */
    protected function companyDatabaseName(string $id): string
    {
        $unique = $id.'_'.Str::lower(Str::random(6));

        return $this->companiesUseSqlite()
            ? sys_get_temp_dir()."/powercollect-company-{$unique}.sqlite"
            : DB::connection(config('tenancy.database.central_connection'))->getDatabaseName()."_{$unique}";
    }

    protected function companiesUseSqlite(): bool
    {
        return DB::connection(config('tenancy.database.central_connection'))->getDriverName() === 'sqlite';
    }

    private static function companyTemplate(): string
    {
        if (self::$companyTemplate === null) {
            $path = sys_get_temp_dir().'/powercollect-company-template-'.getmypid().'.sqlite';
            File::delete($path);
            app(TenantProvisioner::class)->create('template', 'قالب', 'template.test', ['name' => $path], true, 'admin', 'مدير الشركة');
            // Only its database is kept: the test that made it does not get a company "template" beside its own.
            Domain::query()->where('tenant_id', 'template')->delete();
            Tenant::query()->whereKey('template')->delete();
            register_shutdown_function(fn () => @unlink($path));
            self::$companyTemplate = $path;
        }

        return self::$companyTemplate;
    }
}
