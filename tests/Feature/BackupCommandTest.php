<?php

namespace Tests\Feature;

use App\Enums\TenantStatus;
use App\Models\Subscription;
use App\Models\SubscriptionTransaction;
use App\Models\Tenant;
use App\Support\Ledger\Money;
use App\Support\Operations\Heartbeat;
use ArrayObject;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use League\Flysystem\DecoratedAdapter;
use League\Flysystem\Filesystem;
use League\Flysystem\Local\LocalFilesystemAdapter;
use PDO;
use PharData;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Tests\TestCase;

class BackupCommandTest extends TestCase
{
    use RefreshDatabase;

    /** VACUUM (the SQLite snapshot) cannot run inside the transaction RefreshDatabase would wrap a test in. */
    public function beginDatabaseTransaction(): void {}

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');
        $this->travelTo('2026-10-07 02:30:00');
    }

    /** Run the command with another database as the default connection, restoring it after. */
    private function backUpWith(string $connection, array $settings = [], string $expect = 'success'): void
    {
        config(['database.default' => $connection, ...collect($settings)->mapWithKeys(fn ($value, $key): array => ["database.connections.{$connection}.{$key}" => $value])->all()]);

        try {
            // The assertions only record what to expect; the command runs on execute(), while the connection is still switched.
            $command = $this->artisan('backup:run');
            ($expect === 'success' ? $command->assertSuccessful() : $command->assertFailed())->execute();
        } finally {
            config(['database.default' => 'sqlite']);
        }
    }

    /** Restore a backed-up archive into a new directory, as a person would, and return it. */
    private function restoreFiles(string $archive): string
    {
        $tar = sys_get_temp_dir().'/restore-'.uniqid().'.tar';
        file_put_contents($tar, gzdecode(file_get_contents(Storage::disk('local')->path($archive))));
        $target = sys_get_temp_dir().'/restored-'.uniqid();
        (new PharData($tar))->extractTo($target, null, true);
        File::delete($tar);

        return $target;
    }

    /** The database backup's name: an SQLite snapshot, or a mysqldump on MySQL. */
    private function databaseBackup(string $stamp = '20261007-023000'): string
    {
        return "powercollect-{$stamp}-database.".(DB::connection()->getDriverName() === 'sqlite' ? 'sqlite' : 'sql').'.gz';
    }

    /** @return array<int, string> the backup files on the local disk, absolute paths */
    private function backups(): array
    {
        return array_map(fn (string $path): string => Storage::disk('local')->path($path), Storage::disk('local')->files('backups'));
    }

    public function test_a_backup_holds_the_database_and_the_files_and_can_be_restored(): void
    {
        // No rows are added: the test has no transaction to roll back, so it only reads what the migrations left.
        $migrations = DB::table('migrations')->count();
        $voucherCounter = DB::table('payment_voucher_sequences')->value('last_number');
        Storage::disk('local')->put('cash-transfers/proof.jpg', 'proof-image-bytes');

        $this->artisan('backup:run')->assertSuccessful();

        $names = array_map('basename', $this->backups());
        sort($names);
        $this->assertSame([$this->databaseBackup(), 'powercollect-20261007-023000-files.tar.gz', 'powercollect-20261007-023000-public-files.tar.gz'], $names);

        // The restore test: open the database copy as a database (or read the dump) and the archive as files.
        $database = gzdecode(file_get_contents(Storage::disk('local')->path('backups/'.$this->databaseBackup())));
        $this->assertGreaterThan(0, $migrations);
        if (DB::connection()->getDriverName() === 'sqlite') {
            $copy = tempnam(sys_get_temp_dir(), 'restore-');
            file_put_contents($copy, $database);
            $restored = new PDO('sqlite:'.$copy);
            $this->assertSame($migrations, (int) $restored->query('select count(*) from migrations')->fetchColumn());
            $this->assertSame($voucherCounter, (int) $restored->query('select last_number from payment_voucher_sequences')->fetchColumn());
            File::delete($copy);
        } else {
            $this->assertStringContainsString('CREATE TABLE `migrations`', $database);
            $this->assertMatchesRegularExpression('/INSERT INTO `payment_voucher_sequences` VALUES \\(1,'.$voucherCounter.'[,)]/', $database);
        }

        $target = $this->restoreFiles('backups/powercollect-20261007-023000-files.tar.gz');
        $this->assertSame('proof-image-bytes', file_get_contents($target.'/cash-transfers/proof.jpg'));
        $this->assertDirectoryDoesNotExist($target.'/backups', 'earlier backups are not backed up again');
        File::deleteDirectory($target);
    }

    public function test_a_restored_backup_keeps_every_account_line_and_balance(): void
    {
        $owing = Subscription::factory()->create();
        $inCredit = Subscription::factory()->create();
        SubscriptionTransaction::factory()->for($owing)->create(['amount' => '120.50']);
        SubscriptionTransaction::factory()->for($owing)->create(['type' => SubscriptionTransaction::TYPE_PAYMENT, 'source_key' => 'payment:1', 'amount' => '-70.25']);
        SubscriptionTransaction::factory()->for($inCredit)->create(['type' => SubscriptionTransaction::TYPE_PAYMENT, 'source_key' => 'payment:2', 'amount' => '-15.00']);
        $restoredDatabase = null;

        try {
            $this->artisan('backup:run')->assertSuccessful();
            $database = gzdecode(file_get_contents(Storage::disk('local')->path('backups/'.$this->databaseBackup())));

            if (DB::connection()->getDriverName() === 'sqlite') {
                $copy = tempnam(sys_get_temp_dir(), 'restore-');
                file_put_contents($copy, $database);
                $restored = new PDO('sqlite:'.$copy);
            } else {
                // Restored as a person would: the dump fed to the mysql client, into a database of its own.
                $settings = DB::connection()->getConfig();
                $restoredDatabase = 'restore_'.Str::lower(Str::random(8));
                DB::statement("create database `{$restoredDatabase}`");
                Process::input($database)->env(['MYSQL_PWD' => (string) $settings['password']])
                    ->run(['mysql', '-h', $settings['host'], '-P', (string) $settings['port'], '-u', $settings['username'], $restoredDatabase])
                    ->throw();
                $restored = new PDO("mysql:host={$settings['host']};port={$settings['port']};dbname={$restoredDatabase}", $settings['username'], $settings['password']);
            }

            foreach (['subscriptions', 'subscription_transactions', 'users', 'branches'] as $table) {
                $this->assertSame(DB::table($table)->count(), (int) $restored->query("select count(*) from {$table}")->fetchColumn(), $table);
            }
            foreach ([$owing, $inCredit] as $subscription) {
                $lines = $restored->prepare('select amount from subscription_transactions where subscription_id = ?');
                $lines->execute([$subscription->id]);
                $this->assertSame($subscription->balance(), Money::sum($lines->fetchAll(PDO::FETCH_COLUMN)));
            }
            $this->assertSame('50.25', $owing->balance());
            $this->assertSame('-15.00', $inCredit->balance());
        } finally {
            $restored = null;
            if (isset($copy)) {
                File::delete($copy);
            }
            if ($restoredDatabase !== null) {
                DB::statement("drop database if exists `{$restoredDatabase}`");
            }
            // No transaction rolls these rows back; on MySQL the next test must migrate afresh (SQLite in memory always does).
            RefreshDatabaseState::$migrated = false;
        }
    }

    public function test_a_second_backup_does_not_include_the_first_nor_the_final_backups_of_an_archive(): void
    {
        Storage::disk('local')->put('cash-transfers/proof.jpg', 'x');
        Storage::disk('local')->put('archive/powercollect-20260901-030000-database.sqlite.gz', 'final');
        $this->artisan('backup:run')->assertSuccessful();
        $this->travelTo('2026-10-08 02:30:00');
        $this->artisan('backup:run')->assertSuccessful();

        $target = $this->restoreFiles('backups/powercollect-20261008-023000-files.tar.gz');
        $this->assertFileExists($target.'/cash-transfers/proof.jpg');
        $this->assertDirectoryDoesNotExist($target.'/backups');
        $this->assertDirectoryDoesNotExist($target.'/archive');
        File::deleteDirectory($target);
        $this->assertCount(6, $this->backups());
    }

    public function test_a_public_backup_disk_is_refused_but_the_local_copy_kept_and_a_manual_run_clears_a_failed_backup(): void
    {
        // A run of the whole platform, as the scheduler starts it (the test's company is passed by:
        // its database in memory sits in the test's transaction), on disks of the test's own.
        tenancy()->end();
        // This class's tests share the platform's database without a transaction: the company is reopened after.
        Tenant::query()->update(['status' => TenantStatus::Suspended]);
        $this->beforeApplicationDestroyed(fn () => Tenant::query()->update(['status' => TenantStatus::Active]));
        $disks = sys_get_temp_dir().'/powercollect-backup-disks-'.uniqid();
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($disks));
        config(['filesystems.disks.local.root' => "{$disks}/local", 'filesystems.disks.public.root' => "{$disks}/public", 'powercollect.backup.disk' => 'public']);
        Storage::forgetDisk(['local', 'public']);

        // Refused, but the copy on this server is still made, and the health check shows the failure.
        $this->artisan('backup:run')->expectsOutputToContain('is public')->assertFailed();
        $this->assertCount(1, Storage::disk('local')->files('backups'));
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertFalse(Heartbeat::last('backup:run')['ok']);

        // Fixed, then backed up by hand: the health check passes again without waiting for the night's run.
        config(['powercollect.backup.disk' => null]);
        $this->artisan('backup:run')->assertSuccessful();
        $this->assertTrue(Heartbeat::last('backup:run')['ok']);

        // Back in the test's company, whose database this class keeps out of a transaction.
        tenancy()->initialize(Tenant::query()->findOrFail(self::TENANT));
        DB::connection('tenant')->rollBack();
    }

    public function test_an_empty_disk_still_gives_an_archive(): void
    {
        $this->artisan('backup:run')->assertSuccessful();

        $this->assertFileExists(Storage::disk('local')->path('backups/powercollect-20261007-023000-files.tar.gz'));
    }

    public function test_backups_older_than_the_retention_are_removed_and_the_new_ones_kept(): void
    {
        $disk = Storage::disk('local');
        $disk->put('backups/powercollect-20260901-020000-database.sqlite.gz', 'old');
        $disk->put('backups/powercollect-20261005-020000-database.sqlite.gz', 'recent');
        $disk->put('backups/notes.txt', 'not a backup');
        touch($disk->path('backups/powercollect-20260901-020000-database.sqlite.gz'), now()->subDays(36)->getTimestamp());
        touch($disk->path('backups/powercollect-20261005-020000-database.sqlite.gz'), now()->subDays(2)->getTimestamp());
        touch($disk->path('backups/notes.txt'), now()->subDays(99)->getTimestamp());

        $this->artisan('backup:run', ['--keep' => 7])->assertSuccessful();

        $disk->assertMissing('backups/powercollect-20260901-020000-database.sqlite.gz');
        $disk->assertExists('backups/powercollect-20261005-020000-database.sqlite.gz');
        $disk->assertExists('backups/notes.txt');
        $this->assertCount(5, $this->backups());
    }

    public function test_the_backup_is_copied_to_the_off_server_disk_and_old_ones_there_are_removed_too(): void
    {
        Storage::fake('offsite');
        config(['powercollect.backup.disk' => 'offsite']);
        Storage::disk('offsite')->put('backups/powercollect-20260801-020000-database.sqlite.gz', 'old');
        touch(Storage::disk('offsite')->path('backups/powercollect-20260801-020000-database.sqlite.gz'), now()->subDays(60)->getTimestamp());

        $this->artisan('backup:run')->assertSuccessful();

        Storage::disk('offsite')->assertExists('backups/'.$this->databaseBackup());
        Storage::disk('offsite')->assertExists('backups/powercollect-20261007-023000-files.tar.gz');
        Storage::disk('offsite')->assertExists('backups/powercollect-20261007-023000-public-files.tar.gz');
        Storage::disk('offsite')->assertMissing('backups/powercollect-20260801-020000-database.sqlite.gz');
        $this->assertSame(
            md5_file(Storage::disk('local')->path('backups/powercollect-20261007-023000-files.tar.gz')),
            md5(Storage::disk('offsite')->get('backups/powercollect-20261007-023000-files.tar.gz')),
        );
    }

    public function test_no_upload_keeps_the_backup_on_this_server(): void
    {
        Storage::fake('offsite');
        config(['powercollect.backup.disk' => 'offsite']);

        $this->artisan('backup:run', ['--no-upload' => true])->assertSuccessful();

        $this->assertSame([], Storage::disk('offsite')->allFiles());
        $this->assertCount(3, $this->backups());
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function test_a_failed_upload_preserves_older_backups_and_closes_the_stream(bool $throws): void
    {
        $local = Storage::disk('local');
        $old = 'backups/powercollect-20260801-020000-database.sqlite.gz';
        $local->put($old, 'last-known-backup');
        touch($local->path($old), now()->subDays(60)->getTimestamp());
        $streams = [];
        $offsite = \Mockery::mock(FilesystemAdapter::class);
        $offsite->shouldReceive('writeStream')->once()->andReturnUsing(function (string $path, $stream) use (&$streams, $throws): bool {
            $streams[] = $stream;
            if ($throws) {
                throw new RuntimeException('Offsite unavailable');
            }

            return false;
        });
        $offsite->shouldNotReceive('files');
        Storage::set('offsite', $offsite);
        config(['powercollect.backup.disk' => 'offsite']);

        $this->artisan('backup:run')->assertFailed();

        $this->assertSame('last-known-backup', $local->get($old));
        $this->assertCount(1, $streams);
        $this->assertFalse(is_resource($streams[0]), 'The upload stream must close even when the disk fails.');
    }

    public function test_public_files_are_backed_up_and_can_be_restored_separately(): void
    {
        Storage::disk('public')->put('brand/logo-1.png', 'company-logo');

        $this->artisan('backup:run')->assertSuccessful();

        $archive = 'backups/powercollect-20261007-023000-public-files.tar.gz';
        Storage::disk('local')->assertExists($archive);
        $target = $this->restoreFiles($archive);
        try {
            $this->assertSame('company-logo', file_get_contents($target.'/brand/logo-1.png'));
        } finally {
            File::deleteDirectory($target);
        }
    }

    public function test_files_on_a_bucket_disk_are_copied_out_and_archived(): void
    {
        // Any adapter but the local one takes the bucket's way (S3, R2): files are read as streams, not from a path.
        $folder = sys_get_temp_dir().'/bucket-'.uniqid();
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($folder));
        $bucket = new class(new LocalFilesystemAdapter($folder)) extends DecoratedAdapter {};
        Storage::set('public', new FilesystemAdapter(new Filesystem($bucket), $bucket));
        Storage::disk('public')->put('brand/logo-1.png', 'company-logo');
        Storage::disk('public')->put('receipts/2026/10/r-1.pdf', 'receipt-bytes');

        $this->artisan('backup:run')->assertSuccessful();

        $target = $this->restoreFiles('backups/powercollect-20261007-023000-public-files.tar.gz');
        try {
            $this->assertSame('company-logo', file_get_contents($target.'/brand/logo-1.png'));
            $this->assertSame('receipt-bytes', file_get_contents($target.'/receipts/2026/10/r-1.pdf'));
        } finally {
            File::deleteDirectory($target);
        }
    }

    /**
     * mysqldump answers as MySQL's (or MariaDB's) tool, and writes `$dump`
     * where it is told; the dump call is kept with its option file's text.
     *
     * @return ArrayObject<string, mixed>
     */
    private function fakeMysqldump(string $dump = "-- MySQL dump\nCREATE TABLE users (id int);\n-- Dump completed on 2026-10-07 02:30:01\n", string $version = 'mysqldump  Ver 8.4.3 for Linux on x86_64 (MySQL Community Server - GPL)'): ArrayObject
    {
        $captured = new ArrayObject;
        Process::fake(function (PendingProcess $process) use ($captured, $dump, $version) {
            if (in_array('--version', $process->command, true)) {
                return Process::result($version);
            }
            $captured['command'] = $process->command;
            $captured['environment'] = $process->environment;
            $options = collect($process->command)->first(fn (string $argument): bool => str_starts_with($argument, '--defaults-extra-file='));
            $captured['options'] = file_get_contents(substr($options, strlen('--defaults-extra-file=')));
            $captured['options_mode'] = fileperms(substr($options, strlen('--defaults-extra-file='))) & 0777;
            $resultFile = collect($process->command)->first(fn (string $argument): bool => str_starts_with($argument, '--result-file='));
            file_put_contents(substr($resultFile, strlen('--result-file=')), $dump);

            return Process::result();
        });

        return $captured;
    }

    public function test_a_mysql_database_is_dumped_with_the_password_kept_out_of_the_command_line(): void
    {
        $captured = $this->fakeMysqldump();

        $this->backUpWith('mysql', ['host' => 'db.internal', 'port' => '3307', 'database' => 'powercollect', 'username' => 'backup', 'password' => 's3cret-"pass', 'unix_socket' => '']);

        $this->assertSame('mysqldump', $captured['command'][0]);
        $this->assertStringStartsWith('--defaults-extra-file=', $captured['command'][1]);
        $this->assertContains('--single-transaction', $captured['command']);
        $this->assertContains('--set-gtid-purged=OFF', $captured['command']);
        $this->assertSame('powercollect', end($captured['command']));
        $this->assertStringNotContainsString('s3cret', implode(' ', $captured['command']));
        $this->assertArrayNotHasKey('MYSQL_PWD', $captured['environment']);
        $this->assertSame("[client]\nuser=\"backup\"\npassword=\"s3cret-\\\"pass\"\nhost=\"db.internal\"\nport=3307\n", $captured['options']);
        $this->assertSame(0600, $captured['options_mode']);
        $this->assertSame([], glob(sys_get_temp_dir().'/powercollect-mysql-*') ?: [], 'the option file is removed');
        $this->assertTrue(Storage::disk('local')->exists('backups/powercollect-20261007-023000-database.sql.gz'));
        $this->assertStringContainsString('Dump completed', gzdecode(Storage::disk('local')->get('backups/powercollect-20261007-023000-database.sql.gz')));
    }

    public function test_mariadbs_mysqldump_is_not_given_mysqls_gtid_option(): void
    {
        $captured = $this->fakeMysqldump(version: 'mysqldump from 11.4.4-MariaDB, client 10.19 for debian-linux-gnu (x86_64)');

        $this->backUpWith('mysql');

        $this->assertNotContains('--set-gtid-purged=OFF', $captured['command']);
    }

    public function test_a_dump_that_sets_gtids_or_the_binary_log_is_refused(): void
    {
        $this->fakeMysqldump("-- MySQL dump\nSET @@SESSION.SQL_LOG_BIN= 0;\nSET @@GLOBAL.GTID_PURGED=/*!80000 '+'*/ 'abc:1-5';\nCREATE TABLE users (id int);\n-- Dump completed on 2026-10-07 02:30:01\n");

        $this->backUpWith('mysql', expect: 'failure');

        $this->assertSame([], $this->backups());
    }

    public function test_a_public_backup_disk_is_refused(): void
    {
        config(['powercollect.backup.disk' => 'public']);

        $this->artisan('backup:run')->expectsOutputToContain('is public')->assertFailed();
    }

    public function test_a_folder_named_backups_below_the_disk_root_is_backed_up(): void
    {
        Storage::disk('local')->put('company-forms/backups/form.pdf', 'nested');

        $this->artisan('backup:run')->assertSuccessful();

        $target = $this->restoreFiles('backups/powercollect-20261007-023000-files.tar.gz');
        $this->assertSame('nested', file_get_contents($target.'/company-forms/backups/form.pdf'));
        File::deleteDirectory($target);
    }

    public function test_a_disk_kept_under_a_folder_named_backups_is_still_archived(): void
    {
        $root = sys_get_temp_dir().'/powercollect-'.uniqid().'/backups/company';
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory(dirname($root, 2)));
        Storage::set('local', Storage::build(['driver' => 'local', 'root' => $root]));
        Storage::disk('local')->put('cash-transfers/proof.jpg', 'proof');

        $this->artisan('backup:run')->assertSuccessful();

        $target = $this->restoreFiles('backups/powercollect-20261007-023000-files.tar.gz');
        $this->assertSame('proof', file_get_contents($target.'/cash-transfers/proof.jpg'));
        File::deleteDirectory($target);
    }

    public function test_a_failed_dump_fails_the_backup_and_leaves_nothing_half_made(): void
    {
        Process::fake(fn () => Process::result(errorOutput: 'Access denied for user', exitCode: 2));

        $this->backUpWith('mysql', expect: 'failure');

        $this->assertSame([], $this->backups());
    }

    public function test_a_dump_that_stops_short_is_not_accepted(): void
    {
        $this->fakeMysqldump("-- MySQL dump\nCREATE TABLE users (id int);\nINSERT INTO users VALUES (1),(2");

        $this->backUpWith('mysql', expect: 'failure');
    }

    public function test_a_database_this_cannot_dump_is_refused_clearly(): void
    {
        config(['database.default' => 'pgsql']);

        try {
            $this->artisan('backup:run')->expectsOutputToContain('not supported')->assertFailed()->execute();
        } finally {
            config(['database.default' => 'sqlite']);
        }
    }
}
