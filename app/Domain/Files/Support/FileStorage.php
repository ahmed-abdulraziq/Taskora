<?php

namespace App\Domain\Files\Support;

use App\Domain\Files\Models\File;
use App\Domain\Files\Models\FileVersion;
use App\Domain\Files\Models\StorageConnection;
use App\Domain\Files\Storage\CompanyStores;
use App\Domain\Files\Storage\StorageException;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\File as HttpFile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Where file bytes live: the disk in config/taskora.php (local by default,
 * Cloudflare R2 or S3 in production), or the company's own storage when it
 * connected one, always private. Every download goes
 * through a link that works for a few minutes only, made after the
 * permission check.
 */
class FileStorage
{
    public function __construct(private CompanyStores $stores) {}

    public function diskName(): string
    {
        return (string) config('taskora.files.disk');
    }

    public function disk(?string $name = null): Filesystem
    {
        return Storage::disk($name ?? $this->diskName());
    }

    /**
     * @return array{disk: string, path: string}
     */
    public function put(File $file, UploadedFile $upload): array
    {
        $name = Str::uuid()->toString().($file->extension ? '.'.$file->extension : '');

        return $this->keep($file->company_id, $upload, "companies/{$file->company_id}/files/{$file->id}", $name, $file->name);
    }

    /**
     * Keeps an upload in the company's own storage when it connected one,
     * or else on the platform's disk.
     *
     * @param  string  $directory  on the platform's disk
     * @param  string  $name  on the platform's disk
     * @param  string  $title  what people call it, for its name in the company's storage
     * @param  string  $field  the form's name for the upload, for its errors
     * @return array{disk: string, path: string}
     */
    public function keep(int $companyId, UploadedFile $upload, string $directory, string $name, string $title, string $field = 'file'): array
    {
        $connection = StorageConnection::activeFor($companyId);

        if (! $connection) {
            $path = $this->disk()->putFileAs($directory, $upload, $name);

            if ($path === false) {
                throw new RuntimeException('Could not store the upload.');
            }

            return ['disk' => $this->diskName(), 'path' => $path];
        }

        try {
            return ['disk' => $connection->disk(), 'path' => $this->sendOrReport($connection, $upload->getPathname(), $title, $upload->getMimeType())];
        } catch (StorageException $e) {
            throw ValidationException::withMessages([$field => __('storage.upload_failed', [
                'service' => $connection->provider->label(),
                'reason' => __('storage.problems.'.$e->reason),
            ])]);
        }
    }

    /**
     * Sends a file on this server to a company's own storage. A failure is
     * logged, and told to the company's admins when it needs them.
     *
     * @return string what finds it again there
     */
    public function sendOrReport(StorageConnection $connection, string $localPath, string $title, ?string $mimeType): string
    {
        try {
            $path = $this->stores->open($connection)->put($localPath, self::outsideName($title), $mimeType ?: 'application/octet-stream');

            if ($path === '') {
                throw new StorageException(StorageException::REJECTED, 'no id for the stored file');
            }
        } catch (StorageException $e) {
            $this->stores->failed($connection, $e);

            throw $e;
        }

        $this->stores->worked($connection);

        return $path;
    }

    /**
     * Puts a file back on the platform's disk from a company's own storage.
     */
    public function takeBack(int $companyId, string $localPath, string $title): string
    {
        $extension = preg_replace('/[^a-z0-9]+/', '', strtolower(pathinfo($title, PATHINFO_EXTENSION)));
        $path = $this->disk()->putFileAs("companies/{$companyId}/files/moved", new HttpFile($localPath), Str::uuid()->toString().($extension ? '.'.$extension : ''));

        return $path === false ? throw new RuntimeException('Could not store the file.') : $path;
    }

    /**
     * Whether files can still be read from a disk: a company's storage may
     * be removed while an upload to it is on its way.
     */
    public function knows(string $disk): bool
    {
        return ! StorageConnection::isCompanyDisk($disk) || $this->connection($disk) !== null;
    }

    /**
     * A name people recognise in their own storage, never taken: letters
     * and digits of any language, spaces, dashes and dots only.
     */
    private static function outsideName(string $title): string
    {
        $stem = preg_replace('/[^\p{L}\p{M}\p{N} _-]+/u', ' ', pathinfo($title, PATHINFO_FILENAME)) ?? '';
        $stem = trim(mb_substr(trim(preg_replace('/\s+/u', ' ', $stem) ?? ''), 0, 60));
        $extension = preg_replace('/[^a-z0-9]+/', '', strtolower(pathinfo($title, PATHINFO_EXTENSION))) ?? '';

        return ($stem !== '' ? $stem.' ' : '').Str::lower(Str::random(12)).($extension !== '' ? '.'.$extension : '');
    }

    /**
     * Opens a stored file, wherever it is, or null when it's gone.
     *
     * @return resource|null
     */
    public function open(string $disk, string $path)
    {
        if (! StorageConnection::isCompanyDisk($disk)) {
            return $this->disk($disk)->readStream($path);
        }

        $connection = $this->connection($disk);

        if (! $connection) {
            return null;
        }

        try {
            return $this->stores->open($connection)->read($path);
        } catch (StorageException $e) {
            if ($e->reason === StorageException::NOT_FOUND) {
                return null;
            }

            $this->stores->failed($connection, $e);

            throw $e;
        }
    }

    public function delete(FileVersion $version): void
    {
        $this->forget($version->disk, $version->path);
    }

    /**
     * Deletes a stored file. When a company's own storage can't be reached
     * the file stays there: nothing here waits for it.
     */
    public function forget(string $disk, string $path): void
    {
        if (! StorageConnection::isCompanyDisk($disk)) {
            $this->disk($disk)->delete($path);

            return;
        }

        $connection = $this->connection($disk);

        try {
            if ($connection) {
                $this->stores->open($connection)->delete($path);
            }
        } catch (StorageException $e) {
            $this->stores->failed($connection, $e);
        }
    }

    /**
     * Sends a stored file to the browser.
     *
     * @param  array<string, string>  $headers
     */
    public function response(string $disk, string $path, string $name, array $headers): StreamedResponse
    {
        if (! StorageConnection::isCompanyDisk($disk)) {
            $from = $this->disk($disk);
            abort_unless($from->exists($path), 404);

            return $from->response($path, $name, $headers);
        }

        try {
            $file = $this->open($disk, $path);
        } catch (StorageException) {
            abort(503, __('storage.unreachable'));
        }

        abort_if($file === null, 404);

        return response()->stream(function () use ($file) {
            fpassthru($file);
            fclose($file);
        }, 200, [...$headers, 'Content-Length' => (string) (fstat($file)['size'] ?? 0)]);
    }

    private function connection(string $disk): ?StorageConnection
    {
        return StorageConnection::withoutGlobalScopes()->find((int) substr($disk, strlen(StorageConnection::DISK_PREFIX)));
    }

    /**
     * A link to the bytes of one version that expires in a few minutes.
     * Images and PDFs can open in the browser; everything else downloads.
     */
    public function temporaryUrl(FileVersion $version, string $fileName, bool $inline = false): string
    {
        $minutes = (int) config('taskora.files.link_minutes');
        $inline = $inline && in_array($version->mime_type, File::INLINE_TYPES, true);
        $platform = ! StorageConnection::isCompanyDisk($version->disk);

        // Cloud disks (S3, R2) sign their own links. Local disks and a
        // company's own storage go through our signed route, which checks
        // the signature and streams the bytes.
        if ($platform && config('filesystems.disks.'.$version->disk.'.driver') !== 'local' && $this->disk($version->disk)->providesTemporaryUrls()) {
            return $this->disk($version->disk)->temporaryUrl($version->path, now()->addMinutes($minutes), [
                'ResponseContentType' => $version->mime_type ?? 'application/octet-stream',
                'ResponseContentDisposition' => $this->disposition($fileName, $inline),
            ]);
        }

        return URL::temporarySignedRoute('files.blob', now()->addMinutes($minutes), [
            'version' => $version->id,
            'inline' => (int) $inline,
            'name' => $fileName,
        ]);
    }

    public function disposition(string $fileName, bool $inline): string
    {
        $fallback = Str::ascii($fileName) ?: 'file';
        $fallback = str_replace(['"', '\\', '/'], '', $fallback);

        return ($inline ? 'inline' : 'attachment').'; filename="'.$fallback.'"; filename*=UTF-8\'\''.rawurlencode($fileName);
    }
}
