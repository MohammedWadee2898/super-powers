<?php

namespace App\Console\Commands;

use App\Console\Concerns\RunsInEveryTenant;
use App\Models\Branch;
use App\Models\ReadingCycle;
use App\Models\ReadingDistribution;
use App\Models\ReadingEntrySetting;
use App\Support\Readings\RecurringReadingDistribution;
use App\Support\Reports\DailySeries;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use RuntimeException;
use Throwable;

#[Signature('readings:prepare-distributions')]
#[Description('Prepare weekly reading assignments from each branch’s standing distribution')]
class PrepareReadingDistributions extends Command
{
    use RunsInEveryTenant;

    /**
     * Execute the console command. Each branch runs on its own: one that
     * fails is reported and the company's other branches are still prepared.
     */
    public function handle(RecurringReadingDistribution $distribution): int
    {
        $prepared = 0;
        $failedBranches = [];
        Branch::query()->where('is_active', true)->whereIn('id', ReadingDistribution::query()->select('branch_id')->distinct())
            ->eachById(function (Branch $branch) use ($distribution, &$prepared, &$failedBranches): void {
                try {
                    if ($this->prepareBranch($distribution, $branch)) {
                        $prepared++;
                    }
                } catch (Throwable $exception) {
                    report(new RuntimeException("Reading distributions failed for branch {$branch->id}: ".$exception->getMessage(), previous: $exception));
                    $failedBranches[] = $branch->id;
                }
            });

        $this->info('Prepared reading distributions for '.$prepared.' branches.');

        if ($failedBranches !== []) {
            $this->components->error('Reading distributions failed for branches: '.implode(', ', $failedBranches));

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /**
     * Prepare the branch's current cycle and any delayed one; true when something was prepared.
     */
    private function prepareBranch(RecurringReadingDistribution $distribution, Branch $branch): bool
    {
        $didPrepare = $distribution->prepare($branch) !== null;
        $weekStart = ReadingEntrySetting::forBranch($branch)->weekStartFor(DailySeries::today());
        $delayed = ReadingCycle::query()->where('branch_id', $branch->id)->whereNull('closed_at')
            ->whereDate('week_start', '<', $weekStart->toDateString())
            ->whereDate('reading_date', '>=', DailySeries::today()->toDateString())->get();

        foreach ($delayed as $cycle) {
            $didPrepare = ($distribution->prepare($branch, scheduledCycle: $cycle) !== null) || $didPrepare;
        }

        return $didPrepare;
    }
}
