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
 * or of the platform's own database, is touched. While it works the
 * company is closed for maintenance (Tenant::isRestoring: its site and app
 * answer 503, its jobs wait, the scheduler passes it by). Before anything
 * is replaced the company is backed up as it is now (a "safety" backup,
 * never taken as the latest), so a restore can itself be undone; the
 * restored database is then migrated to the current code.
 */
class RestoreCompanyBackup extends Command
{
    /** Beside a safety backup's files: which backup was being restored when it was taken. */
    private const SAFETY_MARKER = '/^powercollect-(\d{8}-\d{6})-safety\.json$/';

    /** The safety backup this run took, for the way back when it fails. */
    private ?string $safetyStamp = null;

    /** Whether that safety backup holds the files alone (the database was gone). */
    private bool $safetyFilesOnly = false;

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
            $this->safetyStamp === null
                ? $this->components->warn('No safety backup was taken in this run.')
                : $this->components->warn("To put the company back as it was before: php artisan backup:restore {$tenant->id} --stamp={$this->safetyStamp}".($this->safetyFilesOnly ? ' --only=files' : '').' --without-safety-backup --force');

            return self::FAILURE;
        } finally {
            File::deleteDirectory($staging);
            if ($tenant->isRestoring()) {
                $tenant->forceFill(['restoring' => null])->save();
            }
        }
    }

    private function restore(Tenant $tenant, ?string $only, string $staging): int
    {
        [$backups, $safety] = $this->backups();

        if ($this->option('list')) {
            $this->table(['Backup', 'Kind', 'Parts', 'Where'], collect($backups)->sortKeysDesc()->map(fn (array $parts, string $stamp): array => [
                $stamp,
                isset($safety[$stamp]) ? "safety (before restoring {$safety[$stamp]})" : 'nightly',
                implode(', ', array_keys($parts)),
                implode(', ', array_unique(array_column($parts, 'disk'))),
            ])->values()->all());

            return self::SUCCESS;
        }

        $needed = match ($only) {
            'database' => ['database'],
            'files' => ['files', 'public-files'],
            default => array_keys(RunBackup::PARTS),
        };
        $complete = array_filter($backups, fn (array $parts): bool => array_diff($needed, array_keys($parts)) === []);
        krsort($complete);
        // The latest is the latest nightly one: a safety backup is taken only by its stamp.
        $stamp = $this->option('stamp') ?? array_key_first(array_diff_key($complete, $safety));

        if ($stamp === null || ! isset($complete[$stamp])) {
            $this->components->error("The company {$tenant->id} has no backup".($stamp === null ? '' : " {$stamp}").' with its '.implode(', ', $needed).'.');

            return self::FAILURE;
        }

        // The disaster case: the company's database was dropped or lost. It is made again (empty) and filled from the backup.
        $databaseMissing = ! $tenant->database()->manager()->databaseExists($tenant->database()->getName());
        if ($databaseMissing && ! in_array('database', $needed, true)) {
            $this->components->error("The company's database {$tenant->database()->getName()} does not exist: restore its database too (leave out --only=files).");

            return self::FAILURE;
        }

        $what = $only ?? 'database and files';
        $question = "Replace the {$what} of {$tenant->id} ({$tenant->name}) with the backup {$stamp}?"
            .($this->option('without-safety-backup') ? ' No safety backup will be taken: what is there now cannot be brought back.' : '');
        if (! $this->option('force') && ! $this->confirm($question)) {
            $this->components->warn('Nothing was changed.');

            return self::FAILURE;
        }

        // Closed for maintenance until the end, whatever happens (handle() opens it again).
        $tenant->forceFill(['restoring' => true])->save();

        // The chosen files are copied out first, so the safety backup's own clean-up cannot remove them.
        File::ensureDirectoryExists($staging);
        $staged = [];
        foreach ($needed as $part) {
            ['disk' => $disk, 'path' => $path] = $complete[$stamp][$part];
            $staged[$part] = $staging.'/'.basename($path);
            $this->copyOut($disk, $path, $staged[$part]);
        }

        if (! $this->option('without-safety-backup')) {
            // With the database gone, what is there now is the files alone: they are kept before they are replaced.
            if ($databaseMissing) {
                $this->components->warn("The company's database does not exist: only its files are backed up as they are now.");
            }
            $this->safetyFilesOnly = $databaseMissing;
            $before = array_keys($backups);
            if (Artisan::call('backup:run', ['--no-upload' => true, '--files-only' => $databaseMissing]) !== self::SUCCESS) {
                $this->components->error('The company could not be backed up as it is now, so nothing was restored (--without-safety-backup skips it): '.trim(Artisan::output()));

                return self::FAILURE;
            }
            $this->safetyStamp = collect(array_keys($this->backups()[0]))->diff($before)->sortDesc()->first();
            if ($this->safetyStamp !== null) {
                Storage::disk('local')->put(RunBackup::DIRECTORY."/powercollect-{$this->safetyStamp}-safety.json", json_encode(['before_restoring' => $stamp]));
            }
            $this->components->twoColumnDetail('Backed up as it was', $this->safetyStamp ?? 'done');
        }

        if (isset($staged['database'])) {
            if ($databaseMissing) {
                $this->createDatabase($tenant);
                $this->components->twoColumnDetail('Database', 'created (it did not exist)');
            }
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
     * server's disk when it is there, else from the off-server one; and the
     * safety backups among them, with the backup each was taken before.
     *
     * @return array{0: array<string, array<string, array{disk: string, path: string}>>, 1: array<string, string>}
     */
    private function backups(): array
    {
        $backups = [];
        $safety = [];
        $offServer = config('powercollect.backup.disk');

        foreach (array_filter([$offServer, 'local']) as $disk) {
            try {
                $paths = Storage::disk($disk)->files(RunBackup::DIRECTORY);
            } catch (Throwable $exception) {
                $this->components->warn("The backups on {$disk} could not be listed ({$exception->getMessage()}); using the others.");

                continue;
            }

            foreach ($paths as $path) {
                foreach (RunBackup::PARTS as $part => $pattern) {
                    if (preg_match($pattern, basename($path), $match)) {
                        $backups[$match[1]][$part] = ['disk' => $disk, 'path' => $path];
                    }
                }
                if (preg_match(self::SAFETY_MARKER, basename($path), $match)) {
                    $safety[$match[1]] = (string) (json_decode((string) Storage::disk($disk)->get($path), true)['before_restoring'] ?? '?');
                }
            }
        }

        return [$backups, $safety];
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

    /**
     * The company's database, made again as the company's creation makes it
     * (the tenancy database manager: the connection's charset and collation).
     */
    private function createDatabase(Tenant $tenant): void
    {
        $name = $tenant->database()->getName();

        try {
            $created = $tenant->database()->manager()->createDatabase($tenant);
        } catch (Throwable $exception) {
            $created = false;
            report($exception);
        }

        if (! $created) {
            throw new RuntimeException("The company's database {$name} does not exist and could not be created; create it (utf8mb4, utf8mb4_unicode_ci) on the hosting panel and run the restore again.");
        }

        DB::purge(DB::getDefaultConnection());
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

        RunBackup::verify($backup);
        $copy = $path.'.restoring';

        try {
            copy('compress.zlib://'.$backup, $copy);
            DB::purge(DB::getDefaultConnection());
            // A write-ahead log left beside the old database would be replayed onto the restored one.
            File::delete(["{$path}-wal", "{$path}-shm"]);
            File::move($copy, $path);
        } finally {
            File::delete($copy);
        }
    }

    /**
     * Once the dump is known to be whole and free of statements the app's
     * user may not run (RunBackup::verify), and the mysql client to answer,
     * every table is dropped (so one added since the backup does not stay)
     * and the dump is fed to the client (RunBackup::runMysqlTool).
     *
     * @param  array<string, mixed>  $settings
     */
    private function restoreMysql(array $settings, string $backup): void
    {
        if (! str_ends_with($backup, '.sql.gz')) {
            throw new RuntimeException('This backup does not fit the company\'s database.');
        }

        RunBackup::verify($backup);
        Process::run(['mysql', '--version'])->throw();

        Schema::dropAllTables();
        $dump = fopen('compress.zlib://'.$backup, 'r');

        try {
            RunBackup::runMysqlTool('mysql', $settings, ['--default-character-set=utf8mb4', $settings['database']], $dump)->throw();
        } finally {
            if (is_resource($dump)) {
                fclose($dump);
            }
        }

        DB::purge(DB::getDefaultConnection());
    }

    /**
     * Everything on the disk but the folders kept apart (its backups, an
     * archived company's final backups) is replaced by the archive,
     * through the Storage API, so a bucket disk is restored like a folder.
     */
    private function restoreFiles(string $archive, string $disk): void
    {
        $storage = Storage::disk($disk);
        $unpacked = $archive.'-files';
        (new PharData($archive))->extractTo($unpacked, null, true);

        foreach ($storage->directories() as $directory) {
            if (! RunBackup::isKeptApart($directory)) {
                $storage->deleteDirectory($directory);
            }
        }
        $storage->delete($storage->files());

        foreach (File::allFiles($unpacked, true) as $file) {
            $folder = str_replace(DIRECTORY_SEPARATOR, '/', $file->getRelativePath());
            // An older backup may hold the folders kept apart: what is on the disk now stays.
            if (RunBackup::isKeptApart($folder)) {
                continue;
            }
            if (! $storage->putFileAs($folder, $file->getPathname(), $file->getFilename())) {
                throw new RuntimeException("Could not write {$file->getRelativePathname()} to {$disk}.");
            }
        }
    }
}
