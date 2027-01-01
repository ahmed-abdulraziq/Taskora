<?php

namespace App\Domain\Files\Support;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\UsageLimits;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Files that belong to a record: receipts, signed contracts, and what
 * someone outside the company sends from its public pages. They live with the company's files, count towards the company's
 * storage and are scanned like any upload, but aren't in the file manager:
 * only people who see the record open them.
 */
class PrivateUploads
{
    public const MIMES = ['jpg', 'jpeg', 'png', 'webp', 'pdf'];

    public function __construct(private FileStorage $storage, private UsageLimits $limits, private VirusScan $scan) {}

    /**
     * Stores an upload, for the record to keep where it is.
     *
     * @param  string  $folder  under the company's own, like erp/receipts
     * @param  string  $field  the form's name for it, for its errors
     * @return array{disk: string, path: string, name: string, mime: string|null, size: int}
     */
    public function store(int $companyId, UploadedFile $upload, string $folder, string $field): array
    {
        $company = Company::query()->findOrFail($companyId);
        $this->limits->ensureCanStore($company, (int) $upload->getSize(), $field);
        $this->scan->check($upload, $field);
        $name = mb_substr(FileNames::clean($upload->getClientOriginalName(), $field), -200);

        return [
            ...$this->storage->keep($companyId, $upload, "companies/{$companyId}/{$folder}", $upload->hashName(), $name, $field),
            'name' => $name,
            'mime' => $upload->getMimeType(),
            'size' => (int) $upload->getSize(),
        ];
    }

    public function forget(?string $disk, ?string $path): void
    {
        if ($disk && $path) {
            $this->storage->forget($disk, $path);
        }
    }

    public function response(?string $disk, ?string $path, string $name, ?string $mime): StreamedResponse
    {
        abort_if($path === null, 404);

        return $this->storage->response($disk ?? $this->storage->diskName(), $path, $name, [
            'Content-Type' => $mime ?? 'application/octet-stream',
            'Content-Disposition' => $this->storage->disposition($name, true),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=300',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
        ]);
    }
}
