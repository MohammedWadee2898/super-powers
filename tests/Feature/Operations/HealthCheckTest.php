<?php

namespace Tests\Feature\Operations;

use App\Enums\PlatformRole;
use App\Support\Operations\Heartbeat;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\Feature\Platform\WorksOnThePlatform;
use Tests\TestCase;

/**
 * /health tells an uptime monitor whether the platform works (the
 * platform's database, the queue, the scheduler, the nightly backup), and
 * the platform owner sees what needs attention at the top of the panel.
 */
class HealthCheckTest extends TestCase
{
    use RefreshDatabase;
    use WorksOnThePlatform;

    protected function setUp(): void
    {
        parent::setUp();

        // The health check is the platform's own: it runs outside any company.
        $this->leaveTheCompany();
        config(['powercollect.health.token' => 'health-secret']);
    }

    private function allBeating(): void
    {
        Heartbeat::record('scheduler', true);
        Heartbeat::record('backup:run', true);
    }

    public function test_a_working_platform_answers_ok_and_shows_its_checks_only_with_the_token(): void
    {
        $this->allBeating();

        $this->getJson('/health')->assertOk()->assertExactJson(['status' => 'ok']);
        $this->getJson('/health', ['X-Health-Token' => 'wrong'])->assertOk()->assertExactJson(['status' => 'ok']);
        // Only the header: an address with the token would be written to access logs.
        $this->getJson('/health?token=health-secret')->assertOk()->assertExactJson(['status' => 'ok']);
        $this->getJson('/health', ['X-Health-Token' => 'health-secret'])
            ->assertOk()
            ->assertJsonPath('checks.database.status', 'ok')
            ->assertJsonPath('checks.scheduler.status', 'ok')
            ->assertJsonPath('checks.backup.status', 'ok')
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_a_stopped_scheduler_fails_the_check(): void
    {
        $this->allBeating();
        $this->travel(11)->minutes();
        Heartbeat::record('backup:run', true);

        $this->getJson('/health', ['X-Health-Token' => 'health-secret'])->assertStatus(503)
            ->assertJsonPath('status', 'fail')
            ->assertJsonPath('checks.scheduler.status', 'fail');
    }

    public function test_a_failed_or_missed_backup_fails_the_check(): void
    {
        $this->allBeating();
        Heartbeat::record('backup:run', false);
        $this->getJson('/health', ['X-Health-Token' => 'health-secret'])->assertStatus(503)->assertJsonPath('checks.backup.status', 'fail');

        Heartbeat::record('backup:run', true);
        $this->travel(27)->hours();
        Heartbeat::record('scheduler', true);
        $this->getJson('/health', ['X-Health-Token' => 'health-secret'])->assertStatus(503)->assertJsonPath('checks.backup.status', 'fail');
    }

    public function test_a_queue_piling_up_fails_and_failed_jobs_warn(): void
    {
        $this->allBeating();
        config(['queue.default' => 'database', 'powercollect.health.queue_backlog' => 2]);
        $central = DB::connection(config('tenancy.database.central_connection'));
        foreach (range(1, 3) as $index) {
            $central->table('jobs')->insert(['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'available_at' => now()->getTimestamp(), 'created_at' => now()->getTimestamp()]);
        }
        // A job delayed on purpose is not waiting for a worker.
        $central->table('jobs')->insert(['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'available_at' => now()->addHour()->getTimestamp(), 'created_at' => now()->getTimestamp()]);
        $central->table('failed_jobs')->insert(['uuid' => 'a-failed-job', 'connection' => 'database', 'queue' => 'default', 'payload' => '{}', 'exception' => 'x', 'failed_at' => now()]);

        $this->getJson('/health', ['X-Health-Token' => 'health-secret'])->assertStatus(503)
            ->assertJsonPath('checks.queue.status', 'fail')
            ->assertJsonPath('checks.failed_jobs.status', 'warn');

        // Three due and one delayed: within a limit of three.
        config(['powercollect.health.queue_backlog' => 3]);
        $this->getJson('/health', ['X-Health-Token' => 'health-secret'])->assertJsonPath('checks.queue.status', 'ok');
    }

    public function test_the_owner_sees_what_needs_attention_in_the_panel_and_other_roles_do_not(): void
    {
        Heartbeat::record('scheduler', true);
        Heartbeat::record('backup:run', false);

        $this->actingAs($this->admin(), 'platform')->get($this->panel())
            ->assertInertia(fn ($page) => $page->where('systemAlerts.0.tone', 'danger')->where('systemAlerts.0.message', 'فشلت آخر نسخة احتياطية: راجع سجل الخادم.')->etc());

        $this->actingAs($this->admin(PlatformRole::Support), 'platform')->get($this->panel())
            ->assertInertia(fn ($page) => $page->where('systemAlerts', [])->etc());
    }

    public function test_the_scheduler_leaves_a_heartbeat_for_each_duty(): void
    {
        $this->artisan('schedule:test', ['--name' => 'tenants:prune'])->assertSuccessful();

        $this->assertNotNull(Heartbeat::last('tenants:prune'));
        $this->assertNotNull(Heartbeat::last('scheduler'));
    }

    public function test_log_lines_inside_a_company_carry_its_code_and_a_failed_job_is_logged(): void
    {
        tenancy()->initialize($this->makeTestTenant());
        $this->assertSame(self::TENANT, Context::get('tenant'));

        Log::spy();
        $job = \Mockery::mock(Job::class);
        $job->shouldReceive('resolveName')->andReturn('App\\Jobs\\SendSubscriptionMessage');
        $job->shouldReceive('getQueue')->andReturn('default');
        $job->shouldReceive('payload')->andReturn([]);
        Event::dispatch(new JobFailed('database', $job, new RuntimeException('boom')));
        Log::shouldHaveReceived('error')->with('A queued job failed.', ['job' => 'App\\Jobs\\SendSubscriptionMessage', 'connection' => 'database', 'queue' => 'default', 'exception' => RuntimeException::class]);

        tenancy()->end();
        $this->assertFalse(Context::has('tenant'));
    }
}
