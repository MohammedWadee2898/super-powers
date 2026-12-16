<?php

namespace Tests\Feature\Platform;

use App\Enums\PlatformRole;
use App\Enums\TenantStatus;
use App\Models\Plan;
use App\Models\PlatformAuditLog;
use App\Models\Tenant;
use App\Models\TenantPayment;
use App\Support\Platform\CompanyArchive;
use App\Support\Platform\CompanyLifecycle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Mockery\MockInterface;
use RuntimeException;
use Tests\Feature\Tenancy\MakesCompanies;
use Tests\TestCase;

/**
 * A company suspended long enough is archived after a final backup (never
 * deleted by itself); the owner alone deletes an archived one for good,
 * typing its code, after a fresh backup.
 */
class CompanyArchiveTest extends TestCase
{
    use MakesCompanies;
    use RefreshDatabase;
    use WorksOnThePlatform;

    public function test_a_company_suspended_long_enough_is_archived_after_its_final_backup(): void
    {
        config(['platform.archive_after_days' => 60]);
        $this->freezeTime();
        $old = $this->company('old', TenantStatus::Suspended, now()->subDays(60));
        $this->company('recent', TenantStatus::Suspended, now()->subDays(59));
        $this->company('open', TenantStatus::Active);
        $backups = $this->backups();

        $this->artisan('platform:archive-companies')->expectsOutputToContain('1 companies archived.')->assertSuccessful();
        $this->artisan('platform:archive-companies')->expectsOutputToContain('0 companies archived.')->assertSuccessful();

        $this->assertSame(['old'], $backups->companies);
        $this->assertSame(['old' => 'archived', 'open' => 'active', 'recent' => 'suspended', self::TENANT => 'active'], Tenant::query()->orderBy('id')->get()->mapWithKeys(fn (Tenant $tenant): array => [$tenant->id => $tenant->status->value])->all());
        $this->assertFalse(Tenant::query()->find('old')->isActive());
        $this->assertSameJson(['from' => 'suspended', 'to' => 'archived', 'suspended_at' => $old->suspendedAt()->toDateString()], PlatformAuditLog::query()->where('action', 'company.archived')->sole()->details);
        // Its site is closed, its data kept.
        $this->get('http://old.test/login')->assertForbidden();
    }

    public function test_the_final_backup_is_the_company_s_own_backup_run(): void
    {
        $tenant = $this->makeCompany('real');
        $this->leaveTheCompany();

        app(CompanyArchive::class)->backUp($tenant);
        $parts = fn (string $folder): array => collect(Storage::disk('local')->files("tenantreal/{$folder}"))->map(fn (string $path): string => preg_replace(['/\d{8}-\d{6}/', '/\.(sqlite|sql)\.gz$/'], ['STAMP', '.gz'], basename($path)))->sort()->values()->all();
        $made = [$parts('backups'), $parts('archive')];
        $first = Storage::disk('local')->files('tenantreal/backups');

        // A month later the nightly backup prunes its own old copies, never the archive's.
        $this->travel(30)->days();
        $nightlyRun = $tenant->run(fn (): array => [Artisan::call('backup:run', ['--no-upload' => true]), Artisan::output()]);
        $this->assertSame(0, $nightlyRun[0], $nightlyRun[1]);
        $kept = $parts('archive');
        $stillNightly = array_intersect($first, Storage::disk('local')->files('tenantreal/backups'));
        Storage::disk('local')->deleteDirectory('tenantreal');
        Storage::disk('public')->deleteDirectory('tenantreal');

        $all = ['powercollect-STAMP-database.gz', 'powercollect-STAMP-files.tar.gz', 'powercollect-STAMP-public-files.tar.gz'];
        $this->assertSame([$all, $all], $made);
        $this->assertSame($all, $kept);
        $this->assertSame([], $stillNightly);
    }

    public function test_a_cancelled_company_is_archived_too_and_the_owner_archives_one_now(): void
    {
        config(['platform.archive_after_days' => 60]);
        $this->company('ended', TenantStatus::Cancelled, now()->subDays(61));
        $this->company('now', TenantStatus::Suspended, now()->subDay());
        $this->company('open', TenantStatus::Active);
        $backups = $this->backups();

        $this->artisan('platform:archive-companies')->expectsOutputToContain('1 companies archived.')->assertSuccessful();
        $this->assertSame(TenantStatus::Archived, Tenant::query()->find('ended')->status);
        $this->assertSame('cancelled', PlatformAuditLog::query()->where('action', 'company.archived')->sole()->details['from']);

        $this->signInToThePanel(PlatformRole::Finance);
        $this->post($this->panel('/companies/now/archive'))->assertForbidden();
        $owner = $this->signInToThePanel();
        $this->post($this->panel('/companies/open/archive'))->assertSessionHasErrors('status');
        $this->post($this->panel('/companies/now/archive'))->assertSessionHasNoErrors();

        $this->assertSame(['ended', 'now'], $backups->companies);
        $this->assertSame(TenantStatus::Archived, Tenant::query()->find('now')->status);
        $this->assertDatabaseHas('platform_audit_log', ['action' => 'company.archived', 'tenant_id' => 'now', 'platform_admin_id' => $owner->id], config('tenancy.database.central_connection'));
    }

    public function test_companies_closed_before_the_lifecycle_start_their_archive_clock_at_the_deploy(): void
    {
        $this->freezeTime();
        Tenant::query()->create(['id' => 'old', 'name' => 'قديمة', 'status' => TenantStatus::Active]);
        // Suspended long ago, before suspended_at was kept.
        Tenant::query()->whereKey('old')->update(['status' => 'suspended', 'updated_at' => now()->subYear()]);
        $this->company('kept', TenantStatus::Cancelled, now()->subDays(5));

        $this->assertSame(1, CompanyLifecycle::startArchiveClocks());

        $this->assertSame(now()->toDateTimeString(), Tenant::query()->find('old')->suspendedAt()->toDateTimeString());
        $this->assertSame(now()->subDays(5)->toDateString(), Tenant::query()->find('kept')->suspendedAt()->toDateString());
        $this->backups();
        $this->artisan('platform:archive-companies')->expectsOutputToContain('0 companies archived.')->assertSuccessful();
    }

    public function test_a_company_reopened_while_its_delete_backup_runs_is_not_deleted(): void
    {
        $tenant = $this->makeCompany('back', ['status' => TenantStatus::Archived]);
        $database = $tenant->database()->getName();
        // The company is opened during the backup (a status change from before the claim, say).
        $this->partialMock(CompanyArchive::class, fn (MockInterface $mock) => $mock->shouldReceive('backUp')->andReturnUsing(function (Tenant $tenant): void {
            Tenant::query()->find($tenant->id)->forceFill(['status' => TenantStatus::Active])->save();
        }));
        $this->signInToThePanel();

        $this->delete($this->panel('/companies/back'), ['code' => 'back'])->assertSessionHasErrors('code');

        $this->assertSame(TenantStatus::Active, Tenant::query()->find('back')->status);
        $this->assertFalse(Tenant::query()->find('back')->isBeingDeleted());
        $this->assertTrue($tenant->database()->manager()->databaseExists($database));
        $this->assertDatabaseHas('platform_audit_log', ['action' => 'company.delete_failed', 'tenant_id' => 'back'], config('tenancy.database.central_connection'));
    }

    public function test_a_database_that_cannot_be_dropped_stops_the_delete_and_the_owner_can_retry(): void
    {
        $this->company('stuck', TenantStatus::Archived);
        $this->partialMock(CompanyArchive::class, function (MockInterface $mock): void {
            $mock->shouldReceive('backUp')->andReturnNull();
            $mock->shouldReceive('dropDatabase')->once()->andThrow(new RuntimeException('access denied'));
        });
        $this->signInToThePanel();

        $this->delete($this->panel('/companies/stuck'), ['code' => 'stuck'])->assertSessionHasErrors('code');

        $tenant = Tenant::query()->find('stuck');
        $this->assertSame([TenantStatus::Archived, false], [$tenant?->status, $tenant?->isBeingDeleted()]);
        $this->assertSame(['error' => 'access denied'], PlatformAuditLog::query()->where('action', 'company.delete_failed')->sole()->details);
        $this->assertSame(0, PlatformAuditLog::query()->where('action', 'company.deleted')->count());
    }

    public function test_a_delete_removes_the_company_s_files_on_every_disk_even_the_backups_own_but_never_its_backups(): void
    {
        // The backups go to the same disk as the company's files.
        config(['powercollect.backup.disk' => 'local', 'tenancy.filesystem.disks' => ['local', 'public', 'local']]);
        $this->company('gone', TenantStatus::Archived);
        $this->backups();
        $this->signInToThePanel();
        foreach (['tenantgone/forms/a.pdf', 'tenantgone/logo.png', 'tenantgone/backups/b.sql.gz', 'tenantgone/archive/c.sql.gz'] as $path) {
            Storage::disk('local')->put($path, 'x');
        }
        Storage::disk('public')->put('tenantgone/logos/l.png', 'x');

        $this->delete($this->panel('/companies/gone'), ['code' => 'gone'])->assertSessionHasNoErrors();

        $this->assertSame(['tenantgone/archive/c.sql.gz', 'tenantgone/backups/b.sql.gz'], collect(Storage::disk('local')->allFiles('tenantgone'))->sort()->values()->all());
        $this->assertSame([], Storage::disk('public')->allFiles('tenantgone'));
        Storage::disk('local')->deleteDirectory('tenantgone');
    }

    public function test_a_company_opened_while_its_final_backup_runs_is_not_archived(): void
    {
        config(['platform.archive_after_days' => 60]);
        $this->company('paying', TenantStatus::Suspended, now()->subDays(90));
        // The owner records its payment while the backup runs.
        $this->partialMock(CompanyArchive::class, fn (MockInterface $mock) => $mock->shouldReceive('backUp')->andReturnUsing(function (Tenant $tenant): void {
            Tenant::query()->find($tenant->id)->forceFill(['status' => TenantStatus::Active])->save();
        }));

        $this->artisan('platform:archive-companies')->expectsOutputToContain('0 companies archived.')->assertSuccessful();

        $this->assertSame(TenantStatus::Active, Tenant::query()->find('paying')->status);
        $this->assertSame(0, PlatformAuditLog::query()->where('action', 'company.archived')->count());
    }

    public function test_a_company_whose_final_backup_fails_stays_suspended(): void
    {
        $this->company('old', TenantStatus::Suspended, now()->subYear());
        $this->partialMock(CompanyArchive::class, fn (MockInterface $mock) => $mock->shouldReceive('backUp')->andThrow(new RuntimeException('disk full')));

        $this->artisan('platform:archive-companies')->assertFailed();

        $this->assertSame(TenantStatus::Suspended, Tenant::query()->find('old')->status);
        $this->assertSame(0, PlatformAuditLog::query()->where('action', 'company.archived')->count());
    }

    public function test_the_owner_deletes_an_archived_company_for_good_after_a_fresh_backup(): void
    {
        $tenant = $this->makeCompany('gone', ['status' => TenantStatus::Archived]);
        $database = $tenant->database()->getName();
        $payment = TenantPayment::query()->create([
            'tenant_id' => 'gone', 'company_name' => 'شركة gone', 'plan_id' => Plan::factory()->create()->id, 'plan_name' => 'خطة', 'amount' => 10, 'currency' => 'USD',
            'method' => 'wallet', 'paid_on' => today(), 'months' => 1, 'period_starts_on' => today(), 'period_ends_on' => today()->addMonth(), 'previous' => ['status' => 'active', 'plan' => null],
        ]);
        $backups = $this->backups();
        $owner = $this->signInToThePanel();
        // The company's folder of the disk, as seen from outside any company.
        Storage::disk('local')->put('tenantgone/forms/a.pdf', 'form');
        Storage::disk('local')->put('tenantgone/backups/last.sql.gz', 'backup');

        $this->delete($this->panel('/companies/gone'), ['code' => 'GONE'])->assertSessionHasErrors(['code' => 'اكتب رمز الشركة كما هو لتأكيد الحذف.']);
        $this->assertSame([], $backups->companies);

        $this->delete($this->panel('/companies/gone'), ['code' => 'gone'])->assertRedirect($this->panel('?filter=archived'));

        $this->assertSame(['gone'], $backups->companies);
        $this->assertNull(Tenant::query()->find('gone'));
        $this->assertDatabaseMissing('domains', ['tenant_id' => 'gone'], config('tenancy.database.central_connection'));
        if ($this->companiesUseSqlite()) {
            $this->assertFalse(File::exists($database));
        }
        $this->assertFalse(Storage::disk('local')->exists('tenantgone/forms/a.pdf'));
        $this->assertTrue(Storage::disk('local')->exists('tenantgone/backups/last.sql.gz'));
        // Its payments stay, by name, for the revenue.
        $this->assertSame([null, 'شركة gone'], [$payment->fresh()->tenant_id, $payment->fresh()->company_name]);
        $this->assertSameJson(['name' => 'شركة gone', 'database' => $database], PlatformAuditLog::query()->where('action', 'company.deleted')->where('platform_admin_id', $owner->id)->sole()->details);
        Storage::disk('local')->deleteDirectory('tenantgone');
    }

    public function test_nothing_is_deleted_when_the_fresh_backup_fails(): void
    {
        $this->company('gone', TenantStatus::Archived);
        $this->partialMock(CompanyArchive::class, fn (MockInterface $mock) => $mock->shouldReceive('backUp')->andThrow(new RuntimeException('disk full')));
        $this->signInToThePanel();

        $this->delete($this->panel('/companies/gone'), ['code' => 'gone'])->assertSessionHasErrors('code');

        $this->assertNotNull(Tenant::query()->find('gone'));
        $this->assertSame(0, PlatformAuditLog::query()->where('action', 'company.deleted')->count());
    }

    public function test_only_the_owner_deletes_and_only_an_archived_company(): void
    {
        $this->company('open', TenantStatus::Suspended, now()->subYear());
        $this->company('gone', TenantStatus::Archived);
        $backups = $this->backups();

        $this->signInToThePanel(PlatformRole::Finance);
        $this->delete($this->panel('/companies/gone'), ['code' => 'gone'])->assertForbidden();

        $this->signInToThePanel();
        $this->delete($this->panel('/companies/open'), ['code' => 'open'])->assertSessionHasErrors(['code' => 'لا تُحذف إلا شركة مؤرشفة.']);
        $this->delete($this->panel('/companies/'.self::TENANT), ['code' => self::TENANT])->assertSessionHasErrors('code');

        $this->assertSame([], $backups->companies);
        $this->assertSame(3, Tenant::query()->count());
    }

    public function test_the_panel_lists_archived_companies_and_brings_one_back(): void
    {
        $this->company('gone', TenantStatus::Archived);
        $this->company('open', TenantStatus::Active);
        $this->signInToThePanel();

        $this->get($this->panel('?filter=archived'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('filter', 'archived')->has('companies', 1)->where('companies.0.id', 'gone')->where('overview.counts.archived', 1));
        // Archived is the scheduler's alone, never chosen by hand.
        $this->put($this->panel('/companies/open/status'), ['status' => 'archived'])->assertSessionHasErrors('status');

        $this->put($this->panel('/companies/gone/status'), ['status' => 'active'])->assertSessionHasNoErrors();

        $this->assertTrue(Tenant::query()->find('gone')->isActive());
    }

    /**
     * The backups taken, by company code, without running backup:run.
     */
    private function backups(): object
    {
        $taken = new class
        {
            /** @var list<string> */
            public array $companies = [];
        };
        $this->partialMock(CompanyArchive::class, fn (MockInterface $mock) => $mock->shouldReceive('backUp')->andReturnUsing(function (Tenant $tenant) use ($taken): void {
            $taken->companies[] = $tenant->id;
        }));

        return $taken;
    }

    private function company(string $id, TenantStatus $status, mixed $suspendedAt = null): Tenant
    {
        $tenant = Tenant::query()->create(['id' => $id, 'name' => "شركة {$id}", 'status' => $status]);
        $tenant->createDomain("{$id}.test");

        if ($suspendedAt !== null) {
            $tenant->forceFill(['suspended_at' => $suspendedAt->toIso8601String()])->save();
        }

        return $tenant;
    }
}
