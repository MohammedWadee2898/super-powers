<?php

namespace Tests\Feature\ApiV2;

use App\Models\Branch;
use App\Models\MeterBox;
use App\Models\ReadingCycle;
use App\Models\ReadingEntrySetting;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Cache\Events\KeyWritten;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * The reader's hot paths cost a number of queries that does not grow with
 * the work: downloading the boxes costs the same for six boxes as for
 * two, and an upload a bounded number per reading (each is its own
 * transaction).
 */
class ApiV2QueryBudgetTest extends TestCase
{
    use CallsApiV2;
    use RefreshDatabase;

    private User $reader;

    private ReadingCycle $cycle;

    private Branch $branch;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-10-22 10:00', 'Asia/Gaza'));
        $this->branch = Branch::factory()->create();
        ReadingEntrySetting::factory()->forBranch($this->branch)->create(['open_days' => [4], 'reading_day' => 4, 'assignment_lead_days' => 1]);
        $this->manager = User::factory()->branchAdmin()->create(['branch_id' => $this->branch->id]);
        $this->reader = User::factory()->dataEntry()->create(['branch_id' => $this->branch->id]);
        $this->cycle = ReadingCycle::factory()->create([
            'branch_id' => $this->branch->id, 'week_start' => '2026-10-16', 'week_end' => '2026-10-22', 'reading_date' => '2026-10-22', 'created_by' => $this->manager->id,
        ]);
    }

    /** Give the reader more boxes of five subscribers each. */
    private function assignBoxes(int $boxes): void
    {
        $made = MeterBox::factory()->count($boxes)->create(['branch_id' => $this->branch->id]);
        foreach ($made as $box) {
            Subscription::factory()->count(5)->create(['branch_id' => $this->branch->id, 'meter_box_id' => $box->id, 'circuit_breaker_id' => null, 'initial_reading' => 100]);
        }
        $this->asApp($this->manager)->postJson("/api/v2/reading-cycles/{$this->cycle->id}/assignments", [
            'operation_id' => $this->operationId(), 'box_ids' => $made->modelKeys(), 'target' => 'mobile', 'user_id' => $this->reader->id, 'publish' => true,
        ])->assertOk();
    }

    private function queriesDuring(callable $call): int
    {
        $count = 0;
        DB::listen(function () use (&$count): void {
            $count++;
        });
        $call();

        return $count;
    }

    /** The reader's download once every box is marked downloaded (the first one also records that, box by box). */
    private function downloadQueries(): int
    {
        $this->asApp($this->reader)->getJson('/api/v2/reading-assignments')->assertOk();

        return $this->queriesDuring(fn () => $this->getJson('/api/v2/reading-assignments')->assertOk());
    }

    public function test_downloading_more_boxes_costs_no_more_queries(): void
    {
        $this->assignBoxes(2);
        $two = $this->downloadQueries();
        $this->assignBoxes(4);
        $six = $this->downloadQueries();

        $this->assertCount(6, $this->getJson('/api/v2/reading-assignments')->json('assignments'));
        $this->assertSame($two, $six);
    }

    public function test_an_upload_costs_a_bounded_number_of_queries_per_reading(): void
    {
        $this->assignBoxes(4);
        $readings = collect($this->asApp($this->reader)->getJson('/api/v2/reading-assignments')->json('assignments'))
            ->flatMap(fn (array $assignment): array => array_map(fn (array $subscription): array => [
                'operation_id' => $this->operationId(), 'assignment_id' => $assignment['id'], 'authorization' => $assignment['authorization'],
                'subscription_id' => $subscription['id'], 'current_reading' => '150', 'captured_at' => now()->toIso8601String(),
            ], $assignment['subscriptions']))->all();

        $versionWrites = 0;
        Event::listen(KeyWritten::class, function (KeyWritten $event) use (&$versionWrites): void {
            $versionWrites += (int) str_starts_with($event->key, 'report-version:');
        });

        $queries = $this->queriesDuring(fn () => $this->postJson('/api/v2/reading-assignments/sync', ['readings' => $readings])
            ->assertOk()->assertJsonPath('results.19.status', 'accepted'));

        $this->assertCount(20, $readings);
        // What the readings share (their cycle, tariff, discounts) is read once per upload, not per reading.
        $this->assertLessThanOrEqual(20 * 9, $queries, "{$queries} queries for 20 readings");
        // The report figures are marked out of date once for the upload, not once per reading.
        $this->assertSame(1, $versionWrites);
    }
}
