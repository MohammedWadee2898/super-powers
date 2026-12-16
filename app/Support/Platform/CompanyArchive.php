<?php

namespace App\Support\Platform;

use App\Enums\TenantStatus;
use App\Models\PlatformAdmin;
use App\Models\PlatformAuditLog;
use App\Models\Tenant;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * The end of a company's life on the platform, each step after a fresh
 * backup of it: archived (closed, its data kept; platform:archive-companies)
 * and, only when the owner asks for it in the panel, deleted for good (its
 * database and files; its backups are kept). Nothing here runs unless the
 * backup it starts with succeeded.
 */
class CompanyArchive
{
    /** The folder of a company's files that holds its backups: kept when the company is deleted. */
    private const BACKUPS = 'backups';

    /**
     * A backup of the company alone (its database and files), through
     * backup:run inside it.
     *
     * @throws RuntimeException when it failed
     */
    public function backUp(Tenant $tenant): void
    {
        $exitCode = $tenant->run(fn (): int => Artisan::call('backup:run'));

        if ($exitCode !== 0) {
            throw new RuntimeException("The backup of the company {$tenant->id} failed: ".trim(Artisan::output()));
        }
    }

    /**
     * A suspended company, after its final backup, becomes archived and
     * audited; one opened meanwhile (a payment recorded during its backup)
     * is left as it is.
     *
     * @return bool whether it was archived
     */
    public function archive(Tenant $tenant): bool
    {
        // The adopted install is never put away.
        if ($tenant->usesInstallDefaults()) {
            return false;
        }

        $this->backUp($tenant);

        return DB::connection($tenant->getConnectionName())->transaction(function () use ($tenant): bool {
            $tenant = Tenant::query()->whereKey($tenant->getKey())->lockForUpdate()->first();

            if ($tenant?->status !== TenantStatus::Suspended) {
                return false;
            }

            $suspendedAt = $tenant->suspendedAt()?->toDateString();
            $tenant->forceFill(['status' => TenantStatus::Archived])->save();
            PlatformAuditLog::record('company.archived', $tenant->id, ['from' => TenantStatus::Suspended->value, 'to' => TenantStatus::Archived->value, 'suspended_at' => $suspendedAt]);

            return true;
        });
    }

    /**
     * An archived company deleted for good, after a fresh backup: its
     * database, its files (but its backups) and its record (with its
     * addresses and plan). Its payments are kept, by name. Never the adopted
     * install.
     */
    public function delete(Tenant $tenant, PlatformAdmin $admin): void
    {
        if ($tenant->status !== TenantStatus::Archived || $tenant->usesInstallDefaults()) {
            throw new RuntimeException('Only an archived company, never the adopted install, can be deleted.');
        }

        $this->backUp($tenant);

        $databaseDropped = rescue(function () use ($tenant): bool {
            $tenant->database()->manager()->deleteDatabase($tenant);

            return true;
        }, false);

        // Every disk the company's files are on, but the backups' own: its backups stay.
        foreach (array_diff(config('tenancy.filesystem.disks'), array_filter([config('powercollect.backup.disk')])) as $disk) {
            rescue(fn () => $this->deleteFiles($tenant, $disk));
        }

        $details = ['name' => $tenant->name, 'database' => $tenant->database()->getName(), 'database_dropped' => $databaseDropped];
        $tenant->delete();

        PlatformAuditLog::record('company.deleted', $tenant->id, $details, $admin);
    }

    /**
     * The company's folder on a disk, but its backups.
     *
     * @throws Throwable
     */
    private function deleteFiles(Tenant $tenant, string $disk): void
    {
        $storage = Storage::disk($disk);
        $folder = config('tenancy.filesystem.suffix_base').$tenant->getTenantKey();

        foreach ($storage->directories($folder) as $directory) {
            if ($directory !== "{$folder}/".self::BACKUPS) {
                $storage->deleteDirectory($directory);
            }
        }

        $storage->delete($storage->files($folder));
    }
}
