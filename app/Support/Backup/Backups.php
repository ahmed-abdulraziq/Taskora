<?php

namespace App\Support\Backup;

use App\Domain\Files\Support\FileStorage;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Backups of the database and the stored files (H15).
 *
 * Each one is a ZIP on the backups disk (TASKORA_BACKUP_DISK) with
 * manifest.json, the database dump, and the files of the files and public
 * disks when they're on this server (a bucket keeps its own copies: turn
 * on versioning). With TASKORA_BACKUP_PASSWORD, that ZIP goes inside one
 * encrypted with AES-256, so even the file names stay private.
 *
 * Restoring puts the database back as it was and the files with it, then
 * compares each table's rows with the counts taken at backup time.
 */
class Backups
{
    public const PREFIX = 'taskora-backup-';

    /** The one entry of an encrypted backup. */
    private const LOCKED = 'backup.zip';

    private const FORMAT = 1;

    public function __construct(private DatabaseDump $database, private FileStorage $storage) {}

    /**
     * Makes a backup.
     *
     * @return string its name on the backups disk
     */
    public function create(): string
    {
        $work = storage_path('app/backup-'.Str::random(16));
        File::ensureDirectoryExists($work);

        try {
            $dump = $this->database->dump($work);
            $manifest = [
                'format' => self::FORMAT,
                'app' => config('app.name'),
                'url' => config('app.url'),
                'created_at' => now()->toIso8601String(),
                'database' => [
                    'driver' => $this->database->driver(),
                    'file' => $dump,
                    'migration' => $this->database->lastMigration(),
                    'tables' => $this->database->counts(),
                ],
                'disks' => [],
            ];

            $zip = $this->openNew($work.'/backup.zip');
            $zip->addFile($work.'/'.$dump, $dump);

            foreach ($this->fileDisks() as $key => $disk) {
                $manifest['disks'][$key] = $this->addDisk($zip, $key, $disk);
            }

            $zip->addFromString('manifest.json', (string) json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
            $this->close($zip);

            $name = self::PREFIX.now()->format('Y-m-d-His').'.zip';
            $this->upload($this->lock($work.'/backup.zip', $work), $name);

            return $name;
        } finally {
            File::deleteDirectory($work);
        }
    }

    /**
     * The backups on the backups disk, newest first.
     *
     * @return array<int, array{name: string, size: int, created_at: Carbon}>
     */
    public function all(): array
    {
        $disk = $this->disk();

        return collect($disk->files())
            ->filter(fn (string $path) => str_starts_with($path, self::PREFIX) && str_ends_with($path, '.zip'))
            ->sortDesc()
            ->map(fn (string $path) => [
                'name' => $path,
                'size' => $disk->size($path),
                'created_at' => Carbon::createFromTimestamp($disk->lastModified($path)),
            ])
            ->values()
            ->all();
    }

    /**
     * Deletes backups older than TASKORA_BACKUP_KEEP_DAYS, always keeping
     * the newest.
     *
     * @return int how many it deleted
     */
    public function prune(): int
    {
        $before = now()->subDays(max(1, (int) config('taskora.backup.keep_days', 14)));
        $removed = 0;

        foreach (array_slice($this->all(), 1) as $backup) {
            if ($backup['created_at']->lt($before) && $this->disk()->delete($backup['name'])) {
                $removed++;
            }
        }

        return $removed;
    }

    /**
     * Puts a backup back: the whole database as it was, and its files.
     * Files stored since stay where they are.
     *
     * @return array{created_at: string, differences: array<string, array{0: int|null, 1: int|null}>}
     */
    public function restore(string $name, bool $withFiles = true): array
    {
        $work = storage_path('app/restore-'.Str::random(16));
        File::ensureDirectoryExists($work);

        try {
            $zip = $this->openBackup($name, $work);
            $manifest = json_decode((string) $zip->getFromName('manifest.json'), true);

            if (! is_array($manifest) || ($manifest['format'] ?? null) !== self::FORMAT) {
                throw new RuntimeException("{$name} is not a Taskora backup.");
            }

            $database = (array) $manifest['database'];
            $file = (string) ($database['file'] ?? '');
            $from = (string) ($database['driver'] ?? '');

            if (! in_array($file, ['database.sql', 'database.sqlite'], true)) {
                throw new RuntimeException("{$name} has no database dump.");
            }

            if ($this->family($from) !== $this->family($this->database->driver())) {
                throw new RuntimeException("{$name} is a {$from} backup; this app runs on {$this->database->driver()}.");
            }

            if (! $zip->extractTo($work, $file)) {
                throw new RuntimeException("Could not read the database dump from {$name}.");
            }

            $this->database->load($work.'/'.$file);

            if ($withFiles) {
                $this->restoreDisks($zip);
            }

            $zip->close();

            /** @var array<string, int> $counts */
            $counts = (array) ($database['tables'] ?? []);

            return [
                'created_at' => (string) ($manifest['created_at'] ?? ''),
                'differences' => $this->compare($counts, $this->database->counts()),
            ];
        } finally {
            File::deleteDirectory($work);
        }
    }

    /**
     * The disks whose files a backup holds, by their name in it.
     *
     * @return array<string, string>
     */
    private function fileDisks(): array
    {
        return ['files' => $this->storage->diskName(), 'public' => 'public'];
    }

    /**
     * Adds a disk's files when they're on this server.
     *
     * @return array{disk: string, included: bool, files: int}
     */
    private function addDisk(ZipArchive $zip, string $key, string $name): array
    {
        if (config("filesystems.disks.{$name}.driver") !== 'local') {
            return ['disk' => $name, 'included' => false, 'files' => 0];
        }

        $disk = Storage::disk($name);
        $count = 0;

        foreach ($disk->allFiles() as $path) {
            if ($this->skipped($path)) {
                continue;
            }

            $zip->addFile($disk->path($path), 'disks/'.$key.'/'.$path);
            $count++;
        }

        return ['disk' => $name, 'included' => true, 'files' => $count];
    }

    /**
     * What a backup leaves out: exports and their work folders (made again
     * on request), health probes, and backups kept on the same disk.
     */
    private function skipped(string $path): bool
    {
        return str_starts_with($path, 'exports/')
            || str_starts_with($path, 'export-')
            || str_starts_with($path, 'health/')
            || str_starts_with($path, self::PREFIX)
            || basename($path) === '.gitignore';
    }

    private function restoreDisks(ZipArchive $zip): void
    {
        $disks = $this->fileDisks();

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = (string) $zip->getNameIndex($i);

            if (! preg_match('#^disks/([a-z]+)/(.+[^/])$#', $entry, $match) || ! isset($disks[$match[1]])) {
                continue;
            }

            $stream = $zip->getStream($entry);

            if ($stream === false) {
                throw new RuntimeException("Could not read {$entry} from the backup.");
            }

            try {
                if (! Storage::disk($disks[$match[1]])->writeStream($match[2], $stream)) {
                    throw new RuntimeException("Could not put {$match[2]} back on the \"{$disks[$match[1]]}\" disk.");
                }
            } finally {
                fclose($stream);
            }
        }
    }

    /**
     * Wraps the backup in a ZIP encrypted with the password, when one is
     * set.
     *
     * @return string the file to upload
     */
    private function lock(string $path, string $work): string
    {
        $password = (string) config('taskora.backup.password');

        if ($password === '') {
            return $path;
        }

        if (! ZipArchive::isEncryptionMethodSupported(ZipArchive::EM_AES_256)) {
            throw new RuntimeException('This PHP cannot encrypt ZIPs with AES-256: update libzip, or leave TASKORA_BACKUP_PASSWORD empty.');
        }

        $zip = $this->openNew($work.'/locked.zip');
        $zip->addFile($path, self::LOCKED);
        $zip->setCompressionName(self::LOCKED, ZipArchive::CM_STORE);
        $zip->setEncryptionName(self::LOCKED, ZipArchive::EM_AES_256, $password);
        $this->close($zip);

        return $work.'/locked.zip';
    }

    /**
     * Downloads a backup and opens it, unlocking it with the password when
     * it's encrypted.
     */
    private function openBackup(string $name, string $work): ZipArchive
    {
        $local = $work.'/download.zip';
        $in = $this->disk()->readStream($name);

        if (! is_resource($in)) {
            throw new RuntimeException("There is no backup called {$name}.");
        }

        $out = fopen($local, 'wb');

        if ($out === false) {
            throw new RuntimeException('Could not download the backup.');
        }

        stream_copy_to_stream($in, $out);
        fclose($in);
        fclose($out);

        $zip = new ZipArchive;

        if ($zip->open($local) !== true) {
            throw new RuntimeException("{$name} is not a readable ZIP.");
        }

        if ($zip->locateName(self::LOCKED) === false) {
            return $zip;
        }

        $password = (string) config('taskora.backup.password');

        if ($password === '') {
            throw new RuntimeException("{$name} is encrypted: set TASKORA_BACKUP_PASSWORD to the password it was made with.");
        }

        $zip->setPassword($password);

        if (! $zip->extractTo($work.'/unlocked', self::LOCKED)) {
            throw new RuntimeException("Could not open {$name}: is TASKORA_BACKUP_PASSWORD the password it was made with?");
        }

        $zip->close();
        $inner = new ZipArchive;

        if ($inner->open($work.'/unlocked/'.self::LOCKED) !== true) {
            throw new RuntimeException("Could not open {$name}: is TASKORA_BACKUP_PASSWORD the password it was made with?");
        }

        return $inner;
    }

    private function upload(string $path, string $name): void
    {
        $stream = fopen($path, 'rb');

        try {
            if ($stream === false || ! $this->disk()->writeStream($name, $stream)) {
                throw new RuntimeException('Could not store the backup on the "'.config('taskora.backup.disk').'" disk.');
            }
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    private function openNew(string $path): ZipArchive
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not start the backup archive.');
        }

        return $zip;
    }

    private function close(ZipArchive $zip): void
    {
        if (! $zip->close()) {
            throw new RuntimeException('Could not write the backup archive: is the disk full?');
        }
    }

    /**
     * MySQL and MariaDB dumps load into either.
     */
    private function family(string $driver): string
    {
        return $driver === 'mariadb' ? 'mysql' : $driver;
    }

    /**
     * The tables whose rows differ: [in the backup, now].
     *
     * @param  array<string, int>  $before
     * @param  array<string, int>  $after
     * @return array<string, array{0: int|null, 1: int|null}>
     */
    private function compare(array $before, array $after): array
    {
        $differences = [];

        foreach (array_unique([...array_keys($before), ...array_keys($after)]) as $table) {
            if (($before[$table] ?? null) !== ($after[$table] ?? null)) {
                $differences[$table] = [$before[$table] ?? null, $after[$table] ?? null];
            }
        }

        return $differences;
    }

    private function disk(): Filesystem
    {
        return Storage::disk((string) config('taskora.backup.disk', 'backups'));
    }
}
