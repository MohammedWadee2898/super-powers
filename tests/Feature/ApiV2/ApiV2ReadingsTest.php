<?php

namespace Tests\Feature\ApiV2;

use App\Enums\PermissionKey;
use App\Models\Branch;
use App\Models\MeterBox;
use App\Models\MeterReading;
use App\Models\ReadingAssignment;
use App\Models\ReadingCycle;
use App\Models\ReadingEntrySetting;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * The reading screens: distributing boxes to readers, the reader's
 * assignments and uploads, a reading without an upload, and the weekly
 * readings list.
 */
class ApiV2ReadingsTest extends TestCase
{
    use CallsApiV2;
    use RefreshDatabase;

    private Branch $branch;

    private User $manager;

    private User $reader;

    private MeterBox $box;

    private Subscription $subscription;

    private ReadingCycle $cycle;

    protected function setUp(): void
    {
        parent::setUp();

        // The branch reads on Thursdays; the week of 16–22 October is read on the 22nd.
        $this->travelTo(Carbon::parse('2026-10-22 10:00', 'Asia/Gaza'));
        $this->branch = Branch::factory()->create();
        ReadingEntrySetting::factory()->forBranch($this->branch)->create(['open_days' => [4], 'reading_day' => 4, 'assignment_lead_days' => 1]);
        $this->manager = User::factory()->branchAdmin()->create(['branch_id' => $this->branch->id]);
        $this->reader = User::factory()->dataEntry()->create(['branch_id' => $this->branch->id]);
        $this->box = MeterBox::factory()->create(['branch_id' => $this->branch->id]);
        $this->subscription = Subscription::factory()->create(['branch_id' => $this->branch->id, 'meter_box_id' => $this->box->id, 'circuit_breaker_id' => null, 'initial_reading' => 100]);
        $this->cycle = ReadingCycle::factory()->create([
            'branch_id' => $this->branch->id, 'week_start' => '2026-10-16', 'week_end' => '2026-10-22', 'reading_date' => '2026-10-22', 'created_by' => $this->manager->id,
        ]);
    }

    private function assignToReader(): void
    {
        $this->asApp($this->manager)->postJson("/api/v2/reading-cycles/{$this->cycle->id}/assignments", [
            'operation_id' => $this->operationId(), 'box_ids' => [$this->box->id], 'target' => 'mobile', 'user_id' => $this->reader->id, 'publish' => true,
        ])->assertOk();
    }

    public function test_a_manager_distributes_boxes_once_per_operation(): void
    {
        $this->asApp($this->manager)->getJson('/api/v2/reading-distribution')
            ->assertOk()->assertJsonPath('branch.id', $this->branch->id)->assertJsonPath('cycle.id', $this->cycle->id)
            ->assertJsonPath('abilities', ['manage' => true, 'approve' => true])->assertJsonPath('boxes.0.id', $this->box->id);
        $payload = ['operation_id' => $this->operationId(), 'box_ids' => [$this->box->id], 'target' => 'mobile', 'user_id' => $this->reader->id];

        $this->postJson("/api/v2/reading-cycles/{$this->cycle->id}/assignments", $payload)
            ->assertOk()->assertExactJson(['moved' => 1, 'conflicts' => [], 'confirmation_box_ids' => []]);
        $this->postJson("/api/v2/reading-cycles/{$this->cycle->id}/assignments", $payload)->assertOk()->assertHeader('Idempotent-Replayed', 'true');
        $this->postJson("/api/v2/reading-cycles/{$this->cycle->id}/assignments", [...$payload, 'target' => 'paper'])->assertConflict();
        $this->postJson("/api/v2/reading-cycles/{$this->cycle->id}/assignments", ['operation_id' => $this->operationId(), 'target' => 'mobile'])
            ->assertUnprocessable()->assertJsonPath('errors.box_ids.0', 'اختر طبلونًا واحدًا على الأقل.')->assertJsonPath('errors.user_id.0', 'اختر القارئ.');

        $this->postJson("/api/v2/reading-cycles/{$this->cycle->id}/assignments/approve", ['operation_id' => $this->operationId()])
            ->assertOk()->assertJsonPath('approved', 1);
        $this->assertDatabaseHas('reading_assignments', ['meter_box_id' => $this->box->id, 'user_id' => $this->reader->id, 'status' => 'approved']);
    }

    public function test_distribution_needs_its_permissions_and_the_branch(): void
    {
        $distributor = $this->userWith([PermissionKey::ManageReadingAssignments], ['branch_id' => $this->branch->id]);
        $foreignCycle = ReadingCycle::factory()->create(['branch_id' => Branch::factory()->create()->id]);

        $this->asApp($this->reader)->getJson('/api/v2/reading-distribution')->assertForbidden();
        $this->asApp($distributor)->postJson("/api/v2/reading-cycles/{$this->cycle->id}/assignments/approve", ['operation_id' => $this->operationId()])->assertForbidden();
        $this->postJson("/api/v2/reading-cycles/{$this->cycle->id}/assignments", ['operation_id' => $this->operationId(), 'box_ids' => [$this->box->id], 'target' => 'paper', 'publish' => true])->assertForbidden();
        $this->postJson("/api/v2/reading-cycles/{$foreignCycle->id}/assignments", ['operation_id' => $this->operationId(), 'box_ids' => [$this->box->id], 'target' => 'paper'])->assertForbidden();
        $this->postJson('/api/v2/reading-cycles/999999/assignments', ['operation_id' => $this->operationId(), 'box_ids' => [$this->box->id], 'target' => 'paper'])
            ->assertNotFound()->assertJsonPath('code', 'not_found');

        $this->assertDatabaseCount('reading_assignments', 0);
    }

    public function test_a_closed_cycle_is_not_approved(): void
    {
        $this->cycle->update(['closed_at' => now()]);

        $this->asApp($this->manager)->postJson("/api/v2/reading-cycles/{$this->cycle->id}/assignments/approve", ['operation_id' => $this->operationId()])
            ->assertUnprocessable()->assertJsonPath('code', 'cycle_closed')->assertJsonPath('message', 'دورة القراءة مغلقة.');
    }

    public function test_a_reader_downloads_their_work_and_uploads_readings(): void
    {
        $this->assignToReader();

        $work = $this->asApp($this->reader)->getJson('/api/v2/reading-assignments')
            ->assertOk()->assertJsonStructure(['server_time', 'business_date', 'next_reading', 'assignments' => [['id', 'version', 'authorization', 'cycle', 'meter_box', 'subscriptions']]])
            ->json('assignments.0');
        $reading = ['operation_id' => $this->operationId(), 'assignment_id' => $work['id'], 'authorization' => $work['authorization'],
            'subscription_id' => $this->subscription->id, 'current_reading' => '150', 'captured_at' => now()->toIso8601String()];

        $this->postJson('/api/v2/reading-assignments/sync', ['readings' => [$reading]])->assertOk()
            ->assertJsonPath('results.0.status', 'accepted')->assertJsonPath('results.0.operation_id', $reading['operation_id']);
        $this->postJson('/api/v2/reading-assignments/sync', ['readings' => [$reading]])->assertOk()->assertJsonPath('results.0.status', 'accepted');
        $this->postJson('/api/v2/reading-assignments/sync', ['readings' => []])->assertUnprocessable()->assertJsonValidationErrors('readings');
        $this->postJson('/api/v2/reading-assignments/sync', ['readings' => [[...$reading, 'current_reading' => '160']]])
            ->assertStatus(409)->assertJsonPath('code', 'operation_conflict');

        $this->assertSame(150.0, MeterReading::query()->sole()->current_reading);
        $this->asApp($this->manager)->getJson('/api/v2/reading-assignments')->assertOk()->assertJsonCount(0, 'assignments');
        $collector = $this->userWith([PermissionKey::RecordCollections], ['branch_id' => $this->branch->id]);
        $this->asApp($collector)->getJson('/api/v2/reading-assignments')->assertForbidden();
        $this->postJson('/api/v2/reading-assignments/sync', ['readings' => [$reading]])->assertForbidden();
    }

    public function test_a_super_admin_uploads_the_readings_of_the_branch_they_work_in(): void
    {
        $admin = User::factory()->superAdmin()->create(['branch_id' => Branch::factory()->create()->id]);
        ReadingAssignment::factory()->mobile($admin)->approved()->create(['reading_cycle_id' => $this->cycle->id, 'meter_box_id' => $this->box->id, 'assigned_by' => $this->manager->id, 'approved_by' => $this->manager->id]);
        $this->asApp($admin)->putJson('/api/v2/me/work-branch', ['branch_id' => $this->branch->id])->assertOk();

        $work = $this->getJson('/api/v2/reading-assignments')->assertOk()->assertJsonCount(1, 'assignments')->json('assignments.0');
        $this->postJson('/api/v2/reading-assignments/sync', ['readings' => [['operation_id' => $this->operationId(), 'assignment_id' => $work['id'], 'authorization' => $work['authorization'],
            'subscription_id' => $this->subscription->id, 'current_reading' => '150', 'captured_at' => now()->toIso8601String()]]])
            ->assertOk()->assertJsonPath('results.0.status', 'accepted');

        $this->assertSame(150.0, MeterReading::query()->sole()->current_reading);
    }

    public function test_a_reading_without_an_upload_is_recorded_once(): void
    {
        $this->assignToReader();
        $reading = ['operation_id' => $this->operationId(), 'subscription_id' => $this->subscription->id, 'week_start' => '2026-10-16', 'current_reading' => '130'];

        $id = $this->asApp($this->reader)->postJson('/api/v2/readings', $reading)->assertCreated()->assertJsonPath('current_reading', 130)->json('id');
        $this->postJson('/api/v2/readings', $reading)->assertCreated()->assertHeader('Idempotent-Replayed', 'true')->assertJsonPath('id', $id);
        $this->postJson('/api/v2/readings', [...$reading, 'current_reading' => '131'])->assertConflict();

        $other = Subscription::factory()->create(['branch_id' => $this->branch->id, 'initial_reading' => 100, 'circuit_breaker_id' => null, 'meter_box_id' => MeterBox::factory()->create(['branch_id' => $this->branch->id])->id]);
        $this->postJson('/api/v2/readings', [...$reading, 'operation_id' => $this->operationId(), 'subscription_id' => $other->id])
            ->assertUnprocessable()->assertJsonValidationErrors('subscription_id');
        $collector = $this->userWith([PermissionKey::RecordCollections], ['branch_id' => $this->branch->id]);
        $this->asApp($collector)->postJson('/api/v2/readings', [...$reading, 'operation_id' => $this->operationId()])->assertForbidden();

        $this->assertDatabaseCount('meter_readings', 1);
    }

    public function test_the_weekly_readings_list_pages_and_needs_the_readings_view(): void
    {
        Subscription::factory()->count(2)->create(['branch_id' => $this->branch->id]);
        $viewer = $this->userWith([PermissionKey::ViewMeterReadings], ['branch_id' => $this->branch->id]);

        $this->asApp($viewer)->getJson('/api/v2/readings?per_page=2')
            ->assertOk()->assertJsonPath('week_start', '2026-10-16')->assertJsonPath('meta.total', 3)->assertJsonPath('meta.last_page', 2)
            ->assertJsonStructure(['week_end', 'week_options', 'data' => [['id', 'full_name', 'previous_reading', 'current_reading', 'status']]]);
        $this->getJson('/api/v2/readings?week=last-week')->assertUnprocessable()->assertJsonValidationErrors('week');

        $collector = $this->userWith([PermissionKey::RecordCollections], ['branch_id' => $this->branch->id]);
        $this->asApp($collector)->getJson('/api/v2/readings')->assertForbidden();
    }
}
