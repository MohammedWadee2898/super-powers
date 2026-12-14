<?php

namespace App\Console\Concerns;

use App\Models\Tenant;
use App\Support\OperationsAlert;
use RuntimeException;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/**
 * A command that does a company's work. Inside a company (a test, a job,
 * `tenants:run`) it works on that company. Outside any, as the scheduler
 * runs it, it works on every active company in turn (but one being
 * restored from a backup): a company whose run
 * fails is reported to the log and, when the command names an alert, to
 * that company's Super Admins, and the others still run.
 */
trait RunsInEveryTenant
{
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (tenancy()->initialized) {
            return parent::execute($input, $output);
        }

        $failed = [];

        foreach (Tenant::query()->active()->orderBy('id')->get() as $tenant) {
            // One being restored from a backup is passed by: its data is being replaced.
            if ($tenant->isRestoring()) {
                $this->components->warn("Company {$tenant->id}: being restored, passed by.");

                continue;
            }

            $this->components->info("Company {$tenant->id}");

            try {
                $succeeded = $tenant->run(fn (): bool => $this->runForTenant($tenant, $input, $output));
            } catch (Throwable $exception) {
                // Entering the company failed (its database is unreachable, say).
                report($exception);
                $succeeded = false;
            }

            if (! $succeeded) {
                $failed[] = $tenant->id;
            }
        }

        tenancy()->end();

        $centralFailed = $this->alsoRunsCentrally() && parent::execute($input, $output) !== self::SUCCESS;

        if ($failed !== []) {
            $this->components->error('Failed for: '.implode(', ', $failed));
        }

        return $failed === [] && ! $centralFailed ? self::SUCCESS : self::FAILURE;
    }

    /**
     * The alert the company's Super Admins see when its run fails, or none.
     */
    protected function failureAlert(): ?string
    {
        return null;
    }

    /**
     * Whether the command also does the platform's own share, once every company is done.
     */
    protected function alsoRunsCentrally(): bool
    {
        return false;
    }

    private function runForTenant(Tenant $tenant, InputInterface $input, OutputInterface $output): bool
    {
        try {
            $succeeded = parent::execute($input, $output) === self::SUCCESS;
        } catch (Throwable $exception) {
            report($exception);
            $succeeded = false;
        }

        if (! $succeeded) {
            report(new RuntimeException("{$this->getName()} failed for the company {$tenant->id}; see the log."));

            if ($this->failureAlert() !== null) {
                rescue(fn () => OperationsAlert::notifySuperAdmins($this->failureAlert()));
            }
        }

        return $succeeded;
    }
}
