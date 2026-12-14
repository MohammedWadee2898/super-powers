<?php

namespace Tests\Feature\Tenancy;

use App\Enums\MessageStatus;
use App\Enums\TenantStatus;
use App\Jobs\SendSubscriptionMessage;
use App\Models\MobileAccessToken;
use App\Models\SubscriptionMessage;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Branding\Brand;
use App\Support\Messaging\SmsGateway;
use ArrayObject;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Stancl\Tenancy\Events\TenancyInitialized;
use Tests\TestCase;

/**
 * Two companies on one platform see nothing of each other: not through
 * their pages, the mobile API, the cache, sessions, files and identity,
 * queued jobs or the scheduled commands. Part of every run.
 */
class TenantIsolationTest extends TestCase
{
    use MakesCompanies;
    use RefreshDatabase;

    private Tenant $alpha;

    private Tenant $beta;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    protected function setUp(): void
    {
        parent::setUp();

        $this->alpha = $this->makeCompany('alpha');
        $this->beta = $this->makeCompany('beta');
    }

    public function test_a_session_opened_in_one_company_does_not_sign_in_to_another(): void
    {
        config(['session.driver' => 'database']);
        $this->alpha->run(fn () => User::factory()->superAdmin()->create(['name' => 'سارة', 'username' => 'sara', 'password' => 'secret-pass']));
        $this->beta->run(fn () => User::factory()->superAdmin()->create(['name' => 'خالد', 'username' => 'sara', 'password' => 'other-pass']));

        $login = $this->post('http://alpha.test/login', ['username' => 'sara', 'password' => 'secret-pass'])->assertRedirect();
        $session = $login->getCookie(config('session.cookie'))->getValue();

        $this->withCookie(config('session.cookie'), $session)->get('http://alpha.test/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('auth.user.name', 'سارة')->etc());
        $this->withCookie(config('session.cookie'), $session)->get('http://beta.test/dashboard')->assertRedirect('/login');

        // A company's password opens only that company.
        $this->from('http://beta.test/login')->post('http://beta.test/login', ['username' => 'sara', 'password' => 'secret-pass'])->assertRedirect('http://beta.test/login');
    }

    public function test_a_session_carried_to_another_company_on_a_shared_store_is_refused(): void
    {
        config(['session.driver' => 'file', 'session.files' => $files = sys_get_temp_dir().'/powercollect-sessions-'.uniqid()]);
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($files));
        File::ensureDirectoryExists($files);
        $this->alpha->run(fn () => User::factory()->superAdmin()->create(['username' => 'sara', 'password' => 'secret-pass']));

        $session = $this->post('http://alpha.test/login', ['username' => 'sara', 'password' => 'secret-pass'])->getCookie(config('session.cookie'))->getValue();

        $this->withCookie(config('session.cookie'), $session)->get('http://beta.test/dashboard')->assertForbidden();
    }

    public function test_a_mobile_token_works_only_in_its_company(): void
    {
        $token = $this->alpha->run(fn (): string => MobileAccessToken::issue(User::factory()->create(['name' => 'جامع ألفا'])));
        $this->beta->run(fn () => User::factory()->create());

        $this->withToken($token)->getJson('http://alpha.test/api/mobile/v1/me')->assertOk()->assertJsonPath('user.name', 'جامع ألفا');
        $this->withToken($token)->getJson('http://beta.test/api/mobile/v1/me')->assertUnauthorized();
    }

    public function test_the_cache_is_kept_per_company(): void
    {
        // On one shared store (here the platform's database) the companies' keys still do not meet.
        config(['cache.default' => 'database', 'cache.stores.database.connection' => config('tenancy.database.central_connection')]);

        $this->alpha->run(fn () => Cache::put('report', 'alpha figures'));
        $this->beta->run(fn () => Cache::put('report', 'beta figures'));

        $this->assertSame('alpha figures', $this->alpha->run(fn () => Cache::get('report')));
        $this->assertSame('beta figures', $this->beta->run(fn () => Cache::get('report')));
        $this->assertNull(Cache::get('report'));

        // A file store has no prefix: each company keeps its own folder.
        tenancy()->end();
        config(['cache.stores.file.path' => $folder = sys_get_temp_dir().'/powercollect-cache-'.uniqid(), 'cache.stores.file.lock_path' => "{$folder}/locks"]);
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($folder));
        $this->alpha->run(fn () => Cache::store('file')->put('report', 'alpha figures'));

        $this->assertNull($this->beta->run(fn () => Cache::store('file')->get('report')));
        $this->assertSame('alpha figures', $this->alpha->run(fn () => Cache::store('file')->get('report')));
        $this->assertDirectoryExists("{$folder}/tenantalpha");

        // Its locks too: one company holding a lock does not hold the other's.
        $this->assertTrue($this->alpha->run(fn (): bool => Cache::store('file')->lock('closings', 60)->get()));
        $this->assertTrue($this->beta->run(fn (): bool => Cache::store('file')->lock('closings', 60)->get()));
    }

    public function test_rate_limits_keep_their_names_and_count_per_company(): void
    {
        config(['cache.default' => 'database', 'cache.stores.database.connection' => config('tenancy.database.central_connection')]);
        RateLimiter::for('exports', fn (): Limit => Limit::perMinute(5));

        $this->alpha->run(fn () => RateLimiter::hit('login:sara'));

        $this->assertNotNull($this->beta->run(fn () => RateLimiter::limiter('exports')));
        $this->assertSame(0, $this->beta->run(fn (): int => RateLimiter::attempts('login:sara')));
        $this->assertSame(1, $this->alpha->run(fn (): int => RateLimiter::attempts('login:sara')));
    }

    public function test_private_files_are_not_served_by_address(): void
    {
        $this->useTemporaryDisks();
        $this->alpha->run(fn () => Storage::disk('local')->put('documents/contract.pdf', 'alpha contract'));

        $this->get('http://alpha.test/storage/documents/contract.pdf')->assertNotFound();
        $this->get('http://alpha.test/storage/tenantalpha/documents/contract.pdf')->assertNotFound();
    }

    public function test_files_and_identity_are_kept_per_company(): void
    {
        $root = $this->useTemporaryDisks();

        $this->alpha->run(fn () => app(Brand::class)->import(['version' => Brand::VERSION, 'company' => ['name' => 'ألفا للطاقة'], 'logos' => ['main' => 'data:image/png;base64,'.self::PNG]]));
        $this->beta->run(fn () => Storage::disk('local')->put('documents/contract.pdf', 'beta contract'));

        $alphaBrand = $this->getJson('http://alpha.test/api/mobile/v1/brand')->assertOk();
        $this->assertSame('ألفا للطاقة', $alphaBrand->json('company.name'));
        $this->assertStringStartsWith('http://alpha.test/storage/tenantalpha/brand/main-', $alphaBrand->json('logos.main'));
        $this->assertFileExists($root.'/public/tenantalpha/'.substr($alphaBrand->json('logos.main'), strlen('http://alpha.test/storage/tenantalpha/')));

        $this->assertNotSame('ألفا للطاقة', $this->getJson('http://beta.test/api/mobile/v1/brand')->json('company.name'));
        $this->assertFalse($this->alpha->run(fn () => Storage::disk('local')->exists('documents/contract.pdf')));
        $this->assertSame('beta contract', $this->beta->run(fn () => Storage::disk('local')->get('documents/contract.pdf')));
        $this->assertSame([], $this->beta->run(fn () => Storage::disk('public')->allFiles()));
    }

    public function test_an_identity_command_works_on_the_company_it_is_run_for_and_never_outside_one(): void
    {
        $root = $this->useTemporaryDisks();
        $file = "{$root}/identity.json";
        File::ensureDirectoryExists($root);
        File::put($file, json_encode(['version' => Brand::VERSION, 'company' => ['name' => 'بيتا للطاقة'], 'logos' => ['main' => '/images/logo-ma.svg']]));

        $this->artisan('brand:import', ['file' => $file])->expectsOutputToContain('tenants:run brand:import')->assertFailed();
        $this->assertDirectoryDoesNotExist("{$root}/local/brand");

        $this->artisan('tenants:run', ['commandname' => 'brand:import', '--tenants' => ['beta'], '--argument' => ["file={$file}"]])->assertSuccessful();
        $this->assertSame('بيتا للطاقة', $this->beta->run(fn () => app(Brand::class)->profile()['company']['name']));
        $this->assertNotSame('بيتا للطاقة', $this->alpha->run(fn () => app(Brand::class)->profile()['company']['name']));
    }

    public function test_a_queued_job_runs_in_the_company_that_queued_it(): void
    {
        config(['queue.default' => 'database']);
        $alphaMessage = $this->alpha->run(fn () => SubscriptionMessage::factory()->create(['phone' => '0599111111']));
        $this->beta->run(fn () => SubscriptionMessage::factory()->create(['phone' => '0599222222']));
        $this->alpha->run(function () use ($alphaMessage): void {
            SendSubscriptionMessage::dispatch($alphaMessage);
        });
        tenancy()->end();

        $this->assertSame('alpha', json_decode(DB::connection(config('tenancy.database.central_connection'))->table('jobs')->value('payload'), true)['tenant_id']);

        $sent = new ArrayObject;
        $this->app->instance(SmsGateway::class, new class($sent) implements SmsGateway
        {
            public function __construct(private ArrayObject $sent) {}

            public function send(string $phone, string $body): void
            {
                $this->sent[] = [tenant('id'), $phone];
            }

            public function deliversMessages(): bool
            {
                return true;
            }
        });
        Artisan::call('queue:work', ['--once' => true, '--stop-when-empty' => true]);

        $this->assertSame([['alpha', '0599111111']], $sent->getArrayCopy());
    }

    public function test_a_queued_job_of_a_suspended_company_is_not_run_and_is_kept_with_the_failed_jobs(): void
    {
        config(['queue.default' => 'database']);
        $message = $this->alpha->run(fn () => SubscriptionMessage::factory()->create(['phone' => '0599111111']));
        $this->alpha->run(function () use ($message): void {
            SendSubscriptionMessage::dispatch($message);
        });
        $this->alpha->forceFill(['status' => TenantStatus::Suspended])->save();
        tenancy()->end();
        $gateway = $this->mock(SmsGateway::class);
        $gateway->shouldNotReceive('send');

        Artisan::call('queue:work', ['--once' => true, '--stop-when-empty' => true]);

        $central = DB::connection(config('tenancy.database.central_connection'));
        $this->assertSame(0, $central->table('jobs')->count());
        $this->assertStringContainsString('The company alpha is suspended', $central->table('failed_jobs')->sole()->exception);
        $this->assertSame(MessageStatus::Failed, $this->alpha->run(fn (): MessageStatus => $message->fresh()->status));
    }

    public function test_scheduled_commands_run_in_every_active_company_and_one_failure_spares_the_others(): void
    {
        $this->makeCompany('broken', ['tenancy_db_name' => $missing = $this->companyDatabaseName('missing')]);
        // On SQLite, entering it leaves an empty file behind.
        $this->beforeApplicationDestroyed(fn () => File::delete($missing));
        $this->makeCompany('resting', ['status' => 'suspended']);
        $entered = [];
        Event::listen(TenancyInitialized::class, function (TenancyInitialized $event) use (&$entered): void {
            $entered[] = $event->tenancy->tenant->getTenantKey();
        });
        tenancy()->end();
        $entered = [];

        $this->artisan('readings:prepare-distributions')->expectsOutputToContain('Failed for: broken')->assertFailed();

        $this->assertSame(['alpha', 'beta', 'broken', 'test'], $entered);
    }

    public function test_a_company_whose_scheduled_run_fails_is_alerted_alone(): void
    {
        $this->alpha->run(fn () => Schema::drop('closing_settings'));
        tenancy()->end();

        $this->artisan('closings:process')->expectsOutputToContain('Failed for: alpha')->assertFailed();

        $alerts = fn (): array => DB::table('notifications')->pluck('data')->map(fn (string $data): string => json_decode($data, true)['action'])->all();
        $this->assertSame(['closings-failed'], $this->alpha->run($alerts));
        $this->assertSame([], $this->beta->run($alerts));
    }

    public function test_each_company_is_backed_up_from_its_own_database_into_its_own_folder(): void
    {
        $root = $this->useTemporaryDisks();
        $this->alpha->run(fn () => User::factory()->create(['username' => 'only-in-alpha']));
        $dumped = $this->companiesUseSqlite() ? null : $this->fakeMysqldump();

        $this->assertSame(0, $this->alpha->run(fn () => Artisan::call('backup:run', ['--no-upload' => true])));
        $this->assertSame(0, $this->beta->run(fn () => Artisan::call('backup:run', ['--no-upload' => true])));

        $extension = $this->companiesUseSqlite() ? 'sqlite.gz' : 'sql.gz';
        $alphaDump = File::glob("{$root}/local/tenantalpha/backups/*-database.{$extension}");
        $betaDump = File::glob("{$root}/local/tenantbeta/backups/*-database.{$extension}");
        $this->assertCount(1, $alphaDump);
        $this->assertCount(1, $betaDump);

        if ($dumped !== null) {
            $this->assertSame([$this->alpha->database()->getName(), $this->beta->database()->getName()], $dumped->getArrayCopy());

            return;
        }

        $this->assertSame(1, $this->countUsersNamed($alphaDump[0], 'only-in-alpha'));
        $this->assertSame(0, $this->countUsersNamed($betaDump[0], 'only-in-alpha'));
    }

    /**
     * mysqldump answers with a small dump; the databases it was asked for are kept, in order.
     */
    private function fakeMysqldump(): ArrayObject
    {
        $dumped = new ArrayObject;
        Process::fake(function (PendingProcess $process) use ($dumped) {
            $resultFile = collect($process->command)->first(fn (string $argument): bool => str_starts_with($argument, '--result-file='));
            file_put_contents(substr($resultFile, strlen('--result-file=')), "-- MySQL dump\n-- Dump completed\n");
            $dumped[] = end($process->command);

            return Process::result();
        });

        return $dumped;
    }

    /**
     * The local and public disks in a fresh temporary directory, entered outside any company.
     */
    private function useTemporaryDisks(): string
    {
        $root = sys_get_temp_dir().'/powercollect-disks-'.uniqid();
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($root));
        tenancy()->end();
        config(['filesystems.disks.local.root' => $root.'/local', 'filesystems.disks.public.root' => $root.'/public']);
        Storage::forgetDisk(['local', 'public']);

        return $root;
    }

    private function countUsersNamed(string $gzippedSnapshot, string $username): int
    {
        $snapshot = substr($gzippedSnapshot, 0, -3);
        File::put($snapshot, gzdecode(File::get($gzippedSnapshot)));
        config(['database.connections.snapshot' => ['driver' => 'sqlite', 'database' => $snapshot]]);

        try {
            return DB::connection('snapshot')->table('users')->where('username', $username)->count();
        } finally {
            DB::purge('snapshot');
        }
    }
}
