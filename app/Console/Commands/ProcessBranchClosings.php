<?php

namespace App\Console\Commands;

use App\Console\Concerns\RunsInEveryTenant;
use App\Models\ClosingSetting;
use App\Support\Closing\BranchClosingWorkflow;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use RuntimeException;
use Throwable;

#[Signature('closings:process')]
#[Description('Close branch sessions at cutoff and open the next contiguous period')]
class ProcessBranchClosings extends Command
{
    use RunsInEveryTenant;

    protected function failureAlert(): ?string
    {
        return 'closings-failed';
    }

    /**
     * Execute the console command. Each branch runs on its own: one that
     * fails is reported and the company's other branches still roll over.
     */
    public function handle(BranchClosingWorkflow $workflow): int
    {
        $failedBranches = [];

        foreach (ClosingSetting::query()->whereNotNull('branch_id')->whereNotNull('workflow_started_at')->get() as $setting) {
            try {
                $workflow->refresh($setting->branch_id, attachMissed: true);
            } catch (Throwable $exception) {
                report(new RuntimeException("Closings failed for branch {$setting->branch_id}: ".$exception->getMessage(), previous: $exception));
                $failedBranches[] = $setting->branch_id;
            }
        }

        if ($failedBranches !== []) {
            $this->components->error('Closings failed for branches: '.implode(', ', $failedBranches));

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
