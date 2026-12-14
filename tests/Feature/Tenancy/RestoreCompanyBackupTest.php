<?php

namespace Tests\Feature\Tenancy;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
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
