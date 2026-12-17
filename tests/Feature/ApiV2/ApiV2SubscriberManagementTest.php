<?php

namespace Tests\Feature\ApiV2;

use App\Enums\PermissionKey;
use App\Models\ApiOperation;
use App\Models\Branch;
use App\Models\CircuitBreaker;
use App\Models\MeterBox;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Tariff;
use App\Models\TariffSegment;
use App\Models\Tenant;
use App\Models\TenantPlan;
use App\Models\User;
use App\Support\Subscriptions\SubscriptionRegistration;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Support\Facades\Event;
use PDOException;
use RuntimeException;
use Tests\TestCase;

/**
 * Phase 5c: registering and editing subscribers and their customer
 * segments from the app, with the website's rules, policies, branch and
 * plan limit, each write made once per operation.
 */
class ApiV2SubscriberManagementTest extends TestCase
{
    use CallsApiV2;
    use RefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    private function newSubscriber(array $overrides = []): array
    {
        return [
            'operation_id' => $this->operationId(),
            'full_name' => 'أحمد سالم',
            'national_id' => '012345678',
            'phone' => '0591234567',
            'tariff_id' => Tariff::query()->value('id') ?? Tariff::factory()->residential()->create()->id,
            'status' => 'active',
            'minimum_charge' => '15',
            'initial_reading' => '120',
            ...$overrides,
        ];
    }

    public function test_a_subscriber_is_registered_once_in_the_users_branch(): void
    {
        $clerk = $this->userWith([PermissionKey::ViewSubscriptions, PermissionKey::CreateSubscriptions, PermissionKey::UpdateSubscriptionMinimumCharge]);
        $box = MeterBox::factory()->create(['branch_id' => $clerk->branch_id]);
        $payload = $this->newSubscriber(['meter_box_id' => $box->id, 'branch_id' => Branch::factory()->create()->id, 'subscription_fee' => '50', 'charge_subscription_fee' => true]);

        $created = $this->asApp($clerk)->postJson('/api/v2/subscriptions', $payload)->assertCreated()
            ->assertJsonPath('subscription.full_name', 'أحمد سالم')->assertJsonPath('subscription.branch_id', $clerk->branch_id)
            ->assertJsonPath('subscription.meter_box.id', $box->id)->assertJsonPath('subscription.subscription_fee_charged', true);
        $this->postJson('/api/v2/subscriptions', $payload)->assertCreated()->assertHeader('Idempotent-Replayed', 'true');
        $this->postJson('/api/v2/subscriptions', [...$payload, 'full_name' => 'غيره'])->assertConflict()->assertJsonPath('code', 'operation_conflict');

        $subscription = Subscription::query()->sole();
        $this->assertSame($created->json('subscription.id'), $subscription->id);
        $this->assertSame('15.00', $subscription->minimum_charge);
        $this->assertSame('50.00', $subscription->balance());
        $this->assertSame('subscription-created', $clerk->notifications()->sole()->data['action']);
    }

    public function test_a_national_id_taken_by_a_concurrent_registration_is_a_validation_error_not_a_server_error(): void
    {
        $clerk = $this->userWith([PermissionKey::ViewSubscriptions, PermissionKey::CreateSubscriptions]);
        $box = MeterBox::factory()->create(['branch_id' => $clerk->branch_id]);
        // The other registration commits between this one's validation and its insert: the unique index refuses it.
        $this->mock(SubscriptionRegistration::class)->shouldReceive('register')->once()->andThrow(
            $this->uniqueViolation("Duplicate entry '012345678' for key 'subscriber_profiles.subscriber_profiles_national_id_unique'"),
        );

        $this->asApp($clerk)->postJson('/api/v2/subscriptions', $this->newSubscriber(['meter_box_id' => $box->id]))
            ->assertUnprocessable()->assertJsonPath('code', 'validation_failed')
            ->assertJsonPath('errors.national_id.0', 'رقم الهوية مسجل بالفعل. استخدم «إضافة اشتراك» من قائمة المشترك لإنشاء اشتراك آخر.');
    }

    public function test_another_unique_violation_is_not_taken_for_the_national_id(): void
    {
        $clerk = $this->userWith([PermissionKey::ViewSubscriptions, PermissionKey::CreateSubscriptions]);
        $box = MeterBox::factory()->create(['branch_id' => $clerk->branch_id]);
        $this->mock(SubscriptionRegistration::class)->shouldReceive('register')->once()->andThrow(
            $this->uniqueViolation("Duplicate entry 'x' for key 'subscriptions.subscriptions_account_number_unique'"),
        );

        $this->asApp($clerk)->postJson('/api/v2/subscriptions', $this->newSubscriber(['meter_box_id' => $box->id]))->assertStatus(500);
    }

    private function uniqueViolation(string $detail): UniqueConstraintViolationException
    {
        $driver = new PDOException("SQLSTATE[23000]: Integrity constraint violation: 1062 {$detail}");
        $driver->errorInfo = ['23000', 1062, $detail];

        return new UniqueConstraintViolationException('mysql', 'insert into `subscriber_profiles`', [], $driver);
    }

    public function test_registering_keeps_the_websites_rules_and_permissions(): void
    {
        $clerk = $this->userWith([PermissionKey::CreateSubscriptions]);
        $breaker = CircuitBreaker::factory()->create(['minimum_payment' => '30.00']);
        $foreignBox = MeterBox::factory()->create();

        $this->asApp($clerk)->postJson('/api/v2/subscriptions', $this->newSubscriber(['national_id' => '000000000', 'phone' => '123', 'meter_box_id' => $foreignBox->id, 'initial_reading' => null]))
            ->assertUnprocessable()->assertJsonPath('code', 'validation_failed')
            ->assertJsonPath('errors.national_id.0', 'رقم الهوية غير صالح.')
            ->assertJsonPath('errors.meter_box_id.0', 'اختر طبلونًا من طبلونات فرع المشترك.')
            ->assertJsonPath('errors.initial_reading.0', 'أدخل القراءة السابقة قبل تفعيل المشترك؛ منها يبدأ حساب استهلاكه.')
            ->assertJsonValidationErrors('phone');
        // Without the permission the minimum charge is the circuit breaker's, whatever was sent.
        $this->postJson('/api/v2/subscriptions', $this->newSubscriber(['circuit_breaker_id' => $breaker->id, 'minimum_charge' => '1']))->assertCreated()
            ->assertJsonPath('subscription.minimum_charge', '30.00');

        $this->asApp($this->userWith([PermissionKey::ViewSubscriptions]))->postJson('/api/v2/subscriptions', $this->newSubscriber(['national_id' => '087654321']))->assertForbidden();
        $this->getJson('/api/v2/subscriptions/new')->assertForbidden();
    }

    public function test_registering_stops_at_the_plans_limit(): void
    {
        tenant()->setAttribute('install_defaults', false);
        Tenant::query()->findOrFail(self::TENANT)->forceFill(['install_defaults' => false])->save();
        TenantPlan::query()->create(['tenant_id' => self::TENANT, 'plan_id' => Plan::factory()->create(['features' => ['mobile_app'], 'max_subscriptions' => 1])->id, 'starts_at' => today()]);
        $this->app->forgetScopedInstances();
        $clerk = $this->userWith([PermissionKey::CreateSubscriptions]);
        Subscription::factory()->create(['branch_id' => $clerk->branch_id]);

        $this->asApp($clerk)->postJson('/api/v2/subscriptions', $this->newSubscriber())->assertUnprocessable()->assertJsonValidationErrors('plan_limit');
        $this->assertSame(1, Subscription::query()->count());
    }

    public function test_the_forms_offer_the_websites_choices(): void
    {
        $owner = User::factory()->superAdmin()->create();
        $branch = Branch::factory()->create(['name' => 'فرع الرمال']);
        $segment = TariffSegment::factory()->create(['name' => 'مساجد']);
        $subscription = Subscription::factory()->create(['branch_id' => $branch->id, 'tariff_segment_id' => $segment->id]);

        $this->asApp($owner)->getJson('/api/v2/subscriptions/new')->assertOk()
            ->assertJsonPath('form.can_choose_branch', true)->assertJsonPath('form.can_edit_minimum_charge', true)
            ->assertJsonFragment(['id' => $branch->id, 'name' => 'فرع الرمال'])->assertJsonFragment(['id' => $segment->id, 'name' => 'مساجد'])
            ->assertJsonPath('form.statuses.0.value', 'active');
        $this->getJson("/api/v2/subscriptions/{$subscription->id}/edit")->assertOk()
            ->assertJsonPath('subscription.id', $subscription->id)->assertJsonPath('subscription.tariff_segment_id', $segment->id)
            ->assertJsonPath('subscription.meter_box.id', $subscription->meter_box_id);

        $clerk = $this->userWith([PermissionKey::CreateSubscriptions]);
        $this->asApp($clerk)->getJson('/api/v2/subscriptions/new')->assertOk()->assertJsonPath('form.branches', [])
            ->assertJsonPath('form.can_choose_branch', false)->assertJsonPath('form.can_edit_minimum_charge', false);
    }

    public function test_a_subscriber_is_edited_once_within_the_users_branch(): void
    {
        $editor = $this->userWith([PermissionKey::ViewSubscriptions, PermissionKey::UpdateSubscriptions]);
        $box = MeterBox::factory()->create(['branch_id' => $editor->branch_id]);
        $subscription = Subscription::factory()->create(['branch_id' => $editor->branch_id, 'meter_box_id' => $box->id, 'circuit_breaker_id' => null, 'minimum_charge' => '20.00']);
        $fields = $this->asApp($editor)->getJson("/api/v2/subscriptions/{$subscription->id}/edit")->assertOk()->json('subscription');
        $payload = [
            ...collect($fields)->only(['full_name', 'national_id', 'subscription_phone', 'address', 'meter_box_id', 'tariff_id', 'tariff_segment_id', 'status', 'accounting_type', 'circuit_breaker_id', 'minimum_charge', 'initial_reading', 'notes'])->all(),
            'operation_id' => $this->operationId(), 'full_name' => 'سامي محمود', 'minimum_charge' => '99',
        ];

        $this->putJson("/api/v2/subscriptions/{$subscription->id}", $payload)->assertOk()->assertJsonPath('subscription.full_name', 'سامي محمود')
            // Without the permission the minimum charge stays as it was.
            ->assertJsonPath('subscription.minimum_charge', '20.00');
        $this->putJson("/api/v2/subscriptions/{$subscription->id}", $payload)->assertOk()->assertHeader('Idempotent-Replayed', 'true');
        $this->putJson("/api/v2/subscriptions/{$subscription->id}", ['operation_id' => $this->operationId(), 'full_name' => ''])->assertUnprocessable()
            ->assertJsonValidationErrors(['full_name', 'tariff_id', 'status']);
        $this->assertSame('subscription-updated', $editor->notifications()->sole()->data['action']);

        $foreign = Subscription::factory()->create();
        $this->getJson("/api/v2/subscriptions/{$foreign->id}/edit")->assertNotFound();
        $this->putJson("/api/v2/subscriptions/{$foreign->id}", [...$payload, 'operation_id' => $this->operationId()])->assertNotFound();
        $this->asApp($this->userWith([PermissionKey::ViewSubscriptions], ['branch_id' => $editor->branch_id]))->putJson("/api/v2/subscriptions/{$subscription->id}", [...$payload, 'operation_id' => $this->operationId()])->assertForbidden();
        $this->getJson("/api/v2/subscriptions/{$subscription->id}/edit")->assertForbidden();
    }

    public function test_the_meter_box_search_is_the_websites(): void
    {
        $clerk = $this->userWith([PermissionKey::ViewSubscriptions, PermissionKey::CreateSubscriptions]);
        $box = MeterBox::factory()->create(['branch_id' => $clerk->branch_id, 'box_number' => 'B-17']);
        MeterBox::factory()->create();

        $this->asApp($clerk)->getJson('/api/v2/meter-boxes/options?search=B-17')->assertOk()
            ->assertJsonPath('data.0.id', $box->id)->assertJsonCount(1, 'data')->assertJsonPath('has_more', false);
        $this->asApp($this->userWith([PermissionKey::CreateTariffs]))->getJson('/api/v2/meter-boxes/options')->assertForbidden();
    }

    public function test_customer_segments_are_listed_added_and_renamed_with_the_tariff_permissions(): void
    {
        $manager = $this->userWith([PermissionKey::ViewTariffs, PermissionKey::CreateTariffs, PermissionKey::UpdateTariffs]);
        $schools = TariffSegment::factory()->create(['name' => 'مدارس']);
        Subscription::factory()->create(['tariff_segment_id' => $schools->id]);

        $this->asApp($manager)->getJson('/api/v2/tariff-segments')->assertOk()->assertJsonPath('can_create', true)
            ->assertJsonPath('data.0', ['id' => $schools->id, 'name' => 'مدارس', 'subscriptions_count' => 1, 'can_update' => true]);
        $add = ['operation_id' => $this->operationId(), 'name' => 'مساجد'];
        $id = $this->postJson('/api/v2/tariff-segments', $add)->assertCreated()->assertJsonPath('name', 'مساجد')->json('id');
        $this->postJson('/api/v2/tariff-segments', $add)->assertCreated()->assertHeader('Idempotent-Replayed', 'true');
        $this->postJson('/api/v2/tariff-segments', ['operation_id' => $this->operationId(), 'name' => 'مدارس'])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->putJson("/api/v2/tariff-segments/{$id}", ['operation_id' => $this->operationId(), 'name' => 'مساجد ومراكز'])->assertOk()->assertJsonPath('name', 'مساجد ومراكز');
        $this->assertSame(2, TariffSegment::query()->count());

        $viewer = $this->userWith([PermissionKey::ViewTariffs]);
        $this->asApp($viewer)->getJson('/api/v2/tariff-segments')->assertOk()->assertJsonPath('can_create', false)->assertJsonPath('data.0.can_update', false);
        $this->postJson('/api/v2/tariff-segments', ['operation_id' => $this->operationId(), 'name' => 'مستشفيات'])->assertForbidden();
        $this->putJson("/api/v2/tariff-segments/{$id}", ['operation_id' => $this->operationId(), 'name' => 'أخرى'])->assertForbidden();
        $this->asApp($this->userWith([PermissionKey::ViewSubscriptions]))->getJson('/api/v2/tariff-segments')->assertForbidden();
    }

    public function test_the_screens_follow_the_same_permissions(): void
    {
        $screens = fn (User $user): array => array_values(array_intersect(['subscriptions.create', 'subscriptions.edit', 'segments.manage'], array_column($this->asApp($user)->getJson('/api/v2/me')->json('screens'), 'key')));

        $this->assertSame([], $screens($this->userWith([PermissionKey::ViewSubscriptions])));
        $this->assertSame(['subscriptions.create', 'subscriptions.edit'], $screens($this->userWith([PermissionKey::CreateSubscriptions, PermissionKey::UpdateSubscriptions])));
        $this->assertSame(['segments.manage'], $screens($this->userWith([PermissionKey::ViewTariffs])));
        // No work branch, no subscription the policy would let them edit.
        $this->assertSame([], $screens($this->userWith([PermissionKey::UpdateSubscriptions], ['branch_id' => null])));
        $this->assertSame(['subscriptions.create', 'subscriptions.edit', 'segments.manage'], $screens(User::factory()->superAdmin()->create()));
    }

    public function test_a_retry_after_a_lost_answer_finds_the_registered_subscriber_and_never_charges_twice(): void
    {
        $clerk = $this->userWith([PermissionKey::CreateSubscriptions]);
        $payload = $this->newSubscriber(['subscription_fee' => '50', 'charge_subscription_fee' => true]);

        $first = $this->asApp($clerk)->postJson('/api/v2/subscriptions', $payload)->assertCreated()->json('subscription.id');
        // The answer was lost after the save committed (a 5xx later in the request, a killed worker): the ledger kept nothing.
        ApiOperation::query()->where('operation_id', $payload['operation_id'])->delete();
        $this->postJson('/api/v2/subscriptions', $payload)->assertCreated()->assertJsonPath('subscription.id', $first)->assertHeaderMissing('Idempotent-Replayed');

        $this->assertSame(1, Subscription::query()->count());
        $this->assertSame('50.00', Subscription::query()->sole()->balance());
        $this->assertSame(strtolower($payload['operation_id']), Subscription::query()->sole()->operation_id);
    }

    public function test_a_failing_bell_line_never_turns_a_saved_subscriber_into_an_error(): void
    {
        $clerk = $this->userWith([PermissionKey::CreateSubscriptions, PermissionKey::CreateTariffs]);
        Event::listen(NotificationSending::class, fn () => throw new RuntimeException('notifications table is down'));

        $this->asApp($clerk)->postJson('/api/v2/subscriptions', $this->newSubscriber())->assertCreated();
        $this->postJson('/api/v2/tariff-segments', ['operation_id' => $this->operationId(), 'name' => 'مساجد'])->assertCreated();

        $this->assertSame(1, Subscription::query()->count());
        $this->assertSame(0, $clerk->notifications()->count());
    }

    public function test_a_segment_retry_after_a_lost_answer_gets_the_segment_back(): void
    {
        $manager = $this->userWith([PermissionKey::CreateTariffs]);
        $add = ['operation_id' => $this->operationId(), 'name' => 'مساجد'];

        $id = $this->asApp($manager)->postJson('/api/v2/tariff-segments', $add)->assertCreated()->json('id');
        ApiOperation::query()->where('operation_id', $add['operation_id'])->delete();
        $this->postJson('/api/v2/tariff-segments', $add)->assertCreated()->assertJsonPath('id', $id);

        $this->assertSame(1, TariffSegment::query()->count());
    }

    public function test_a_failing_bell_line_never_fails_a_committed_phone_change(): void
    {
        $editor = $this->userWith([PermissionKey::ViewSubscriptions, PermissionKey::UpdateSubscriptions]);
        $subscription = Subscription::factory()->create(['branch_id' => $editor->branch_id]);
        Event::listen(NotificationSending::class, fn () => throw new RuntimeException('notifications table is down'));

        $this->asApp($editor)->patchJson("/api/v2/subscriptions/{$subscription->id}/phone", ['operation_id' => $this->operationId(), 'phone' => '0599123456'])->assertOk();

        $this->assertSame('0599123456', $subscription->refresh()->contactPhone());
    }
}
