<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Closing;
use App\Models\User;
use App\Support\Closing\BranchClosingWorkflow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Throwable;

/**
 * QA reproduction for docs/qa/code.md M1 (not part of the suite): branch A's
 * closing state is broken (its periods are gone); closings:process must still
 * roll branch B on to its next week. Copy to tests/Feature/ and run it.
 */
class ClosingsProcessIsolationRepro extends TestCase
{
    use RefreshDatabase;

    public function test_one_broken_branch_does_not_stop_the_others(): void
    {
        $this->travelTo(now()->setDate(2026, 10, 11)->setTime(10, 0));
        $branchA = Branch::factory()->create();
        $branchB = Branch::factory()->create();
        app(BranchClosingWorkflow::class)->start($branchA->id, User::factory()->branchAdmin()->for($branchA)->create());
        app(BranchClosingWorkflow::class)->start($branchB->id, User::factory()->branchAdmin()->for($branchB)->create());
        $weekOfB = Closing::query()->where('branch_id', $branchB->id)->sole();
        Closing::query()->where('branch_id', $branchA->id)->delete();

        $this->travelTo($weekOfB->coverage_until->addMinute());
        try {
            $this->artisan('closings:process');
        } catch (Throwable $exception) {
            fwrite(STDERR, 'closings:process threw: '.$exception->getMessage()."\n");
        }

        $this->assertSame(2, Closing::query()->where('branch_id', $branchB->id)->count(), 'Branch B was not rolled on to its next week.');
    }
}
