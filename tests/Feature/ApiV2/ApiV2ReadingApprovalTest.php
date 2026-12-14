<?php

namespace Tests\Feature\ApiV2;

use App\Enums\MeterReadingStatus;
use App\Enums\PermissionKey;
use App\Enums\ReadingSubmissionStatus;
use App\Enums\UserRole;
use App\Models\MeterBox;
use App\Models\MeterReading;
use App\Models\ReadingAssignment;
use App\Models\ReadingCycle;
use App\Models\ReadingSubmission;
use App\Models\Subscription;
use App\Models\User;
use App\Support\Readings\ReadingWeeks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Phase 5b reading screens: approving the week's readings and reviewing
 * the field readings held for review.
 */
class ApiV2ReadingApprovalTest extends TestCase
{
    use CallsApiV2;
    use RefreshDatabase;

    private function pendingReading(User $user, array $attributes = [], ?Subscription $subscription = null): MeterReading
    {
        $subscription ??= Subscription::factory()->create(['branch_id' => $user->branch_id]);

        return MeterReading::factory()->for($subscription)->create([
            'week_start' => ReadingWeeks::latestEndedWeekStart($user->branch_id)->toDateString(),
            'week_end' => ReadingWeeks::weekEndFor(ReadingWeeks::latestEndedWeekStart($user->branch_id), $user->branch_id)->toDateString(),
            ...$attributes,
        ]);
    }

    public function test_the_week_lists_its_readings_by_status_with_counts(): void
    {
        $approver = $this->userWith([PermissionKey::ViewMeterReadings, PermissionKey::ApproveMeterReadings]);
        $pending = $this->pendingReading($approver);
        $unusual = $this->pendingReading($approver, ['usual_consumption' => 5]);
        $approved = $this->pendingReading($approver, ['status' => MeterReadingStatus::Approved]);
        $missing = Subscription::factory()->create(['branch_id' => $approver->branch_id]);
        $this->pendingReading($this->userWith([]));

        $this->asApp($approver)->getJson('/api/v2/meter-readings')->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('summary', ['total' => 4, 'pending' => 2, 'approved' => 1, 'missing' => 1, 'unusual' => 1])
            ->assertJsonPath('abilities.approve', true)
            ->assertJsonPath('data.0.can_approve', true);
        $this->getJson('/api/v2/meter-readings?status=unusual')->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.reading_id', $unusual->id)->assertJsonPath('data.0.unusual_consumption', true);
        $this->getJson('/api/v2/meter-readings?status=approved')->assertJsonPath('data.0.reading_id', $approved->id)->assertJsonPath('data.0.can_approve', false);
        $this->getJson('/api/v2/meter-readings?status=missing')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $missing->id)->assertJsonPath('data.0.reading_id', null);
        $this->getJson("/api/v2/meter-readings?status=all&search={$pending->subscription->account_number}")->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v2/meter-readings?status=late')->assertUnprocessable()->assertJsonValidationErrors('status');
    }

    public function test_readings_are_approved_once_and_unusual_ones_need_confirming(): void
    {
        $approver = $this->userWith([PermissionKey::ViewMeterReadings, PermissionKey::ApproveMeterReadings]);
        $pending = $this->pendingReading($approver);
        $unusual = $this->pendingReading($approver, ['usual_consumption' => 5]);
        $payload = ['operation_id' => $this->operationId(), 'reading_ids' => [$pending->id, $unusual->id]];

        $this->asApp($approver)->postJson('/api/v2/meter-readings/approve', $payload)->assertOk()->assertJson(['approved' => 1, 'held_back' => 1]);
        $this->postJson('/api/v2/meter-readings/approve', $payload)->assertOk()->assertHeader('Idempotent-Replayed', 'true');
        $this->postJson('/api/v2/meter-readings/approve', [...$payload, 'confirm_unusual' => true])->assertConflict()->assertJsonPath('code', 'operation_conflict');
        $this->postJson('/api/v2/meter-readings/approve', ['operation_id' => $this->operationId(), 'reading_ids' => [$unusual->id]])->assertUnprocessable()
            ->assertJsonPath('errors.reading_ids.0', 'القراءات المختارة استهلاكها أعلى بكثير من المعتاد؛ راجعها، ثم حدّدها واعتمدها بعد تأكيدها.');
        $this->postJson('/api/v2/meter-readings/approve', ['operation_id' => $this->operationId(), 'reading_ids' => [$unusual->id], 'confirm_unusual' => true])->assertOk()->assertJsonPath('approved', 1);
        $this->postJson('/api/v2/meter-readings/approve', ['operation_id' => $this->operationId()])->assertUnprocessable()
            ->assertJsonPath('errors.reading_ids.0', 'اختر قراءة واحدة على الأقل لاعتمادها.');

        $this->assertSame(MeterReadingStatus::Approved, $pending->refresh()->status);
        $this->assertSame(MeterReadingStatus::Approved, $unusual->refresh()->status);
    }

    public function test_all_approves_the_week_in_the_branch_only(): void
    {
        $approver = $this->userWith([PermissionKey::ViewMeterReadings, PermissionKey::ApproveMeterReadings]);
        $own = $this->pendingReading($approver);
        $foreign = $this->pendingReading($this->userWith([]));

        $this->asApp($approver)->postJson('/api/v2/meter-readings/approve', ['operation_id' => $this->operationId(), 'all' => true, 'week' => $own->week_start->toDateString()])
            ->assertOk()->assertJsonPath('approved', 1);
        // Another branch's reading is never approved, by id either.
        $this->postJson('/api/v2/meter-readings/approve', ['operation_id' => $this->operationId(), 'reading_ids' => [$foreign->id]])->assertUnprocessable();
        $this->assertSame(MeterReadingStatus::Pending, $foreign->refresh()->status);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function searches(): array
    {
        return ['a phone the list does not search' => ['0599111222'], 'a meter box the list finds' => ['BOX-12'], 'a name' => ['سامي'], 'nothing' => ['']];
    }

    #[DataProvider('searches')]
    public function test_approving_all_approves_exactly_what_the_list_shows(string $search): void
    {
        $approver = $this->userWith([PermissionKey::ViewMeterReadings, PermissionKey::ApproveMeterReadings]);
        $box = MeterBox::factory()->create(['branch_id' => $approver->branch_id, 'box_number' => 'BOX-12']);
        $this->pendingReading($approver, subscription: Subscription::factory()->create(['branch_id' => $approver->branch_id, 'phone' => '0599111222', 'full_name' => 'أحمد']));
        $this->pendingReading($approver, subscription: Subscription::factory()->create(['branch_id' => $approver->branch_id, 'meter_box_id' => $box->id, 'full_name' => 'خالد']));
        $this->pendingReading($approver, subscription: Subscription::factory()->create(['branch_id' => $approver->branch_id, 'full_name' => 'سامي']));

        $listed = $this->asApp($approver)->getJson('/api/v2/meter-readings?per_page=100&search='.urlencode($search))->assertOk()->json();
        $response = $this->postJson('/api/v2/meter-readings/approve', ['operation_id' => $this->operationId(), 'all' => true, 'week' => $listed['week_start'], 'search' => $search]);

        $shown = collect($listed['data'])->pluck('reading_id')->sort()->values()->all();
        $this->assertSame($shown, MeterReading::query()->where('status', MeterReadingStatus::Approved)->orderBy('id')->pluck('id')->all());
        $shown === [] ? $response->assertUnprocessable()->assertJsonValidationErrors('reading_ids') : $response->assertOk()->assertJsonPath('approved', count($shown));
    }

    public function test_approving_needs_its_permission(): void
    {
        $viewer = $this->userWith([PermissionKey::ViewMeterReadings]);
        $reading = $this->pendingReading($viewer);

        $this->asApp($viewer)->getJson('/api/v2/meter-readings')->assertOk()->assertJsonPath('abilities.approve', false)->assertJsonPath('data.0.can_approve', false);
        $this->postJson('/api/v2/meter-readings/approve', ['operation_id' => $this->operationId(), 'reading_ids' => [$reading->id]])->assertForbidden();
        $this->asApp($this->userWith([PermissionKey::RecordCollections]))->getJson('/api/v2/meter-readings')->assertForbidden();
    }

    private function heldSubmission(User $branchUser): ReadingSubmission
    {
        $cycle = ReadingCycle::factory()->create(['branch_id' => $branchUser->branch_id]);
        $assignment = ReadingAssignment::factory()->create(['reading_cycle_id' => $cycle->id]);
        $subscription = Subscription::factory()->create(['branch_id' => $branchUser->branch_id, 'meter_box_id' => $assignment->meter_box_id]);

        return ReadingSubmission::query()->create([
            'reading_cycle_id' => $cycle->id, 'reading_assignment_id' => $assignment->id, 'subscription_id' => $subscription->id,
            'user_id' => User::factory()->create(['branch_id' => $branchUser->branch_id])->id, 'operation_id' => (string) Str::uuid(), 'assignment_version' => 1,
            'current_reading' => 90, 'captured_at' => now(), 'received_at' => now(), 'status' => ReadingSubmissionStatus::NeedsReview, 'issue' => 'below_previous',
        ]);
    }

    public function test_a_held_reading_is_listed_and_reviewed_once(): void
    {
        $supervisor = $this->userWith([PermissionKey::ManageReadingAssignments, PermissionKey::ReviewReadingSubmissions]);
        $held = $this->heldSubmission($supervisor);
        $payload = ['operation_id' => $this->operationId(), 'decision' => 'reject', 'note' => 'العداد لم يُقرأ جيدًا'];

        $this->asApp($supervisor)->getJson("/api/v2/reading-cycles/{$held->reading_cycle_id}/submissions")->assertOk()
            ->assertJsonPath('can_review', true)->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $held->id)->assertJsonPath('data.0.status', 'needs_review')->assertJsonPath('data.0.issue', __(ReadingSubmission::ISSUES['below_previous']));
        $this->postJson("/api/v2/reading-submissions/{$held->id}/review", $payload)->assertOk()
            ->assertJsonPath('status', 'rejected')->assertJsonPath('reviewed_by', $supervisor->name)->assertJsonPath('review_note', 'العداد لم يُقرأ جيدًا');
        $this->postJson("/api/v2/reading-submissions/{$held->id}/review", $payload)->assertOk()->assertHeader('Idempotent-Replayed', 'true');
        $this->postJson("/api/v2/reading-submissions/{$held->id}/review", ['operation_id' => $this->operationId(), 'decision' => 'reject'])
            ->assertUnprocessable()->assertJsonPath('errors.decision.0', 'تمت مراجعة هذه القراءة من قبل.');
        $this->postJson("/api/v2/reading-submissions/{$held->id}/review", ['operation_id' => $this->operationId(), 'decision' => 'maybe'])
            ->assertUnprocessable()->assertJsonValidationErrors('decision');
        $this->getJson("/api/v2/reading-cycles/{$held->reading_cycle_id}/submissions")->assertJsonPath('meta.total', 0);
        $this->getJson("/api/v2/reading-cycles/{$held->reading_cycle_id}/submissions?status=rejected")->assertJsonPath('meta.total', 1);
    }

    public function test_reviewing_needs_its_permission_and_the_branch(): void
    {
        $manager = $this->userWith([PermissionKey::ManageReadingAssignments]);
        $held = $this->heldSubmission($manager);
        $foreign = $this->heldSubmission($this->userWith([]));

        $this->asApp($manager)->getJson("/api/v2/reading-cycles/{$held->reading_cycle_id}/submissions")->assertOk()->assertJsonPath('can_review', false);
        $this->postJson("/api/v2/reading-submissions/{$held->id}/review", ['operation_id' => $this->operationId(), 'decision' => 'reject'])->assertForbidden();
        $this->getJson("/api/v2/reading-cycles/{$foreign->reading_cycle_id}/submissions")->assertForbidden();
        $reviewer = $this->userWith([PermissionKey::ReviewReadingSubmissions]);
        $this->asApp($reviewer)->postJson("/api/v2/reading-submissions/{$foreign->id}/review", ['operation_id' => $this->operationId(), 'decision' => 'reject'])->assertForbidden();
        $this->assertSame(ReadingSubmissionStatus::NeedsReview, $foreign->refresh()->status);
    }

    private function cycleOn(int $branchId, string $readingDate): ReadingCycle
    {
        $day = Carbon::parse($readingDate);

        return ReadingCycle::factory()->create([
            'branch_id' => $branchId, 'week_start' => $day->copy()->subDays(6)->toDateString(), 'week_end' => $day->toDateString(), 'reading_date' => $day->toDateString(),
        ]);
    }

    public function test_the_current_cycle_is_the_latest_whose_reading_day_came(): void
    {
        $this->travelTo(Carbon::parse('2026-12-14 10:00', 'Asia/Gaza'));
        $reviewer = $this->userWith([PermissionKey::ReviewReadingSubmissions]);
        // The latest ended week's round, with one reading held in it.
        $held = $this->heldSubmission($reviewer);
        $recent = ReadingCycle::query()->findOrFail($held->reading_cycle_id);
        $this->cycleOn($reviewer->branch_id, '2026-11-20');
        $this->cycleOn($reviewer->branch_id, '2026-12-17');
        $this->cycleOn($this->userWith([])->branch_id, '2026-12-14');
        $cycles = ReadingCycle::query()->count();

        $this->asApp($reviewer)->getJson('/api/v2/reading-cycles/current')->assertOk()
            ->assertJsonPath('cycle.id', $recent->id)->assertJsonPath('cycle.reading_date', $recent->reading_date->toDateString())
            ->assertJsonPath('cycle.closed', false)->assertJsonPath('cycle.needs_review', 1);
        // Looking never prepares the next round, as the distribution does.
        $this->assertSame($cycles, ReadingCycle::query()->count());
        $this->getJson('/api/v2/reading-cycles/current?branch=1')->assertUnprocessable()->assertJsonValidationErrors('branch');
    }

    public function test_the_current_cycle_is_null_before_any_round_and_needs_a_cycle_permission(): void
    {
        $viewer = $this->userWith([PermissionKey::ViewReadingAssignments]);
        $this->cycleOn($viewer->branch_id, now(config('app.business_timezone'))->addDays(3)->toDateString());

        $this->asApp($viewer)->getJson('/api/v2/reading-cycles/current')->assertOk()->assertJsonPath('cycle', null);
        $this->asApp($this->userWith([PermissionKey::RecordCollections]))->getJson('/api/v2/reading-cycles/current')->assertForbidden();
    }

    public function test_the_super_admin_names_the_branch_of_the_current_cycle(): void
    {
        $admin = User::factory()->create(['role' => UserRole::SuperAdmin, 'branch_id' => null]);
        $branchUser = $this->userWith([]);
        $cycle = $this->cycleOn($branchUser->branch_id, now(config('app.business_timezone'))->subDay()->toDateString());

        $this->asApp($admin)->getJson("/api/v2/reading-cycles/current?branch={$branchUser->branch_id}")->assertOk()->assertJsonPath('cycle.id', $cycle->id);
    }
}
