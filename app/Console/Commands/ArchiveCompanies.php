<?php

namespace App\Console\Commands;

use App\Enums\TenantStatus;
use App\Models\Tenant;
use App\Support\Platform\CompanyArchive;
use Illuminate\Console\Command;
use Throwable;

class ArchiveCompanies extends Command
{
    protected $signature = 'platform:archive-companies';

    protected $description = 'Archive every company suspended for PLATFORM_ARCHIVE_AFTER_DAYS days (60), each after a final backup of it, audited; its data is kept';

    public function handle(CompanyArchive $archive): int
    {
        $days = max(1, (int) config('platform.archive_after_days'));
        $due = Tenant::query()->where('status', TenantStatus::Suspended)->orderBy('id')->get()
            ->filter(fn (Tenant $tenant): bool => ! $tenant->usesInstallDefaults() && ! $tenant->isRestoring() && $tenant->suspendedAt()?->lte(now()->subDays($days)) === true);
        $failed = 0;
        $archived = 0;

        foreach ($due as $tenant) {
            try {
                // Opened meanwhile (a payment during the backups): left open.
                if ($archive->archive($tenant)) {
                    $archived++;
                    $this->components->twoColumnDetail($tenant->id, 'archived');
                }
            } catch (Throwable $exception) {
                // Its backup failed: it stays suspended, and is tried again tomorrow.
                report($exception);
                $failed++;
                $this->components->error("{$tenant->id}: {$exception->getMessage()}");
            }
        }

        $this->components->info("{$archived} companies archived.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
