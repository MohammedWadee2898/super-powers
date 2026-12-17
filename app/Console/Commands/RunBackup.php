<?php

namespace App\Console\Commands;

use App\Console\Concerns\RunsInEveryTenant;
use App\Support\Operations\Heartbeat;
use App\Support\Platform\CompanyArchive;
use Illuminate\Console\Command;
use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\Local\LocalFilesystemAdapter;
use Phar;
use PharData;
use RuntimeException;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

class RunBackup extends Command
{
    use RunsInEveryTenant {
        execute as runInEveryTenant;
    }

    /** Where the backups are kept, on the local disk (and on the off-server one). */
    public const DIRECTORY = 'backups';

    /**
     * The folders a file backup leaves out, and a restore leaves as they
     * are: the backups themselves, and the final backups of an archived
     * company (CompanyArchive), which would otherwise be packed again into
     * every nightly backup.
     */
    public const KEPT_APART = [self::DIRECTORY, CompanyArchive::DIRECTORY];

    /** How long a full run may hold its lock: a run cut off (a restart) frees it by then, well before the next night. */
    private const LOCK_SECONDS = 6 * 3600;

    /** The parts of one backup, by their file names (the stamp is the first group); backup:restore finds them by these. */
    public const PARTS = [
        'database' => '/^powercollect-(\d{8}-\d{6})-database\.(sqlite|sql)\.gz$/',
        'files' => '/^powercollect-(\d{8}-\d{6})-files\.tar\.gz$/',
        'public-files' => '/^powercollect-(\d{8}-\d{6})-public-files\.tar\.gz$/',
    ];

    protected $signature = 'backup:run
        {--keep= : Days to keep older backups (default: BACKUP_KEEP_DAYS, 14)}
        {--no-upload : Keep the backup on this server only, even when an off-server disk is set}
        {--files-only : Inside a company: its stored files alone (the safety copy a restore takes when the company\'s database is gone)}';

    protected $description = 'Back up the database and the stored files (cash hand-over proofs), check the copies, send them off the server and remove the old ones';

    protected function failureAlert(): ?string
    {
        return 'backup-failed';
    }

    /** Once every company is backed up, the platform's own database (the companies and their addresses) is too. */
    protected function alsoRunsCentrally(): bool
    {
        return true;
    }

    /**
     * Three files per run: the database dump (gzipped SQL for MySQL, a
     * snapshot for SQLite), the private files and the public uploads.
     * Private and public files have separate gzipped tar archives. Each is
     * made in a working folder of this server and opened again to check it
     * is whole, then saved in the backups folder of the `local` disk and,
     * with `BACKUP_DISK` set to an off-server disk (S3, say), copied there
     * too; backups older than the retention are removed from both places.
     * The disks are used through the Storage API only, so a bucket mounted
     * as `local` or `public` (Laravel Cloud) is backed up like a folder.
     * Each company is backed up from its own connection into its own
     * folder of the disks; the platform's database alone, without files,
     * into the disks' own backups folder.
     */
    public function handle(): int
    {
        $stamp = now()->format('Ymd-His');
        $work = sys_get_temp_dir().'/powercollect-backup-'.bin2hex(random_bytes(6));
        File::ensureDirectoryExists($work);

        try {
            $files = fn (): array => [$this->backUpFiles($work, $stamp), $this->backUpFiles($work, $stamp, 'public')];
            $made = match (true) {
                ! tenancy()->initialized => [$this->backUpDatabase($work, $stamp)],
                (bool) $this->option('files-only') => $files(),
                default => [$this->backUpDatabase($work, $stamp), ...$files()],
            };

            foreach ($made as $file) {
                self::verify($file);
                $this->components->twoColumnDetail(basename($file), number_format(filesize($file) / 1024, 1).' KB — checked');
            }

            $this->store($made, 'local');
            $disk = $this->offServerDisk();

            if ($disk !== null) {
                $this->store($made, $disk);
                $this->components->twoColumnDetail('Sent to', $disk);
            }

            $removed = $this->prune('local') + ($disk ? $this->prune($disk) : 0);
            $this->components->info("Backup {$stamp} done; {$removed} old file(s) removed.");

            return self::SUCCESS;
        } catch (Throwable $exception) {
            Log::error('The backup failed: '.$exception->getMessage(), ['tenant' => tenant()?->getTenantKey()]);
            $this->components->error('The backup failed: '.$exception->getMessage());

            return self::FAILURE;
        } finally {
            File::deleteDirectory($work);
        }
    }

    /**
     * A full run (every company, then the platform) runs once at a time (a
     * manual run beside the nightly one would write the same file names in
     * the same second) and leaves the backup's heartbeat, so a successful
     * manual run clears the health check's failed backup as the scheduled
     * one does.
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (tenancy()->initialized) {
            return $this->runInEveryTenant($input, $output);
        }

        if ($this->option('files-only')) {
            $this->components->error('--files-only backs up one company: run it inside the company (backup:restore does).');

            return self::FAILURE;
        }

        $lock = Cache::lock('backup:run:running', self::LOCK_SECONDS);
        if (! $lock->get()) {
            $this->components->error('Another backup is running; nothing was done.');

            return self::FAILURE;
        }

        try {
            $result = $this->runInEveryTenant($input, $output);
        } finally {
            $lock->release();
        }

        Heartbeat::record('backup:run', $result === self::SUCCESS);

        return $result;
    }

    /**
     * The off-server disk this run sends the backups to, or none. A public
     * disk is refused, as anyone could download the backups from it: the
     * copy already kept on this server stays, and the run fails.
     */
    private function offServerDisk(): ?string
    {
        $disk = $this->option('no-upload') ? null : config('powercollect.backup.disk');

        if ($disk === null || $disk === '') {
            return null;
        }

        if ($disk === 'public' || config("filesystems.disks.{$disk}.visibility") === 'public') {
            throw new RuntimeException("The backup disk {$disk} is public: anyone could download the backups, so nothing was sent off the server (the copy on this server is kept). Set BACKUP_DISK to a private disk.");
        }

        return $disk;
    }

    /**
     * Copy the checked files into the backups folder of a disk.
     *
     * @param  list<string>  $files
     */
    private function store(array $files, string $disk): void
    {
        foreach ($files as $file) {
            $stream = fopen($file, 'r');
            if ($stream === false) {
                throw new RuntimeException('Could not open '.basename($file).' for upload.');
            }
            try {
                if (! Storage::disk($disk)->writeStream(self::DIRECTORY.'/'.basename($file), $stream)) {
                    throw new RuntimeException('Could not upload '.basename($file).' to '.$disk.'.');
                }
            } finally {
                // The disk may have closed it already.
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }
        }
    }

    /** Whether a path of a disk (from its root) lies in a folder kept apart. */
    public static function isKeptApart(string $path): bool
    {
        foreach (self::KEPT_APART as $folder) {
            if ($path === $folder || str_starts_with($path, $folder.'/')) {
                return true;
            }
        }

        return false;
    }

    /** The database as a file in the working folder (absolute path). */
    private function backUpDatabase(string $directory, string $stamp): string
    {
        $connection = config('database.default');
        $settings = config("database.connections.{$connection}");

        return match ($settings['driver']) {
            'sqlite' => $this->snapshotSqlite($directory, $stamp),
            'mysql', 'mariadb' => $this->dumpMysql($settings, $directory, $stamp),
            default => throw new RuntimeException("Backing up a {$settings['driver']} database is not supported."),
        };
    }

    /** A consistent copy of the SQLite file, made by the database itself, gzipped. */
    private function snapshotSqlite(string $directory, string $stamp): string
    {
        $copy = "{$directory}/powercollect-{$stamp}-database.sqlite";

        DB::statement('VACUUM INTO '.DB::getPdo()->quote($copy));

        return $this->gzip($copy, "{$copy}.gz");
    }

    /**
     * A mysqldump of the database, gzipped (its connection details in an
     * option file: runMysqlTool). MySQL's own mysqldump is told to leave
     * out the GTID and binary log statements, which only a privileged user
     * may run back (a managed MySQL keeps GTIDs on); MariaDB's writes none.
     *
     * @param  array<string, mixed>  $settings
     */
    private function dumpMysql(array $settings, string $directory, string $stamp): string
    {
        $dump = "{$directory}/powercollect-{$stamp}-database.sql";
        $result = self::runMysqlTool('mysqldump', $settings, [
            '--single-transaction',
            '--quick',
            '--routines',
            '--triggers',
            '--no-tablespaces',
            ...(self::isMariaDbTool('mysqldump') ? [] : ['--set-gtid-purged=OFF']),
            '--default-character-set=utf8mb4',
            '--result-file='.$dump,
            $settings['database'],
        ]);

        if ($result->failed()) {
            File::delete($dump);

            throw new RuntimeException('mysqldump failed: '.trim($result->errorOutput()));
        }

        return $this->gzip($dump, "{$dump}.gz");
    }

    /**
     * Archive a disk (all but its backups folder), keeping private and
     * public restore paths separate. A disk on this server is archived
     * where it is; any other (a bucket) is first copied, file by file as a
     * stream, into the working folder. An archive that comes out empty
     * while the disk has files is refused.
     */
    private function backUpFiles(string $directory, string $stamp, string $sourceDisk = 'local'): string
    {
        $source = Storage::disk($sourceDisk);
        $suffix = $sourceDisk === 'local' ? 'files' : 'public-files';
        $tar = "{$directory}/powercollect-{$stamp}-{$suffix}.tar";
        $files = array_values(array_filter($source->allFiles(), fn (string $path): bool => ! self::isKeptApart($path)));

        if ($source->getAdapter() instanceof LocalFilesystemAdapter) {
            $root = rtrim($source->path(''), '/');
        } else {
            $root = "{$directory}/{$suffix}";
            foreach ($files as $path) {
                File::ensureDirectoryExists(dirname("{$root}/{$path}"));
                $input = $source->readStream($path);
                $output = fopen("{$root}/{$path}", 'w');
                stream_copy_to_stream($input, $output);
                fclose($input);
                fclose($output);
            }
        }

        $archive = new PharData($tar);
        if (File::isDirectory($root)) {
            // Only the folders kept apart are left out, matched from the disk's root.
            $apart = implode('|', array_map(fn (string $folder): string => preg_quote($root.'/'.$folder, '#'), self::KEPT_APART));
            $archive->buildFromDirectory($root, '#^(?!(?:'.$apart.')(/|$))#');
        }

        if (count($archive) === 0) {
            if ($files !== []) {
                throw new RuntimeException("The {$sourceDisk} disk has files but its archive came out empty.");
            }

            // An empty disk still gets an archive, so that "no files" is a fact the backup records.
            $archive->addEmptyDir('empty');
        }

        // The entries are written out when the archive is closed; the finished tar is then gzipped and removed.
        unset($archive);
        $this->gzip($tar, "{$tar}.gz", keepSource: true);
        Phar::unlinkArchive($tar);

        return "{$tar}.gz";
    }

    /** Gzip a file into `$target`, removing the plain copy unless `$keepSource`. */
    private function gzip(string $source, string $target, bool $keepSource = false): string
    {
        $input = fopen($source, 'r');
        $output = gzopen($target, 'wb9');

        while (! feof($input)) {
            gzwrite($output, fread($input, 1024 * 1024));
        }

        fclose($input);
        gzclose($output);

        if (! $keepSource) {
            File::delete($source);
        }

        return $target;
    }

    /**
     * Run a mysql tool (mysqldump, mysql) on a connection. Its server, user
     * and password go in an option file only this user can read
     * (--defaults-extra-file), removed afterwards: never on the command line
     * or in the environment.
     *
     * @param  array<string, mixed>  $settings
     * @param  list<string>  $arguments
     * @param  resource|null  $input
     */
    public static function runMysqlTool(string $tool, array $settings, array $arguments, $input = null): ProcessResult
    {
        $quote = fn (mixed $value): string => '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], (string) $value).'"';
        $socket = $settings['unix_socket'] ?? null;
        $options = tempnam(sys_get_temp_dir(), 'powercollect-mysql-');
        chmod($options, 0600);

        try {
            file_put_contents($options, implode("\n", [
                '[client]',
                'user='.$quote($settings['username']),
                'password='.$quote($settings['password'] ?? ''),
                ...(filled($socket) ? ['socket='.$quote($socket)] : ['host='.$quote($settings['host']), 'port='.(int) $settings['port']]),
            ])."\n");

            $process = Process::timeout(3600);

            return ($input === null ? $process : $process->input($input))->run([$tool, '--defaults-extra-file='.$options, ...$arguments]);
        } finally {
            File::delete($options);
        }
    }

    /** Whether a mysql tool is MariaDB's, which lacks MySQL's GTID options. */
    private static function isMariaDbTool(string $tool): bool
    {
        return str_contains(Process::run([$tool, '--version'])->output(), 'MariaDB');
    }

    /**
     * Open the file again: an archive lists its entries, a SQLite snapshot
     * passes its integrity check, and a dump reaches its end marker without
     * a statement only a privileged user may run (GTIDs, the binary log),
     * so restoring it cannot stop half way for want of a privilege.
     */
    public static function verify(string $file): void
    {
        if (str_ends_with($file, '-files.tar.gz')) {
            if (self::countArchiveEntries($file) === 0) {
                throw new RuntimeException(basename($file).' has nothing in it.');
            }

            return;
        }

        if (str_contains($file, '.sqlite')) {
            $plain = tempnam(sys_get_temp_dir(), 'backup-check-');

            try {
                copy('compress.zlib://'.$file, $plain);
                $verdict = (new \PDO('sqlite:'.$plain))->query('PRAGMA integrity_check')->fetchColumn();
            } finally {
                File::delete($plain);
            }

            if ($verdict !== 'ok') {
                throw new RuntimeException(basename($file)." failed its integrity check: {$verdict}");
            }

            return;
        }

        $dump = gzopen($file, 'rb');
        $tail = '';

        try {
            while (! gzeof($dump)) {
                $read = $tail.gzread($dump, 1024 * 1024);
                if (preg_match('/SET @@(GLOBAL\.GTID_PURGED|SESSION\.SQL_LOG_BIN)\b/i', $read)) {
                    throw new RuntimeException(basename($file).' sets GTIDs or the binary log, which the app\'s database user may not: it was made without --set-gtid-purged=OFF.');
                }
                $tail = substr($read, -512);
            }
        } finally {
            gzclose($dump);
        }

        if (! str_contains($tail, 'Dump completed')) {
            throw new RuntimeException(basename($file).' is cut short: it does not end with the dump marker.');
        }
    }

    /** How many entries a gzipped tar lists, read straight from its headers (a damaged one stops early or throws). */
    private static function countArchiveEntries(string $file): int
    {
        $stream = gzopen($file, 'rb');
        $entries = 0;

        try {
            while (($header = gzread($stream, 512)) !== false && strlen($header) === 512 && trim($header, "\0") !== '') {
                $entries++;
                $size = (int) octdec(trim(substr($header, 124, 12)));
                $remaining = (int) (ceil($size / 512) * 512);

                while ($remaining > 0) {
                    $chunk = gzread($stream, min($remaining, 1024 * 1024));

                    if ($chunk === false || $chunk === '') {
                        throw new RuntimeException(basename($file).' is cut short.');
                    }

                    $remaining -= strlen($chunk);
                }
            }
        } finally {
            gzclose($stream);
        }

        return $entries;
    }

    /** Delete the backups older than the retention from a disk; how many went. */
    private function prune(string $disk): int
    {
        $keepDays = max(1, (int) ($this->option('keep') ?: config('powercollect.backup.keep_days')));
        $oldest = now()->subDays($keepDays)->getTimestamp();
        $storage = Storage::disk($disk);
        $removed = 0;

        foreach ($storage->files(self::DIRECTORY) as $path) {
            if (str_starts_with(basename($path), 'powercollect-') && $storage->lastModified($path) < $oldest) {
                $storage->delete($path);
                $removed++;
            }
        }

        return $removed;
    }
}
