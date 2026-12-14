<?php

namespace App\Models;

use App\Enums\TenantStatus;
use App\Support\Tenancy\TenantDatabaseConfig;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Stancl\Tenancy\Contracts\TenantWithDatabase;
use Stancl\Tenancy\Database\Concerns\HasDatabase;
use Stancl\Tenancy\Database\Concerns\HasDomains;
use Stancl\Tenancy\Database\Models\Tenant as BaseTenant;

/**
 * A company subscribing to the platform, kept in the central database. Its
 * id is its short code; its data lives in a database of its own, found
 * through its record: `tenancy_db_name` (the database), and, for one on
 * another server, `tenancy_db_host`, `tenancy_db_port`, `tenancy_db_username`
 * and `tenancy_db_password` (encrypted with APP_KEY). What is not set is
 * taken from the central connection. `restoring` is set while a backup is
 * restored (isRestoring). `install_defaults` marks the
 * single-company install brought in by `tenants:adopt`: the server's own SMS
 * account (services.sms) and default identity (resources/brand/default.json)
 * are its, and no other company's.
 *
 * @property string $id
 * @property string $name
 * @property TenantStatus $status
 */
class Tenant extends BaseTenant implements TenantWithDatabase
{
    use HasDatabase, HasDomains;

    protected $keyType = 'string';

    /** The database credentials never leave the record (toArray, JSON). */
    protected $hidden = ['tenancy_db_username', 'tenancy_db_password'];

    /**
     * A company's id is its code, always given: never numbered or generated.
     */
    public function getIncrementing(): bool
    {
        return false;
    }

    public function shouldGenerateId(): bool
    {
        return false;
    }

    /**
     * @return list<string>
     */
    public static function getCustomColumns(): array
    {
        return ['id', 'name', 'status', 'created_at', 'updated_at'];
    }

    protected function casts(): array
    {
        return [
            'status' => TenantStatus::class,
            'tenancy_db_password' => 'encrypted',
        ];
    }

    public function database(): TenantDatabaseConfig
    {
        return new TenantDatabaseConfig($this);
    }

    /**
     * Whether the server's own SMS account and default identity are this company's (see the class).
     */
    public function usesInstallDefaults(): bool
    {
        return $this->getAttribute('install_defaults') === true;
    }

    /**
     * Whether the company is being restored from a backup (backup:restore):
     * its site and app answer 503 for the while, its queued jobs wait and
     * the scheduler passes it by.
     */
    public function isRestoring(): bool
    {
        return $this->getAttribute('restoring') === true;
    }

    /**
     * Whether the company's site, app and scheduled work run: active, or on a trial.
     */
    public function isActive(): bool
    {
        return $this->status->isOpen();
    }

    /**
     * The plan the company is on; none means no limits (as the adopted install).
     *
     * @return HasOne<TenantPlan, $this>
     */
    public function tenantPlan(): HasOne
    {
        return $this->hasOne(TenantPlan::class);
    }

    /**
     * The company's own address: its first domain (branch domains are added after it).
     */
    public function primaryDomain(): ?string
    {
        return $this->loadMissing('domains')->domains->sortBy('id')->first()?->domain;
    }

    /**
     * The last day the company is open on its plan, when its plan applies
     * (not the adopted install, not a company without a plan) and has an end.
     */
    public function endsOn(): ?CarbonInterface
    {
        return $this->usesInstallDefaults() ? null : $this->tenantPlan?->endsOn($this->status);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereIn('status', TenantStatus::open());
    }
}
