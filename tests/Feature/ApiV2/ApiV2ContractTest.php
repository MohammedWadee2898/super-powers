<?php

namespace Tests\Feature\ApiV2;

use App\Enums\PermissionKey;
use App\Jobs\SendSubscriptionMessage;
use App\Models\Branch;
use App\Models\CashBox;
use App\Models\MeterBox;
use App\Models\Permission;
use App\Models\ReadingCycle;
use App\Models\ReadingEntrySetting;
use App\Models\Subscription;
use App\Models\SubscriptionTransaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Symfony\Component\Yaml\Yaml;
use Tests\TestCase;

/**
 * The answers of API v2 against its contract (openapi.yaml beside this
 * test: docs/saas/api-v2/openapi.yaml with the corrections listed in the
 * pull request). Every route is described there, and each answer has the
 * types, required fields and enum values its schema gives.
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

    /**
     * Checks an answer against the schema its operation gives its status.
     */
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
