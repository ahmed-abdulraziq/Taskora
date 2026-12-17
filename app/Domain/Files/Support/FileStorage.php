<?php

namespace App\Domain\Files\Support;

use App\Domain\Files\Models\File;
use App\Domain\Files\Models\FileVersion;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Where file bytes live: the disk in config/taskora.php (local by default,
 * Cloudflare R2 or S3 in production), always private. Every download goes
 * through a link that works for a few minutes only, made after the
 * permission check.
 */
class FileStorage
{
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
        $directory = "companies/{$file->company_id}/files/{$file->id}";
        $name = Str::uuid()->toString().($file->extension ? '.'.$file->extension : '');
        $path = $this->disk()->putFileAs($directory, $upload, $name);

        if ($path === false) {
            throw new RuntimeException('Could not store the upload.');
        }

        return ['disk' => $this->diskName(), 'path' => $path];
    }

    public function delete(FileVersion $version): void
    {
        $this->disk($version->disk)->delete($version->path);
    }

    /**
     * A link to the bytes of one version that expires in a few minutes.
     * Images and PDFs can open in the browser; everything else downloads.
     */
    public function temporaryUrl(FileVersion $version, string $fileName, bool $inline = false): string
    {
        $minutes = (int) config('taskora.files.link_minutes');
        $inline = $inline && in_array($version->mime_type, File::INLINE_TYPES, true);
        $disk = $this->disk($version->disk);

        // Cloud disks (S3, R2) sign their own links. Local disks go through
        // our signed route, which checks the signature and streams the bytes.
        if (config('filesystems.disks.'.$version->disk.'.driver') !== 'local' && $disk->providesTemporaryUrls()) {
            return $disk->temporaryUrl($version->path, now()->addMinutes($minutes), [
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
