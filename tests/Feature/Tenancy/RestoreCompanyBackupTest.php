<?php

namespace Tests\Feature\Tenancy;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

/**
 * One company is put back as its backup left it, database and files,
 * while another company and later work elsewhere stay as they are.
 */
class RestoreCompanyBackupTest extends TestCase
{
    use MakesCompanies;
    use RefreshDatabase;

    private Tenant $alpha;

    private Tenant $beta;

    private string $disks;

    protected function setUp(): void
    {
        parent::setUp();

        $this->alpha = $this->makeCompany('alpha');
        $this->beta = $this->makeCompany('beta');

        $this->disks = sys_get_temp_dir().'/powercollect-restore-disks-'.uniqid();
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($this->disks));
        tenancy()->end();
        config([
            'filesystems.disks.local.root' => $this->disks.'/local',
            'filesystems.disks.public.root' => $this->disks.'/public',
            'filesystems.disks.offsite' => ['driver' => 'local', 'root' => $this->disks.'/offsite'],
            'tenancy.filesystem.disks' => ['local', 'public', 'offsite'],
        ]);
        Storage::forgetDisk(['local', 'public', 'offsite']);
        $this->travelTo('2026-10-07 02:30:00');
    }

    /** Both companies as the backup saw them, then changed after it. */
    private function backUpThenChange(): void
    {
        $this->alpha->run(function (): void {
            User::factory()->create(['username' => 'before-backup']);
            Storage::disk('local')->put('cash-transfers/proof.jpg', 'proof-v1');
            Storage::disk('public')->put('brand/logo.png', 'logo-v1');
        });
        $this->beta->run(fn () => Storage::disk('local')->put('cash-transfers/beta.jpg', 'beta-v1'));

        foreach ([$this->alpha, $this->beta] as $company) {
            $this->assertSame(0, $company->run(fn (): int => Artisan::call('backup:run')));
        }

        $this->travelTo('2026-10-08 10:00:00');
        $this->alpha->run(function (): void {
            User::query()->where('username', 'before-backup')->delete();
            User::factory()->create(['username' => 'after-backup']);
            Storage::disk('local')->put('cash-transfers/proof.jpg', 'proof-v2');
            Storage::disk('local')->put('cash-transfers/later.jpg', 'later');
        });
        $this->beta->run(function (): void {
            User::factory()->create(['username' => 'beta-after-backup']);
            Storage::disk('local')->put('cash-transfers/beta.jpg', 'beta-v2');
        });
        tenancy()->end();
    }

    public function test_one_company_is_restored_and_the_other_is_left_as_it_is(): void
    {
        $this->backUpThenChange();

        $this->artisan('backup:restore', ['company' => 'alpha', '--force' => true])->assertSuccessful();

        $this->alpha->run(function (): void {
            $this->assertTrue(User::query()->where('username', 'before-backup')->exists());
            $this->assertFalse(User::query()->where('username', 'after-backup')->exists());
            $this->assertSame('proof-v1', Storage::disk('local')->get('cash-transfers/proof.jpg'));
            Storage::disk('local')->assertMissing('cash-transfers/later.jpg');
            $this->assertSame('logo-v1', Storage::disk('public')->get('brand/logo.png'));
            // The company as it was before the restore is kept, beside the backup restored.
            $this->assertCount(2, preg_grep('/-database\./', Storage::disk('local')->files('backups')));
        });
        $this->beta->run(function (): void {
            $this->assertTrue(User::query()->where('username', 'beta-after-backup')->exists());
            $this->assertSame('beta-v2', Storage::disk('local')->get('cash-transfers/beta.jpg'));
        });
    }

    public function test_a_company_whose_database_is_gone_is_restored_into_a_new_one_and_keeps_its_archive_folder(): void
    {
        $this->backUpThenChange();
        $this->alpha->run(fn () => Storage::disk('local')->put('archive/powercollect-20260901-030000-database.sql.gz', 'final'));
        tenancy()->end();
        $this->assertTrue($this->alpha->database()->manager()->deleteDatabase($this->alpha));

        $this->artisan('backup:restore', ['company' => 'alpha', '--only' => 'files', '--force' => true])
            ->expectsOutputToContain('does not exist')
            ->assertFailed();
        $this->artisan('backup:restore', ['company' => 'alpha', '--force' => true])
            ->expectsOutputToContain('only its files are backed up')
            ->assertSuccessful();

        $this->assertTrue($this->alpha->database()->manager()->databaseExists($this->alpha->database()->getName()));
        $this->alpha->run(function (): void {
            $this->assertTrue(User::query()->where('username', 'before-backup')->exists());
            $this->assertSame('proof-v1', Storage::disk('local')->get('cash-transfers/proof.jpg'));
            $this->assertSame('final', Storage::disk('local')->get('archive/powercollect-20260901-030000-database.sql.gz'));
            $this->assertCount(1, preg_grep('/-database\./', Storage::disk('local')->files('backups')));
            Storage::disk('local')->assertMissing('cash-transfers/later.jpg');
        });

        // The files there were before the restore (a proof uploaded after the backup) are kept in a safety backup of the files alone.
        $this->artisan('backup:restore', ['company' => 'alpha', '--list' => true])
            ->expectsOutputToContain('safety (before restoring 20261007-023000)')
            ->assertSuccessful();
        $this->artisan('backup:restore', ['company' => 'alpha', '--stamp' => '20261008-100000', '--only' => 'files', '--without-safety-backup' => true, '--force' => true])
            ->assertSuccessful();
        $this->alpha->run(fn () => $this->assertSame('later', Storage::disk('local')->get('cash-transfers/later.jpg')));
    }

    public function test_the_files_alone_can_be_restored(): void
    {
        $this->backUpThenChange();

        $this->artisan('backup:restore', ['company' => 'alpha', '--only' => 'files', '--force' => true])->assertSuccessful();

        $this->alpha->run(function (): void {
            $this->assertTrue(User::query()->where('username', 'after-backup')->exists());
            $this->assertSame('proof-v1', Storage::disk('local')->get('cash-transfers/proof.jpg'));
        });
    }

    public function test_a_backup_kept_only_off_the_server_is_fetched_and_restored(): void
    {
        config(['powercollect.backup.disk' => 'offsite']);
        $this->backUpThenChange();
        // The server's own copies are gone, as after a new deployment.
        $this->alpha->run(fn () => Storage::disk('local')->deleteDirectory('backups'));
        tenancy()->end();

        $this->artisan('backup:restore', ['company' => 'alpha', '--force' => true])->assertSuccessful();

        $this->alpha->run(fn () => $this->assertTrue(User::query()->where('username', 'before-backup')->exists()));
    }

    public function test_an_unreachable_off_server_disk_does_not_stop_a_restore_from_this_server(): void
    {
        $this->backUpThenChange();
        $offsite = \Mockery::mock(FilesystemAdapter::class);
        $offsite->shouldReceive('files')->andThrow(new RuntimeException('Access denied'));
        Storage::set('offsite', $offsite);
        config(['powercollect.backup.disk' => 'offsite', 'tenancy.filesystem.disks' => ['local', 'public']]);

        $this->artisan('backup:restore', ['company' => 'alpha', '--force' => true])
            ->expectsOutputToContain('could not be listed')
            ->assertSuccessful();

        $this->alpha->run(fn () => $this->assertTrue(User::query()->where('username', 'before-backup')->exists()));
    }

    public function test_while_restoring_the_company_is_closed_for_maintenance_and_its_jobs_and_schedule_wait(): void
    {
        $this->alpha->forceFill(['restoring' => true])->save();

        $this->get('http://alpha.test/login')->assertStatus(503)->assertHeader('Retry-After', '120');
        $this->getJson('http://alpha.test/api/v2/brand', ['X-App-Build' => '100', 'X-App-Platform' => 'android'])
            ->assertStatus(503)->assertJsonPath('code', 'tenant_maintenance');
        $this->get('http://beta.test/login')->assertOk();

        tenancy()->end();
        $this->artisan('tenants:prune')->expectsOutputToContain('alpha: being restored, passed by')->assertSuccessful();

        $job = \Mockery::mock(Job::class);
        $job->shouldReceive('payload')->andReturn(['tenant_id' => 'alpha']);
        $job->shouldReceive('release')->once()->with(120);
        $job->shouldReceive('delete')->once();
        $this->alpha->run(fn () => Event::dispatch(new JobProcessing('database', $job)));
    }

    public function test_the_safety_backup_is_labelled_never_taken_as_the_latest_and_the_company_reopens(): void
    {
        $this->backUpThenChange();

        $this->artisan('backup:restore', ['company' => 'alpha', '--force' => true])->assertSuccessful();
        $this->assertFalse($this->alpha->fresh()->isRestoring());

        $this->artisan('backup:restore', ['company' => 'alpha', '--list' => true])
            ->expectsOutputToContain('safety (before restoring 20261007-023000)')
            ->assertSuccessful();
        $this->travel(1)->minutes();
        $this->artisan('backup:restore', ['company' => 'alpha', '--force' => true])
            ->expectsOutputToContain('back as it was at 20261007-023000')
            ->assertSuccessful();
    }

    public function test_a_failed_restore_names_the_safety_backup_that_undoes_it_and_reopens_the_company(): void
    {
        $this->backUpThenChange();
        $this->alpha->run(fn () => Storage::disk('local')->put('backups/powercollect-20261008-090000-database.sqlite.gz', gzencode('not a database')));
        tenancy()->end();

        $this->artisan('backup:restore', ['company' => 'alpha', '--stamp' => '20261008-090000', '--only' => 'database', '--force' => true])
            ->expectsOutputToContain('--stamp=20261008-100000 --without-safety-backup')
            ->assertFailed();

        $this->assertFalse($this->alpha->fresh()->isRestoring());
        $this->alpha->run(fn () => $this->assertTrue(User::query()->where('username', 'after-backup')->exists()));
    }

    public function test_without_a_safety_backup_the_question_says_there_is_no_way_back(): void
    {
        $this->backUpThenChange();

        $this->artisan('backup:restore', ['company' => 'alpha', '--without-safety-backup' => true])
            ->expectsConfirmation('Replace the database and files of alpha (شركة alpha) with the backup 20261007-023000? No safety backup will be taken: what is there now cannot be brought back.', 'no')
            ->assertFailed();
    }

    public function test_nothing_changes_without_confirmation_or_a_backup_that_exists(): void
    {
        $this->backUpThenChange();

        $this->artisan('backup:restore', ['company' => 'alpha'])
            ->expectsConfirmation('Replace the database and files of alpha (شركة alpha) with the backup 20261007-023000?', 'no')
            ->assertFailed();
        $this->artisan('backup:restore', ['company' => 'alpha', '--stamp' => '20200101-000000', '--force' => true])
            ->expectsOutputToContain('no backup 20200101-000000')
            ->assertFailed();
        $this->artisan('backup:restore', ['company' => 'nobody', '--force' => true])->assertFailed();

        $this->alpha->run(fn () => $this->assertTrue(User::query()->where('username', 'after-backup')->exists()));
    }
}
