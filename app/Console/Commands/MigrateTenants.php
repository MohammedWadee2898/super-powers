<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Throwable;

class MigrateTenants extends Command
{
    protected $signature = 'tenants:migrate-all
        {--tenants=* : Only these companies (codes); default every company, suspended ones too}';

    protected $description = 'Run the pending migrations in every company\'s database, one after the other, and report each company\'s result; a failure does not stop the others';

    public function handle(): int
    {
        $tenants = Tenant::query()
            ->when($this->option('tenants'), fn ($query, array $ids) => $query->whereKey($ids))
            ->orderBy('id')
            ->get();

        $results = $tenants->map(function (Tenant $tenant): array {
            // Never create a database here: a company whose database is not where its record says is reported.
            if (! $tenant->database()->manager()->databaseExists($tenant->database()->getName())) {
                return [$tenant->id, 'FAILED', "Its database {$tenant->database()->getName()} was not found."];
            }

            try {
                [$code, $output] = $tenant->run(fn (): array => [
                    Artisan::call('migrate', config('tenancy.migration_parameters')),
                    Artisan::output(),
                ]);
            } catch (Throwable $exception) {
                report($exception);
                [$code, $output] = [self::FAILURE, $exception->getMessage()];
            }

            return [$tenant->id, $code === self::SUCCESS ? 'migrated' : 'FAILED', $this->lastLine($output)];
        });

        $this->table(['Company', 'Result', 'Detail'], $results->all());

        $failed = $results->where(1, 'FAILED')->count();
        $failed === 0
            ? $this->components->info("{$results->count()} companies migrated.")
            : $this->components->error("{$failed} of {$results->count()} companies failed; the others are migrated.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function lastLine(string $output): string
    {
        $lines = array_values(array_filter(array_map('trim', explode("\n", $output))));

        return $lines === [] ? '' : preg_replace(['/^(INFO|WARN|ERROR)\s+/', '/\s+/'], ['', ' '], end($lines));
    }
}
