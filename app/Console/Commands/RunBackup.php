<?php

namespace App\Console\Commands;

use App\Console\Concerns\RunsInEveryTenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\Local\LocalFilesystemAdapter;
use Phar;
use PharData;
use RuntimeException;
use Throwable;

class RunBackup extends Command
{
    use RunsInEveryTenant;

    /** Where the backups are kept, on the local disk (and on the off-server one). */
    public const DIRECTORY = 'backups';

    /** The parts of one backup, by their file names (the stamp is the first group); backup:restore finds them by these. */
    public const PARTS = [
        'database' => '/^powercollect-(\d{8}-\d{6})-database\.(sqlite|sql)\.gz$/',
        'files' => '/^powercollect-(\d{8}-\d{6})-files\.tar\.gz$/',
        'public-files' => '/^powercollect-(\d{8}-\d{6})-public-files\.tar\.gz$/',
    ];

    protected $signature = 'backup:run
        {--keep= : Days to keep older backups (default: BACKUP_KEEP_DAYS, 14)}
        {--no-upload : Keep the backup on this server only, even when an off-server disk is set}';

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
            $made = tenancy()->initialized
                ? [$this->backUpDatabase($work, $stamp), $this->backUpFiles($work, $stamp), $this->backUpFiles($work, $stamp, 'public')]
                : [$this->backUpDatabase($work, $stamp)];

            foreach ($made as $file) {
                self::verify($file);
                $this->components->twoColumnDetail(basename($file), number_format(filesize($file) / 1024, 1).' KB — checked');
            }

            $this->store($made, 'local');
            $disk = $this->option('no-upload') ? null : config('powercollect.backup.disk');

            if ($disk !== null && $disk !== '') {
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
     * A mysqldump of the database, gzipped. The password goes to the tool
     * in its environment, so it is never in the process list.
     *
     * @param  array<string, mixed>  $settings
     */
    private function dumpMysql(array $settings, string $directory, string $stamp): string
    {
        $dump = "{$directory}/powercollect-{$stamp}-database.sql";
        $result = Process::timeout(3600)->env(['MYSQL_PWD' => (string) $settings['password']])->run([
            'mysqldump',
            ...self::mysqlServer($settings),
            '--single-transaction',
            '--quick',
            '--routines',
            '--triggers',
            '--no-tablespaces',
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
     * Archive a disk (all but its backups), keeping private and public
     * restore paths separate. A disk on this server is archived where it
     * is; any other (a bucket) is first copied into the working folder.
     */
    private function backUpFiles(string $directory, string $stamp, string $sourceDisk = 'local'): string
    {
        $source = Storage::disk($sourceDisk);
        $suffix = $sourceDisk === 'local' ? 'files' : 'public-files';
        $tar = "{$directory}/powercollect-{$stamp}-{$suffix}.tar";
        $archive = new PharData($tar);

        if ($source->getAdapter() instanceof LocalFilesystemAdapter) {
            if (! $source->exists('/')) {
                $source->makeDirectory('/');
            }
            $archive->buildFromDirectory(rtrim($source->path(''), '/'), '#^(?!.*/'.self::DIRECTORY.'(/|$)).*$#');
        } else {
            // Buffered, the archive is written once at the end rather than again after every file.
            $archive->startBuffering();
            foreach ($source->allFiles() as $path) {
                if (! str_starts_with($path, self::DIRECTORY.'/')) {
                    $archive->addFromString($path, (string) $source->get($path));
                }
            }
            $archive->stopBuffering();
        }

        if (count($archive) === 0) {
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
     * The server and user options of the mysql tools (mysqldump, mysql) for
     * a connection; its password goes in their environment (MYSQL_PWD),
     * never on the command line.
     *
     * @param  array<string, mixed>  $settings
     * @return list<string>
     */
    public static function mysqlServer(array $settings): array
    {
        $socket = $settings['unix_socket'] ?? null;

        return [
            ...(filled($socket) ? ['--socket='.$socket] : ['--host='.$settings['host'], '--port='.$settings['port']]),
            '--user='.$settings['username'],
        ];
    }

    /** Open the file again: an archive lists its entries, a dump reaches its end marker or a SQLite snapshot passes its integrity check. */
    public static function verify(string $file): void
    {
        if (str_ends_with($file, '-files.tar.gz')) {
            if (self::countArchiveEntries($file) === 0) {
                throw new RuntimeException(basename($file).' has nothing in it.');
            }

            return;
        }

        $plain = tempnam(sys_get_temp_dir(), 'backup-check-');

        try {
            $input = gzopen($file, 'rb');
            $output = fopen($plain, 'w');

            while (! gzeof($input)) {
                fwrite($output, gzread($input, 1024 * 1024));
            }

            gzclose($input);
            fclose($output);

            if (str_contains($file, '.sqlite')) {
                $snapshot = new \PDO('sqlite:'.$plain);
                $verdict = $snapshot->query('PRAGMA integrity_check')->fetchColumn();

                if ($verdict !== 'ok') {
                    throw new RuntimeException(basename($file)." failed its integrity check: {$verdict}");
                }

                return;
            }

            $tail = (string) file_get_contents($plain, false, null, max(0, filesize($plain) - 512));

            if (! str_contains($tail, 'Dump completed')) {
                throw new RuntimeException(basename($file).' is cut short: it does not end with the dump marker.');
            }
        } finally {
            File::delete($plain);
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
