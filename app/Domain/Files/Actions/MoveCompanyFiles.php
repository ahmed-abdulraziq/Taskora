<?php

namespace App\Domain\Files\Actions;

use App\Domain\Companies\Models\AuditLog;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\UsageLimits;
use App\Domain\Files\Jobs\MoveFilesJob;
use App\Domain\Files\Models\StorageConnection;
use App\Domain\Files\Storage\StorageException;
use App\Domain\Files\Support\CompanyFiles;
use App\Domain\Files\Support\FileStorage;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Brings all of a company's files to where its new ones go: its own
 * storage, or back to the platform's. Runs in the background, a batch at
 * a time. Each file is copied, checked and pointed at its new place before
 * the old copy is deleted, so files open all along and stopping half-way
 * loses nothing.
 */
class MoveCompanyFiles
{
    /** A batch longer than this hands over to a new job. */
    private const BATCH_SECONDS = 45;

    /** A move nobody has touched for this long is over (a killed worker). */
    private const STALE_MINUTES = 60;

    public function __construct(private FileStorage $storage, private CompanyFiles $files, private UsageLimits $limits) {}

    public static function key(int $companyId): string
    {
        return 'storage-move:'.$companyId;
    }

    /**
     * The disk files are being moved to, or null when none is moving.
     */
    public static function running(int $companyId): ?string
    {
        $state = Cache::get(self::key($companyId));

        return is_array($state) ? (string) $state['disk'] : null;
    }

    public function start(Company $company, User $actor): void
    {
        $connection = StorageConnection::activeFor($company->id);

        if (! $connection) {
            $room = $this->limits->limitsFor($company)['max_storage_mb'] * 1048576 - $this->limits->storageBytesUsed($company);

            if ($this->files->bytesOutside($company->id) > $room) {
                throw ValidationException::withMessages(['move' => __('storage.errors.no_room')]);
            }
        }

        $disk = $connection ? $connection->disk() : $this->storage->diskName();

        if (! Cache::add(self::key($company->id), ['disk' => $disk, 'skip' => []], now()->addMinutes(self::STALE_MINUTES))) {
            throw ValidationException::withMessages(['move' => __('storage.errors.moving')]);
        }

        AuditLog::record($actor, 'storage.files_moved', $connection, [
            'storage' => $connection ? $connection->provider->label() : (string) config('app.name'),
        ]);
        MoveFilesJob::dispatch($company->id);
    }

    /**
     * Moves files until the batch's time is up.
     *
     * @return bool whether some are left for another batch
     */
    public function batch(Company $company): bool
    {
        $until = now()->addSeconds(self::BATCH_SECONDS);
        $state = Cache::get(self::key($company->id));

        while (is_array($state)) {
            $connection = StorageConnection::activeFor($company->id);
            $disk = $connection ? $connection->disk() : $this->storage->diskName();

            // The company picked another place meanwhile: stop here.
            if ($disk !== $state['disk'] || ! ($file = $this->files->nextElsewhere($company->id, $disk, $state['skip']))) {
                break;
            }

            try {
                $moved = $this->move($company->id, $file, $disk, $connection);
            } catch (StorageException) {
                // Already logged, and the admins told when it needs them.
                // What is left stays where it is until they start it again.
                break;
            }

            if (! $moved) {
                $state['skip'][$file['table']][] = $file['id'];
            }

            Cache::put(self::key($company->id), $state, now()->addMinutes(self::STALE_MINUTES));

            if (now()->gte($until)) {
                return true;
            }
        }

        Cache::forget(self::key($company->id));

        return false;
    }

    /**
     * @param  array{table: string, id: int, disk: string, path: string, size: int, name: string, mime: string|null}  $file
     * @return bool false when the file can't be read whole, and stays
     */
    private function move(int $companyId, array $file, string $disk, ?StorageConnection $connection): bool
    {
        $in = $this->storage->open($file['disk'], $file['path']);
        $copy = tempnam(sys_get_temp_dir(), 'taskora');

        if ($copy === false) {
            throw new RuntimeException('Could not make a temporary file.');
        }

        try {
            $bytes = is_resource($in) ? file_put_contents($copy, $in) : false;

            if (is_resource($in)) {
                fclose($in);
            }

            if ($bytes !== $file['size']) {
                Log::warning('A stored file could not be moved', ['company_id' => $companyId, 'table' => $file['table'], 'id' => $file['id'], 'bytes' => $bytes]);

                return false;
            }

            $path = $connection
                ? $this->storage->sendOrReport($connection, $copy, $file['name'], $file['mime'])
                : $this->storage->takeBack($companyId, $copy, $file['name']);
        } finally {
            @unlink($copy);
        }

        // Deleted while it was being copied: the new copy goes too.
        if ($this->files->moved($companyId, $file['table'], $file['disk'], $file['path'], $disk, $path) === 0) {
            $this->storage->forget($disk, $path);

            return true;
        }

        $this->storage->forget($file['disk'], $file['path']);

        return true;
    }
}
