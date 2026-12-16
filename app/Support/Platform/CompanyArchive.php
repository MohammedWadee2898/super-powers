<?php

namespace App\Support\Platform;

use App\Console\Commands\RunBackup;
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
 * backup of it, kept apart from the nightly ones so their retention never
 * prunes it (`archive/` in the company's folder): archived (closed, its data
 * kept; platform:archive-companies, or «أرشفة الآن») and, only when the owner
 * asks for it in the panel, deleted for good (its database and files; its
 * backups are kept). Nothing here runs unless the backup it starts with
 * succeeded, and each step re-reads the company, locked, after that backup.
 */
class CompanyArchive
{
    /** The company's folder that keeps the archive's and the delete's backups, which backup:run never prunes. */
    public const DIRECTORY = 'archive';

    /** The folders of a company's files that a delete keeps: its backups. */
    private const KEPT = [RunBackup::DIRECTORY, self::DIRECTORY];

    /**
     * A backup of the company alone (its database and files), through
     * backup:run inside it, then kept in its archive folder on every disk
     * the backups went to.
     *
     * @throws RuntimeException when it failed
     */
    public function backUp(Tenant $tenant): void
    {
        $tenant->run(function () use ($tenant): void {
            if (Artisan::call('backup:run') !== 0) {
                throw new RuntimeException("The backup of the company {$tenant->id} failed: ".trim(Artisan::output()));
            }

            foreach (array_unique(array_filter(['local', config('powercollect.backup.disk')])) as $disk) {
                $this->keepLatest($disk);
            }
        });
    }

    /**
     * A closed company (suspended or cancelled), after its final backup,
     * becomes archived and audited; one opened meanwhile (a payment recorded
     * during its backup) is left as it is. Never the adopted install.
     *
     * @return bool whether it was archived
     */
    public function archive(Tenant $tenant, ?PlatformAdmin $admin = null): bool
    {
        if ($tenant->usesInstallDefaults()) {
            return false;
        }

        $this->backUp($tenant);

        return DB::connection($tenant->getConnectionName())->transaction(function () use ($tenant, $admin): bool {
            $tenant = Tenant::query()->whereKey($tenant->getKey())->lockForUpdate()->first();

            if ($tenant === null || ! in_array($tenant->status, TenantStatus::closed(), true)) {
                return false;
            }

            $from = $tenant->status;
            $closedAt = $tenant->suspendedAt()?->toDateString();
            $tenant->forceFill(['status' => TenantStatus::Archived])->save();
            PlatformAuditLog::record('company.archived', $tenant->id, ['from' => $from->value, 'to' => TenantStatus::Archived->value, 'suspended_at' => $closedAt], $admin);

            return true;
        });
    }

    /**
     * An archived company deleted for good: claimed first (no payment or
     * status change may reopen it meanwhile), then a fresh backup, then,
     * if it is still archived, its database, its files on every company
     * disk (but its backups) and its record (with its addresses and plan).
     * Its payments are kept, by name. A step that fails stops it with the
     * company as it was, audited, so the owner can try again.
     *
     * @throws Throwable
     */
    public function delete(Tenant $tenant, PlatformAdmin $admin): void
    {
        $this->claim($tenant);

        try {
            $this->backUp($tenant);

            DB::connection($tenant->getConnectionName())->transaction(function () use ($tenant, $admin): void {
                $tenant = Tenant::query()->whereKey($tenant->getKey())->lockForUpdate()->firstOrFail();
                if ($tenant->status !== TenantStatus::Archived) {
                    throw new RuntimeException("The company {$tenant->id} is no longer archived: it was not deleted.");
                }

                $database = $tenant->database()->getName();
                $this->dropDatabase($tenant);
                foreach (array_unique(config('tenancy.filesystem.disks')) as $disk) {
                    $this->deleteFiles($tenant, $disk);
                }
                $tenant->delete();

                PlatformAuditLog::record('company.deleted', $tenant->id, ['name' => $tenant->name, 'database' => $database], $admin);
            });
        } catch (Throwable $exception) {
            Tenant::query()->find($tenant->getKey())?->forceFill(['deleting_at' => null])->save();
            PlatformAuditLog::record('company.delete_failed', $tenant->id, ['error' => $exception->getMessage()], $admin);

            throw $exception;
        }
    }

    /**
     * The company's database dropped; one already gone is nothing to drop.
     *
     * @throws RuntimeException when it is there and could not be dropped
     */
    public function dropDatabase(Tenant $tenant): void
    {
        $manager = $tenant->database()->manager();

        if ($manager->databaseExists($tenant->database()->getName()) && ! $manager->deleteDatabase($tenant)) {
            throw new RuntimeException("The database {$tenant->database()->getName()} could not be dropped: the company was not deleted.");
        }
    }

    /**
     * Marks the company as being deleted, while it is archived and no other
     * delete holds it.
     *
     * @throws RuntimeException
     */
    private function claim(Tenant $tenant): void
    {
        DB::connection($tenant->getConnectionName())->transaction(function () use ($tenant): void {
            $tenant = Tenant::query()->whereKey($tenant->getKey())->lockForUpdate()->firstOrFail();

            if ($tenant->status !== TenantStatus::Archived || $tenant->usesInstallDefaults()) {
                throw new RuntimeException('Only an archived company, never the adopted install, can be deleted.');
            }
            if ($tenant->isBeingDeleted()) {
                throw new RuntimeException("The company {$tenant->id} is being deleted already.");
            }

            $tenant->forceFill(['deleting_at' => now()->toIso8601String()])->save();
        });
    }

    /**
     * The latest backup of the company on a disk (its parts, by their
     * stamp), copied into its archive folder.
     */
    private function keepLatest(string $disk): void
    {
        $storage = Storage::disk($disk);
        $stamps = collect($storage->files(RunBackup::DIRECTORY))->mapWithKeys(fn (string $path): array => [
            $path => collect(RunBackup::PARTS)->map(fn (string $pattern): ?string => preg_match($pattern, basename($path), $match) ? $match[1] : null)->filter()->first(),
        ])->filter();
        $latest = $stamps->max();

        foreach ($stamps->filter(fn (string $stamp): bool => $stamp === $latest)->keys() as $path) {
            $storage->copy($path, self::DIRECTORY.'/'.basename($path));
        }
    }

    /**
     * The company's folder on a disk, but its backups.
     */
    private function deleteFiles(Tenant $tenant, string $disk): void
    {
        $storage = Storage::disk($disk);
        $folder = config('tenancy.filesystem.suffix_base').$tenant->getTenantKey();
        $kept = array_map(fn (string $directory): string => "{$folder}/{$directory}", self::KEPT);

        foreach ($storage->directories($folder) as $directory) {
            if (! in_array($directory, $kept, true)) {
                $storage->deleteDirectory($directory);
            }
        }

        $storage->delete($storage->files($folder));
    }
}
