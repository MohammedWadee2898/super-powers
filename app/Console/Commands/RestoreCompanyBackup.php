<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Support\Reports\ReportCache;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use PharData;
use RuntimeException;
use Throwable;

/**
 * Puts one company back as a nightly backup (`backup:run`) left it: its
 * database and its private and public files. Nothing of another company,
 * or of the platform's own database, is touched. Before anything is
 * replaced the company is backed up as it is now, so a restore can itself
 * be undone; the restored database is then migrated to the current code.
 */
class RestoreCompanyBackup extends Command
{
    /** The parts a backup is made of, by the end of their file names. */
    private const PARTS = [
        'database' => '/^powercollect-(\d{8}-\d{6})-database\.(sqlite|sql)\.gz$/',
        'files' => '/^powercollect-(\d{8}-\d{6})-files\.tar\.gz$/',
        'public-files' => '/^powercollect-(\d{8}-\d{6})-public-files\.tar\.gz$/',
    ];

    protected $signature = 'backup:restore
        {company : The company\'s code}
        {--stamp= : The backup to restore, as in its file names (20261007-023000); default the latest}
        {--only= : Restore only "database" or "files" (the private and public files)}
        {--list : List the company\'s backups and stop}
        {--without-safety-backup : Do not back the company up as it is now before replacing it}
        {--force : Do not ask for confirmation}';

    protected $description = 'Restore one company\'s database and files from its backup (this server\'s or the off-server disk\'s), leaving every other company as it is';

    public function handle(): int
    {
        if (tenancy()->initialized) {
            $this->components->error('Run this outside any company: php artisan backup:restore <code>.');

            return self::FAILURE;
        }

        $only = $this->option('only');
        if ($only !== null && ! in_array($only, ['database', 'files'], true)) {
            $this->components->error('--only is "database" or "files".');

            return self::FAILURE;
        }

        $tenant = Tenant::query()->find($this->argument('company'));
        if ($tenant === null) {
            $this->components->error("No company has the code {$this->argument('company')}.");

            return self::FAILURE;
        }

        $staging = sys_get_temp_dir().'/powercollect-restore-'.$tenant->id.'-'.bin2hex(random_bytes(4));

        try {
            return $tenant->run(fn (): int => $this->restore($tenant, $only, $staging));
        } catch (Throwable $exception) {
            Log::error('The restore failed.', ['tenant' => $tenant->id, 'error' => $exception->getMessage()]);
            $this->components->error('The restore failed: '.$exception->getMessage());
            $this->components->warn('If it stopped after the safety backup, that backup (the newest in --list) puts the company back as it was.');

            return self::FAILURE;
        } finally {
            File::deleteDirectory($staging);
        }
    }

    private function restore(Tenant $tenant, ?string $only, string $staging): int
    {
        $backups = $this->backups();

        if ($this->option('list')) {
            $this->table(['Backup', 'Parts', 'Where'], collect($backups)->sortKeysDesc()->map(fn (array $parts, string $stamp): array => [
                $stamp,
                implode(', ', array_keys($parts)),
                implode(', ', array_unique(array_column($parts, 'disk'))),
            ])->values()->all());

            return self::SUCCESS;
        }

        $needed = match ($only) {
            'database' => ['database'],
            'files' => ['files', 'public-files'],
            default => array_keys(self::PARTS),
        };
        $complete = array_filter($backups, fn (array $parts): bool => array_diff($needed, array_keys($parts)) === []);
        krsort($complete);
        $stamp = $this->option('stamp') ?? array_key_first($complete);

        if ($stamp === null || ! isset($complete[$stamp])) {
            $this->components->error($stamp === null
                ? "The company {$tenant->id} has no backup with its ".implode(', ', $needed).'.'
                : "The company {$tenant->id} has no backup {$stamp} with its ".implode(', ', $needed).'.');

            return self::FAILURE;
        }

        $what = $only ?? 'database and files';
        if (! $this->option('force') && ! $this->confirm("Replace the {$what} of {$tenant->id} ({$tenant->name}) with the backup {$stamp}?")) {
            $this->components->warn('Nothing was changed.');

            return self::FAILURE;
        }

        // The chosen files are copied out first, so the safety backup's own clean-up cannot remove them.
        File::ensureDirectoryExists($staging);
        $staged = [];
        foreach ($needed as $part) {
            ['disk' => $disk, 'path' => $path] = $complete[$stamp][$part];
            $staged[$part] = $staging.'/'.basename($path);
            $this->copyOut($disk, $path, $staged[$part]);
        }

        if (! $this->option('without-safety-backup')) {
            if (Artisan::call('backup:run', ['--no-upload' => true]) !== self::SUCCESS) {
                $this->components->error('The company could not be backed up as it is now, so nothing was restored (--without-safety-backup skips it): '.trim(Artisan::output()));

                return self::FAILURE;
            }
            $this->components->twoColumnDetail('Backed up as it was', 'done');
        }

        if (isset($staged['database'])) {
            $this->restoreDatabase($staged['database']);
            $this->components->twoColumnDetail('Database', 'restored');

            if (Artisan::call('migrate', config('tenancy.migration_parameters')) !== self::SUCCESS) {
                throw new RuntimeException('The restored database could not be migrated: '.trim(Artisan::output()));
            }

            // The report figures cached from the replaced data are not read again.
            ReportCache::touch(ReportCache::HISTORY);
            ReportCache::touch(ReportCache::ACTIVITY);
        }

        foreach (['files' => 'local', 'public-files' => 'public'] as $part => $disk) {
            if (isset($staged[$part])) {
                $this->restoreFiles($staged[$part], $disk);
                $this->components->twoColumnDetail(ucfirst(str_replace('-', ' ', $part)), 'restored');
            }
        }

        Log::warning('A company was restored from its backup.', ['tenant' => $tenant->id, 'stamp' => $stamp, 'parts' => $needed]);
        $this->components->info("The company {$tenant->id} is back as it was at {$stamp}.");

        return self::SUCCESS;
    }

    /**
     * The company's backups, by stamp and part: each part from this
     * server's disk when it is there, else from the off-server one.
     *
     * @return array<string, array<string, array{disk: string, path: string}>>
     */
    private function backups(): array
    {
        $backups = [];
        $offServer = config('powercollect.backup.disk');

        foreach (array_filter([$offServer, 'local']) as $disk) {
            try {
                $paths = Storage::disk($disk)->files(RunBackup::DIRECTORY);
            } catch (Throwable $exception) {
                $this->components->warn("The backups on {$disk} could not be listed ({$exception->getMessage()}); using the others.");

                continue;
            }

            foreach ($paths as $path) {
                foreach (self::PARTS as $part => $pattern) {
                    if (preg_match($pattern, basename($path), $match)) {
                        $backups[$match[1]][$part] = ['disk' => $disk, 'path' => $path];
                    }
                }
            }
        }

        return $backups;
    }

    private function copyOut(string $disk, string $path, string $target): void
    {
        $input = Storage::disk($disk)->readStream($path);
        $output = fopen($target, 'w');

        if (! is_resource($input) || $output === false) {
            throw new RuntimeException("Could not read {$path} from {$disk}.");
        }

        try {
            stream_copy_to_stream($input, $output);
        } finally {
            fclose($input);
            fclose($output);
        }
    }

    private function restoreDatabase(string $backup): void
    {
        $connection = DB::connection();
        $settings = $connection->getConfig();

        match ($connection->getDriverName()) {
            'sqlite' => $this->restoreSqlite($settings, $backup),
            'mysql', 'mariadb' => $this->restoreMysql($settings, $backup),
            default => throw new RuntimeException("Restoring a {$connection->getDriverName()} database is not supported."),
        };
    }

    /**
     * The snapshot is written beside the database and moved over it, so a
     * cut-off restore never leaves half a file.
     *
     * @param  array<string, mixed>  $settings
     */
    private function restoreSqlite(array $settings, string $backup): void
    {
        $path = (string) $settings['database'];
        if ($path === ':memory:' || ! str_ends_with($backup, '.sqlite.gz')) {
            throw new RuntimeException('This backup does not fit the company\'s database.');
        }

        $copy = $path.'.restoring';
        File::put($copy, gzdecode((string) File::get($backup)));

        $verdict = (new \PDO('sqlite:'.$copy))->query('PRAGMA integrity_check')->fetchColumn();
        if ($verdict !== 'ok') {
            File::delete($copy);

            throw new RuntimeException("The backup failed its integrity check: {$verdict}");
        }

        DB::purge(DB::getDefaultConnection());
        // A write-ahead log left beside the old database would be replayed onto the restored one.
        File::delete(["{$path}-wal", "{$path}-shm"]);
        File::move($copy, $path);
    }

    /**
     * Every table is dropped first (so one added since the backup does not
     * stay), then the dump is fed to the mysql client; its password goes in
     * its environment, never on the command line.
     *
     * @param  array<string, mixed>  $settings
     */
    private function restoreMysql(array $settings, string $backup): void
    {
        if (! str_ends_with($backup, '.sql.gz')) {
            throw new RuntimeException('This backup does not fit the company\'s database.');
        }

        // Nothing is dropped until the dump is known to be whole and the mysql client to run.
        $tail = $this->tail($backup);
        if (! str_contains($tail, 'Dump completed')) {
            throw new RuntimeException('The backup is cut short: it does not end with the dump marker.');
        }
        Process::run(['mysql', '--version'])->throw();

        Schema::dropAllTables();
        $socket = $settings['unix_socket'] ?? null;
        $server = filled($socket) ? ['--socket='.$socket] : ['--host='.$settings['host'], '--port='.$settings['port']];
        $dump = fopen('compress.zlib://'.$backup, 'r');

        try {
            Process::timeout(3600)->input($dump)->env(['MYSQL_PWD' => (string) $settings['password']])->run([
                'mysql', ...$server, '--user='.$settings['username'], '--default-character-set=utf8mb4', $settings['database'],
            ])->throw();
        } finally {
            if (is_resource($dump)) {
                fclose($dump);
            }
        }

        DB::purge(DB::getDefaultConnection());
    }

    /** The last kilobyte of a gzipped dump, read through to its end. */
    private function tail(string $backup): string
    {
        $dump = gzopen($backup, 'rb');
        $tail = '';

        while (! gzeof($dump)) {
            $tail = substr($tail.gzread($dump, 1024 * 1024), -1024);
        }
        gzclose($dump);

        return $tail;
    }

    /**
     * Everything on the disk but its backups is replaced by the archive,
     * through the Storage API, so a bucket disk is restored like a folder.
     */
    private function restoreFiles(string $archive, string $disk): void
    {
        $storage = Storage::disk($disk);
        $tar = substr($archive, 0, -3);
        File::put($tar, gzdecode((string) File::get($archive)));
        $unpacked = $tar.'-files';
        (new PharData($tar))->extractTo($unpacked, null, true);

        foreach ($storage->directories() as $directory) {
            if ($directory !== RunBackup::DIRECTORY) {
                $storage->deleteDirectory($directory);
            }
        }
        $storage->delete($storage->files());

        foreach (File::allFiles($unpacked, true) as $file) {
            $stream = fopen($file->getPathname(), 'r');

            try {
                if (! $storage->writeStream(str_replace(DIRECTORY_SEPARATOR, '/', $file->getRelativePathname()), $stream)) {
                    throw new RuntimeException("Could not write {$file->getRelativePathname()} to {$disk}.");
                }
            } finally {
                fclose($stream);
            }
        }
    }
}
