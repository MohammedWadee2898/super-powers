<?php

namespace Tests\Feature\ApiV2;

use App\Enums\PermissionKey;
use App\Jobs\SendSubscriptionMessage;
use App\Models\Bank;
use App\Models\Branch;
use App\Models\CashBox;
use App\Models\DisconnectionList;
use App\Models\DisconnectionListItem;
use App\Models\MeterBox;
use App\Models\Permission;
use App\Models\ReadingCycle;
use App\Models\ReadingEntrySetting;
use App\Models\Subscription;
use App\Models\SubscriptionTransaction;
use App\Models\Tariff;
use App\Models\TariffSegment;
use App\Models\User;
use App\Notifications\ActionCompleted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Symfony\Component\Yaml\Yaml;
use Tests\TestCase;

/**
 * The answers of API v2 against its contract (openapi.yaml beside this
 * test, kept identical to docs/saas/api-v2/openapi.yaml). Every route is
 * described there, and each answer has the types, required fields and
 * enum values its schema gives.
 */
class ApiV2ContractTest extends TestCase
{
    use CallsApiV2;
    use RefreshDatabase;

    /** @var list<string> What did not match, collected over a journey. */
    private array $mismatches = [];

    /** @var array<string, mixed>|null */
    private static ?array $contract = null;

    /** @return array<string, mixed> */
    private function contract(): array
    {
        return self::$contract ??= Yaml::parseFile(__DIR__.'/openapi.yaml');
    }

    public function test_the_published_contract_is_the_tested_one(): void
    {
        $this->assertFileEquals(__DIR__.'/openapi.yaml', base_path('docs/saas/api-v2/openapi.yaml'));
    }

    public function test_every_v2_route_is_in_the_contract(): void
    {
        $normalize = fn (string $path): string => preg_replace('/\{[^}]+\}/', '{}', $path);
        $documented = collect($this->contract()['paths'])
            ->flatMap(fn (array $operations, string $path): array => collect(array_keys($operations))->map(fn (string $method): string => $method.' '.$normalize($path))->all())
            ->all();

        $routes = collect(app('router')->getRoutes()->getRoutes())
            ->filter(fn (Route $route): bool => str_starts_with((string) $route->getName(), 'v2.'))
            ->flatMap(fn (Route $route): array => collect($route->methods())->reject(fn (string $method): bool => $method === 'HEAD')
                ->map(fn (string $method): string => strtolower($method).' '.$normalize(substr($route->uri(), strlen('api/v2'))))->all())
            ->values();

        $this->assertNotEmpty($routes);
        $this->assertSame([], $routes->diff($documented)->values()->all());
    }

    public function test_the_field_answers_match_their_schemas(): void
    {
        Queue::fake([SendSubscriptionMessage::class]);
        config(['services.sms.driver' => 'http']);
        $this->travelTo(Carbon::parse('2026-10-22 10:00', 'Asia/Gaza'));
        $branch = Branch::factory()->create();
        ReadingEntrySetting::factory()->forBranch($branch)->create(['open_days' => [4], 'reading_day' => 4, 'assignment_lead_days' => 1]);
        $manager = User::factory()->branchAdmin()->create(['branch_id' => $branch->id, 'username' => 'manager']);
        $manager->permissions()->syncWithoutDetaching(Permission::idsFor([PermissionKey::RecordCashPayments, PermissionKey::RecordTransferPayments]));
        $box = MeterBox::factory()->create(['branch_id' => $branch->id]);
        $subscription = Subscription::factory()->create(['branch_id' => $branch->id, 'meter_box_id' => $box->id, 'circuit_breaker_id' => null, 'initial_reading' => 100, 'subscription_phone' => '0599000222']);
        $second = Subscription::factory()->create(['branch_id' => $branch->id]);
        SubscriptionTransaction::factory()->for($subscription)->create(['amount' => '100.00']);
        SubscriptionTransaction::factory()->for($second)->create(['amount' => '100.00']);
        $cycle = ReadingCycle::factory()->create(['branch_id' => $branch->id, 'week_start' => '2026-10-16', 'week_end' => '2026-10-22', 'reading_date' => '2026-10-22', 'created_by' => $manager->id]);
        CashBox::factory()->create(['branch_id' => $branch->id, 'user_id' => $manager->id]);

        $this->check('get', '/app/version', $this->asApp()->getJson('/api/v2/app/version'));
        $this->check('get', '/brand', $this->getJson('/api/v2/brand'));
        $login = $this->check('post', '/auth/login', $this->postJson('/api/v2/auth/login', ['username' => 'manager', 'password' => 'password']));
        $this->withToken($login->json('token'));
        $this->check('get', '/me', $this->getJson('/api/v2/me'));
        $this->check('get', '/subscriptions', $this->getJson('/api/v2/subscriptions'));
        $this->check('get', '/subscriptions/{subscription}', $this->getJson("/api/v2/subscriptions/{$subscription->id}"));
        $this->check('get', '/subscriptions/{subscription}', $this->getJson('/api/v2/subscriptions/999999'));
        $this->check('post', '/subscriptions/{subscription}/payments', $this->postJson("/api/v2/subscriptions/{$subscription->id}/payments", [
            'operation_id' => $this->operationId(), 'collector_confirmed' => true, 'amount' => '10', 'currency' => 'ILS', 'payment_method' => 'bank_transfer',
            'bank_name' => 'بنك فلسطين', 'sender_name' => 'سامي', 'reference_number' => 'C-1',
        ]));
        $this->check('post', '/subscriptions/{subscription}/payments', $this->postJson("/api/v2/subscriptions/{$subscription->id}/payments", ['operation_id' => $this->operationId()]));
        $this->check('get', '/subscriptions/{subscription}/transactions', $this->getJson("/api/v2/subscriptions/{$subscription->id}/transactions"));
        $this->check('post', '/subscriptions/{subscription}/charges', $this->postJson("/api/v2/subscriptions/{$subscription->id}/charges", ['operation_id' => $this->operationId(), 'type' => 'penalty', 'amount' => '5', 'notes' => 'تأخير']));
        $this->check('post', '/subscriptions/{subscription}/discounts', $this->postJson("/api/v2/subscriptions/{$subscription->id}/discounts", ['operation_id' => $this->operationId(), 'method' => 'shekel', 'value' => '5']));
        $this->check('post', '/subscriptions/{subscription}/clearings', $this->postJson("/api/v2/subscriptions/{$subscription->id}/clearings", ['operation_id' => $this->operationId(), 'amount' => '5', 'notes' => 'صيانة']));
        $this->check('post', '/split-payments', $this->postJson('/api/v2/split-payments', ['operation_id' => $this->operationId(), 'collector_confirmed' => true, 'total_amount' => '20',
            'bank_name' => 'بنك فلسطين', 'sender_name' => 'سامي', 'reference_number' => 'S-1', 'parts' => [['subscription_id' => $subscription->id, 'amount' => '10'], ['subscription_id' => $second->id, 'amount' => '10']]]));
        $this->check('get', '/payments/reference-status', $this->getJson('/api/v2/payments/reference-status?reference_number=C-1'));
        $this->check('get', '/collections/today', $this->getJson('/api/v2/collections/today'));
        $this->check('get', '/messages/subscribers', $this->getJson('/api/v2/messages/subscribers'));
        $this->check('post', '/subscriptions/{subscription}/messages', $this->postJson("/api/v2/subscriptions/{$subscription->id}/messages", ['operation_id' => $this->operationId(), 'body' => 'مرحباً']));
        $this->check('get', '/subscriptions/{subscription}/messages', $this->getJson("/api/v2/subscriptions/{$subscription->id}/messages"));
        $this->check('get', '/cash-boxes/mine', $this->getJson('/api/v2/cash-boxes/mine'));
        $this->check('get', '/reading-distribution', $this->getJson('/api/v2/reading-distribution'));
        $this->check('post', '/reading-cycles/{cycle}/assignments', $this->postJson("/api/v2/reading-cycles/{$cycle->id}/assignments", [
            'operation_id' => $this->operationId(), 'box_ids' => [$box->id], 'target' => 'mobile', 'user_id' => $manager->id, 'publish' => true,
        ]));
        $this->check('post', '/reading-cycles/{cycle}/assignments/approve', $this->postJson("/api/v2/reading-cycles/{$cycle->id}/assignments/approve", ['operation_id' => $this->operationId()]));
        $work = $this->check('get', '/reading-assignments', $this->getJson('/api/v2/reading-assignments'))->json('assignments.0');
        $this->check('post', '/reading-assignments/sync', $this->postJson('/api/v2/reading-assignments/sync', ['readings' => [[
            'operation_id' => $this->operationId(), 'assignment_id' => $work['id'], 'authorization' => $work['authorization'],
            'subscription_id' => $subscription->id, 'current_reading' => '150', 'captured_at' => now()->toIso8601String(),
        ]]]));
        $this->check('get', '/readings', $this->getJson('/api/v2/readings'));
        $this->check('put', '/me/work-branch', $this->putJson('/api/v2/me/work-branch', ['branch_id' => $branch->id]));
        $this->check('post', '/auth/logout', $this->postJson('/api/v2/auth/logout'));
        $this->check('get', '/me', $this->getJson('/api/v2/me'));

        $this->assertSame([], $this->mismatches, implode("\n", $this->mismatches));
    }

    public function test_the_daily_administration_answers_match_their_schemas(): void
    {
        Queue::fake([SendSubscriptionMessage::class]);
        config(['services.sms.driver' => 'http']);
        $this->travelTo(Carbon::parse('2026-10-11 10:00', 'Asia/Gaza'));
        $branch = Branch::factory()->create();
        $head = User::factory()->branchAdmin()->create(['branch_id' => $branch->id]);
        $head->permissions()->sync(Permission::idsFor([
            PermissionKey::ViewSubscriptions, PermissionKey::UpdateSubscriptions, PermissionKey::RecordCollections, PermissionKey::RecordCashPayments, PermissionKey::RecordTransferPayments,
            PermissionKey::ViewMeterReadings, PermissionKey::ApproveMeterReadings, PermissionKey::ManageReadingAssignments, PermissionKey::ReviewReadingSubmissions,
            PermissionKey::ManageBranchClosings, PermissionKey::CloseCashBoxes, PermissionKey::ViewCollections, PermissionKey::ViewDebtAging, PermissionKey::ViewTransactionAudit,
            PermissionKey::ViewFinancialReports, PermissionKey::ViewBranchPerformance, PermissionKey::ViewDisconnections, PermissionKey::WarnDisconnections, PermissionKey::ExecuteDisconnections,
        ]));
        $auditor = User::factory()->create();
        $auditor->permissions()->sync(Permission::idsFor([PermissionKey::AuditClosings, PermissionKey::ViewSubscriptions]));
        $subscription = Subscription::factory()->create(['branch_id' => $branch->id, 'circuit_breaker_id' => null, 'phone' => '0599000111']);
        SubscriptionTransaction::factory()->for($subscription)->create(['amount' => '500.00']);
        $cycle = ReadingCycle::factory()->create(['branch_id' => $branch->id]);
        $list = DisconnectionList::factory()->create(['branch_id' => $branch->id, 'created_by' => $head->id]);
        $item = DisconnectionListItem::factory()->create(['disconnection_list_id' => $list->id, 'subscription_id' => $subscription->id]);
        $head->notify(new ActionCompleted('subscription-phone-updated', 'أحمد'));

        $this->asApp($head);
        $this->check('post', '/branches/{branch}/cash-boxes/actions/{action}', $this->postJson("/api/v2/branches/{$branch->id}/cash-boxes/actions/start", ['operation_id' => $this->operationId()]));
        $payment = $this->postJson("/api/v2/subscriptions/{$subscription->id}/payments", [
            'operation_id' => $this->operationId(), 'collector_confirmed' => true, 'amount' => '50', 'currency' => 'ILS', 'payment_method' => 'bank_transfer',
            'bank_name' => Bank::receiverNames()[0], 'sender_name' => 'سامي', 'reference_number' => 'C-9',
        ])->assertCreated()->json('id');
        $entry = SubscriptionTransaction::query()->findOrFail($payment)->boxEntry;
        $this->check('get', '/subscriptions', $this->getJson('/api/v2/subscriptions?balance=owing&status=active'));
        $this->check('get', '/subscriptions/{subscription}/statement', $this->getJson("/api/v2/subscriptions/{$subscription->id}/statement"));
        $this->check('get', '/subscriptions/{subscription}/payments/{transaction}/receipt', $this->getJson("/api/v2/subscriptions/{$subscription->id}/payments/{$payment}/receipt"));
        $this->check('patch', '/subscriptions/{subscription}/phone', $this->patchJson("/api/v2/subscriptions/{$subscription->id}/phone", ['operation_id' => $this->operationId(), 'phone' => '0599000333']));
        $this->check('patch', '/subscriptions/{subscription}/phone', $this->patchJson("/api/v2/subscriptions/{$subscription->id}/phone", ['operation_id' => $this->operationId(), 'phone' => '1']));
        $this->check('get', '/meter-readings', $this->getJson('/api/v2/meter-readings?status=all'));
        $this->check('post', '/meter-readings/approve', $this->postJson('/api/v2/meter-readings/approve', ['operation_id' => $this->operationId(), 'reading_ids' => [1]]));
        $this->check('get', '/reading-cycles/current', $this->getJson('/api/v2/reading-cycles/current'));
        $this->check('get', '/reading-cycles/{cycle}/submissions', $this->getJson("/api/v2/reading-cycles/{$cycle->id}/submissions"));
        $this->check('post', '/reading-submissions/{submission}/review', $this->postJson('/api/v2/reading-submissions/999999/review', ['operation_id' => $this->operationId(), 'decision' => 'reject']));
        $this->check('get', '/branches/{branch}/cash-boxes', $this->getJson("/api/v2/branches/{$branch->id}/cash-boxes?place=open"));
        $this->check('post', '/branches/{branch}/cash-boxes/actions/{action}', $this->postJson("/api/v2/branches/{$branch->id}/cash-boxes/actions/receive", ['operation_id' => $this->operationId(), 'record' => $entry->cash_box_id]));
        $this->check('post', '/cash-boxes/{box}/confirm', $this->postJson("/api/v2/cash-boxes/{$entry->cash_box_id}/confirm", ['operation_id' => $this->operationId()]));
        $this->check('post', '/audit-notes/{note}/reply', $this->postJson('/api/v2/audit-notes/999999/reply', ['operation_id' => $this->operationId(), 'body' => 'تم']));
        $this->check('get', '/collections/summary', $this->getJson('/api/v2/collections/summary'));
        $this->check('get', '/dashboard', $this->getJson('/api/v2/dashboard'));
        $this->check('get', '/dashboard/debts', $this->getJson('/api/v2/dashboard/debts'));
        $this->check('get', '/dashboard/latest-payments', $this->getJson('/api/v2/dashboard/latest-payments'));
        $this->check('get', '/ledger', $this->getJson('/api/v2/ledger'));
        $this->check('get', '/receivables', $this->getJson('/api/v2/receivables'));
        $this->check('get', '/transaction-audit', $this->getJson('/api/v2/transaction-audit'));
        $this->check('get', '/reports/summary', $this->getJson('/api/v2/reports/summary'));
        $this->check('get', '/branch-performance', $this->getJson('/api/v2/branch-performance'));
        $this->check('get', '/branch-performance/{branch}', $this->getJson("/api/v2/branch-performance/{$branch->id}"));
        $this->check('get', '/disconnection-lists', $this->getJson('/api/v2/disconnection-lists'));
        $this->check('get', '/disconnection-lists/{list}', $this->getJson("/api/v2/disconnection-lists/{$list->id}"));
        $this->check('post', '/disconnection-lists/{list}/items/preview', $this->postJson("/api/v2/disconnection-lists/{$list->id}/items/preview", ['ids' => [$item->id]]));
        $this->check('post', '/disconnection-lists/{list}/items/warn', $this->postJson("/api/v2/disconnection-lists/{$list->id}/items/warn", ['operation_id' => $this->operationId(), 'ids' => [$item->id], 'channel' => 'sms', 'body' => 'إنذار']));
        $this->check('post', '/disconnection-lists/{list}/items/confirm', $this->postJson("/api/v2/disconnection-lists/{$list->id}/items/confirm", ['operation_id' => $this->operationId(), 'ids' => [$item->id], 'fees' => [$item->id => '0'], 'confirmed' => true]));
        $this->check('get', '/notifications', $this->getJson('/api/v2/notifications'));
        $this->check('post', '/notifications/read', $this->postJson('/api/v2/notifications/read', ['operation_id' => $this->operationId()]));

        $this->asApp($auditor);
        $this->check('get', '/cash-box-entries/{entry}/bank-audit', $this->getJson("/api/v2/cash-box-entries/{$entry->id}/bank-audit"));
        $this->check('post', '/cash-box-entries/{entry}/bank-audit', $this->postJson("/api/v2/cash-box-entries/{$entry->id}/bank-audit", ['operation_id' => $this->operationId(), 'bank_amount' => '50']));
        $period = $this->check('get', '/branches/{branch}/cash-boxes', $this->getJson("/api/v2/branches/{$branch->id}/cash-boxes"))->json();
        $this->check('post', '/period-audits', $this->postJson('/api/v2/period-audits', ['operation_id' => $this->operationId(), 'branch_id' => $branch->id, 'week' => $period['week'],
            'box_ids' => $period['period_audit']['box_ids'], 'snapshot' => $period['period_audit']['snapshot'], 'confirmed' => true]));
        $this->check('post', '/cash-boxes/{box}/audit', $this->postJson("/api/v2/cash-boxes/{$entry->cash_box_id}/audit", ['operation_id' => $this->operationId(), 'confirmed' => true]));

        $this->assertSame([], $this->mismatches, implode("\n", $this->mismatches));
    }

    /**
     * Checks an answer against the schema its operation gives its status.
     */
    public function test_the_subscriber_management_answers_match_their_schemas(): void
    {
        $owner = User::factory()->superAdmin()->create();
        $branch = Branch::factory()->create();
        $box = MeterBox::factory()->create(['branch_id' => $branch->id]);
        $segment = TariffSegment::factory()->create(['name' => 'مدارس']);
        $tariff = Tariff::query()->value('id') ?? Tariff::factory()->residential()->create()->id;
        $subscriber = [
            'full_name' => 'أحمد سالم', 'national_id' => '012345678', 'phone' => '0591234567', 'tariff_id' => $tariff, 'tariff_segment_id' => $segment->id,
            'branch_id' => $branch->id, 'meter_box_id' => $box->id, 'status' => 'active', 'minimum_charge' => '15', 'initial_reading' => '120',
        ];

        $this->asApp($owner);
        $this->check('get', '/subscriptions/new', $this->getJson('/api/v2/subscriptions/new'));
        $id = $this->check('post', '/subscriptions', $this->postJson('/api/v2/subscriptions', ['operation_id' => $this->operationId(), ...$subscriber]))->json('subscription.id');
        $this->check('post', '/subscriptions', $this->postJson('/api/v2/subscriptions', ['operation_id' => $this->operationId(), ...$subscriber]));
        $this->check('get', '/subscriptions/{subscription}/edit', $this->getJson("/api/v2/subscriptions/{$id}/edit"));
        $this->check('put', '/subscriptions/{subscription}', $this->putJson("/api/v2/subscriptions/{$id}", ['operation_id' => $this->operationId(), ...$subscriber, 'full_name' => 'سامي']));
        $this->check('put', '/subscriptions/{subscription}', $this->putJson('/api/v2/subscriptions/999999', ['operation_id' => $this->operationId(), ...$subscriber]));
        $this->check('get', '/meter-boxes/options', $this->getJson('/api/v2/meter-boxes/options?search='.urlencode($box->box_number)));
        $this->check('get', '/tariff-segments', $this->getJson('/api/v2/tariff-segments'));
        $added = $this->check('post', '/tariff-segments', $this->postJson('/api/v2/tariff-segments', ['operation_id' => $this->operationId(), 'name' => 'مساجد']))->json('id');
        $this->check('post', '/tariff-segments', $this->postJson('/api/v2/tariff-segments', ['operation_id' => $this->operationId(), 'name' => 'مساجد']));
        $this->check('put', '/tariff-segments/{segment}', $this->putJson("/api/v2/tariff-segments/{$added}", ['operation_id' => $this->operationId(), 'name' => 'مساجد ومراكز']));

        $this->assertSame([], $this->mismatches, implode("\n", $this->mismatches));
    }

    private function check(string $method, string $path, TestResponse $response): TestResponse
    {
        $operation = $this->contract()['paths'][$path][$method] ?? null;
        $this->assertNotNull($operation, "{$method} {$path} is not in the contract");
        $status = (string) $response->getStatusCode();
        $this->assertArrayHasKey($status, $operation['responses'], "{$method} {$path} answered {$status}: ".$response->getContent());
        $described = $this->resolve($operation['responses'][$status]);
        $schema = $described['content']['application/json']['schema'] ?? null;

        if ($schema !== null) {
            $errors = [];
            $this->validate($response->json(), $schema, '$', $errors);
            array_push($this->mismatches, ...array_map(fn (string $error): string => "{$method} {$path} ({$status}) {$error}", $errors));
        }

        return $response;
    }

    /**
     * @param  array<string, mixed>  $node
     * @return array<string, mixed>
     */
    private function resolve(array $node): array
    {
        while (isset($node['$ref'])) {
            $node = data_get($this->contract(), str_replace('/', '.', substr($node['$ref'], 2)));
        }

        return $node;
    }

    /**
     * @param  array<string, mixed>  $schema
     * @param  list<string>  $errors
     */
    private function validate(mixed $value, array $schema, string $at, array &$errors): void
    {
        $schema = $this->resolve($schema);

        foreach ($schema['allOf'] ?? [] as $part) {
            $this->validate($value, $part, $at, $errors);
        }
        if (isset($schema['oneOf'])) {
            $passes = array_filter($schema['oneOf'], function (array $option) use ($value, $at): bool {
                $optionErrors = [];
                $this->validate($value, $option, $at, $optionErrors);

                return $optionErrors === [];
            });
            if ($passes === []) {
                $errors[] = "{$at}: matches none of oneOf";
            }
        }
        if (isset($schema['type'])) {
            $types = (array) $schema['type'];
            $actual = match (true) {
                $value === null => 'null',
                is_bool($value) => 'boolean',
                is_int($value) => 'integer',
                is_float($value) => 'number',
                is_string($value) => 'string',
                is_array($value) && array_is_list($value) && ($value !== [] || ! in_array('object', $types, true)) => 'array',
                default => 'object',
            };
            if (! in_array($actual, $types, true) && ! ($actual === 'integer' && in_array('number', $types, true))) {
                $errors[] = "{$at}: is {$actual}, expected ".implode('|', $types);

                return;
            }
        }
        if (isset($schema['enum']) && ! in_array($value, $schema['enum'], true)) {
            $errors[] = "{$at}: ".json_encode($value).' is not one of '.json_encode($schema['enum']);
        }
        if (isset($schema['pattern']) && is_string($value) && ! preg_match('/'.str_replace('/', '\/', $schema['pattern']).'/u', $value)) {
            $errors[] = "{$at}: '{$value}' does not match {$schema['pattern']}";
        }
        if (is_array($value) && ! array_is_list($value) || (is_array($value) && $value === [] && isset($schema['properties']))) {
            foreach ($schema['required'] ?? [] as $required) {
                if (! array_key_exists($required, $value)) {
                    $errors[] = "{$at}: missing {$required}";
                }
            }
            foreach ($schema['properties'] ?? [] as $key => $property) {
                if (array_key_exists($key, $value)) {
                    $this->validate($value[$key], $property, "{$at}.{$key}", $errors);
                }
            }
        }
        if (is_array($value) && array_is_list($value) && isset($schema['items'])) {
            foreach ($value as $index => $item) {
                $this->validate($item, $schema['items'], "{$at}[{$index}]", $errors);
            }
        }
    }
}
