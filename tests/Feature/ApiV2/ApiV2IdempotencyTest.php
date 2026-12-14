<?php

namespace Tests\Feature\ApiV2;

use App\Enums\PermissionKey;
use App\Models\ApiOperation;
use App\Models\Subscription;
use App\Models\SubscriptionTransaction;
use App\Models\User;
use App\Support\Api\OperationLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * Every v2 write is made once per `operation_id` (OperationLedger): a replay
 * gets the first answer, other data is a conflict, another user's id is
 * not theirs, and a refused write frees its id.
 */
class ApiV2IdempotencyTest extends TestCase
{
    use CallsApiV2;
    use RefreshDatabase;

    private User $collector;

    private Subscription $subscription;

    protected function setUp(): void
    {
        parent::setUp();

        $this->collector = $this->userWith([PermissionKey::RecordCollections, PermissionKey::RecordCashPayments]);
        $this->subscription = Subscription::factory()->create(['branch_id' => $this->collector->branch_id]);
        SubscriptionTransaction::factory()->for($this->subscription)->create(['amount' => '100.00']);
    }

    /** @return array<string, mixed> */
    private function payment(string $operationId, string $amount = '40'): array
    {
        return ['operation_id' => $operationId, 'collector_confirmed' => true, 'amount' => $amount, 'currency' => 'ILS', 'payment_method' => 'cash'];
    }

    private function url(): string
    {
        return "/api/v2/subscriptions/{$this->subscription->id}/payments";
    }

    public function test_a_replay_with_the_same_data_returns_the_first_answer_without_paying_twice(): void
    {
        $operationId = $this->operationId();
        $first = $this->asApp($this->collector)->postJson($this->url(), $this->payment($operationId))
            ->assertCreated()->assertHeaderMissing('Idempotent-Replayed')->assertJsonPath('balance_after', '60.00');
        SubscriptionTransaction::factory()->for($this->subscription)->create(['amount' => '5.00', 'source_key' => 'later-charge']);

        $this->postJson($this->url(), $this->payment($operationId))
            ->assertCreated()->assertHeader('Idempotent-Replayed', 'true')->assertExactJson($first->json());

        $this->assertSame(1, SubscriptionTransaction::query()->where('type', SubscriptionTransaction::TYPE_PAYMENT)->count());
        $this->assertDatabaseHas('subscription_transactions', ['mobile_operation_id' => $operationId, 'amount' => '-40.00']);
    }

    public function test_the_same_id_with_other_data_is_a_conflict(): void
    {
        $operationId = $this->operationId();
        $this->asApp($this->collector)->postJson($this->url(), $this->payment($operationId))->assertCreated();

        $this->postJson($this->url(), $this->payment($operationId, '45'))
            ->assertConflict()->assertJsonPath('code', 'operation_conflict')
            ->assertJsonPath('message', 'أُرسلت هذه العملية سابقًا ببيانات مختلفة. ابدأ عملية جديدة.');
        $other = Subscription::factory()->create(['branch_id' => $this->collector->branch_id]);
        $this->postJson("/api/v2/subscriptions/{$other->id}/payments", $this->payment($operationId))->assertConflict();

        $this->assertSame(1, SubscriptionTransaction::query()->where('type', SubscriptionTransaction::TYPE_PAYMENT)->count());
    }

    public function test_another_users_operation_id_is_not_theirs(): void
    {
        $operationId = $this->operationId();
        $this->asApp($this->collector)->postJson($this->url(), $this->payment($operationId))->assertCreated();
        $colleague = $this->userWith([PermissionKey::RecordCollections, PermissionKey::RecordCashPayments], ['branch_id' => $this->collector->branch_id]);

        $this->asApp($colleague)->postJson($this->url(), $this->payment($operationId))
            ->assertForbidden()->assertJsonPath('code', 'operation_not_yours');
    }

    public function test_an_id_whose_first_request_is_still_running_is_answered_later(): void
    {
        $operationId = $this->operationId();
        ApiOperation::query()->create(['operation_id' => $operationId, 'user_id' => $this->collector->id, 'route' => 'v2.subscriptions.payments', 'fingerprint' => str_repeat('0', 64), 'locked_until' => now()->addMinute()]);

        $this->asApp($this->collector)->postJson($this->url(), $this->payment($operationId))->assertConflict();
        ApiOperation::query()->update(['fingerprint' => $this->fingerprintOfFirstTry($operationId)]);
        $this->postJson($this->url(), $this->payment($operationId))
            ->assertConflict()->assertJsonPath('code', 'operation_in_progress')->assertHeader('Retry-After', '2');

        // A request that never finished gives its id up once its time is over, to the same data only.
        $this->travel(OperationLedger::LOCK_SECONDS + 60)->seconds();
        $this->postJson($this->url(), $this->payment($operationId))->assertCreated();
        $this->assertSame(1, SubscriptionTransaction::query()->where('type', SubscriptionTransaction::TYPE_PAYMENT)->count());
    }

    public function test_a_refused_write_frees_its_id_for_corrected_data(): void
    {
        $operationId = $this->operationId();

        $this->asApp($this->collector)->postJson($this->url(), [...$this->payment($operationId), 'payment_method' => 'bank_transfer'])->assertUnprocessable();
        $this->assertDatabaseCount('api_operations', 0);

        $this->postJson($this->url(), $this->payment($operationId))->assertCreated();
        $this->assertDatabaseHas('api_operations', ['operation_id' => $operationId, 'status_code' => 201]);
    }

    public function test_a_write_without_a_valid_operation_id_is_refused_before_anything_runs(): void
    {
        $this->asApp($this->collector)->postJson($this->url(), $this->payment(''))
            ->assertUnprocessable()->assertJsonPath('code', 'validation_failed')->assertJsonPath('errors.operation_id.0', 'معرّف العملية مفقود. افتح النموذج من جديد.');
        $this->postJson($this->url(), $this->payment('not-a-uuid'))
            ->assertUnprocessable()->assertJsonPath('errors.operation_id.0', 'معرّف العملية غير صالح. افتح النموذج من جديد.');

        $this->assertSame(0, SubscriptionTransaction::query()->where('type', SubscriptionTransaction::TYPE_PAYMENT)->count());
    }

    public function test_a_request_that_outlived_its_lock_leaves_the_id_to_the_retry_that_took_it_over(): void
    {
        $operationId = $this->operationId();
        $ledger = app(OperationLedger::class);

        $first = $ledger->run($this->routedRequest($operationId), $this->collector, $operationId, function () use ($ledger, $operationId): Response {
            // The first request hangs past its lock; the app's retry takes the id over and succeeds.
            $this->travel(OperationLedger::LOCK_SECONDS + 1)->seconds();
            $retry = $ledger->run($this->routedRequest($operationId), $this->collector, $operationId, fn (): Response => response()->json(['id' => 7], 201));
            $this->assertSame(201, $retry->getStatusCode());

            return response()->json(['message' => 'refused'], 422);
        });

        $this->assertSame(422, $first->getStatusCode());
        $this->assertDatabaseHas('api_operations', ['operation_id' => $operationId, 'status_code' => 201, 'response' => '{"id":7}']);
    }

    public function test_an_uploaded_file_is_part_of_the_fingerprint(): void
    {
        $withFile = function (string $content): Request {
            $request = $this->routedRequest($this->operationId());
            $request->files->set('proof', UploadedFile::fake()->createWithContent('proof.jpg', $content));

            return $request;
        };

        $this->assertNotSame(
            OperationLedger::fingerprint($withFile('first image'), 'v2.subscriptions.payments'),
            OperationLedger::fingerprint($withFile('second image'), 'v2.subscriptions.payments'),
        );
        $this->assertSame(
            OperationLedger::fingerprint($withFile('same image'), 'v2.subscriptions.payments'),
            OperationLedger::fingerprint($withFile('same image'), 'v2.subscriptions.payments'),
        );
    }

    private function routedRequest(string $operationId): Request
    {
        $request = Request::create($this->url(), 'POST', $this->payment($operationId));
        $route = app('router')->getRoutes()->match($request);
        $request->setRouteResolver(fn () => $route->bind($request));

        return $request;
    }

    private function fingerprintOfFirstTry(string $operationId): string
    {
        return OperationLedger::fingerprint($this->routedRequest($operationId), 'v2.subscriptions.payments');
    }
}
