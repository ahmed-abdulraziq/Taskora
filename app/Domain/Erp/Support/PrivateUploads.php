<?php

namespace App\Domain\Erp\Support;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\UsageLimits;
use App\Domain\Files\Support\FileNames;
use App\Domain\Files\Support\FileStorage;
use App\Domain\Files\Support\VirusScan;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Pictures and PDFs that belong to an ERP record: receipts and signed
 * contracts. They live on the files disk, count towards the company's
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
     * @param  string  $field  the form's name for it, for its errors
     * @return array{disk: string, path: string, name: string, mime: string|null, size: int}
     */
    public function store(int $companyId, UploadedFile $upload, string $folder, string $field): array
    {
        $company = Company::query()->findOrFail($companyId);
        $this->limits->ensureCanStore($company, (int) $upload->getSize(), $field);
        $this->scan->check($upload, $field);
        $path = $this->storage->disk()->putFile("companies/{$companyId}/erp/{$folder}", $upload);

        if ($path === false) {
            throw ValidationException::withMessages([$field => __('validation.uploaded', ['attribute' => $field])]);
        }

        return [
            'disk' => $this->storage->diskName(),
            'path' => $path,
            'name' => mb_substr(FileNames::clean($upload->getClientOriginalName(), $field), -200),
            'mime' => $upload->getMimeType(),
            'size' => (int) $upload->getSize(),
        ];
    }

    public function forget(?string $disk, ?string $path): void
    {
        if ($disk && $path) {
            $this->storage->disk($disk)->delete($path);
        }
    }

    public function response(?string $disk, ?string $path, string $name, ?string $mime): StreamedResponse
    {
        abort_if($path === null, 404);
        $from = $this->storage->disk($disk);
        abort_unless($from->exists($path), 404);

        return $from->response($path, $name, [
            'Content-Type' => $mime ?? 'application/octet-stream',
            'Content-Disposition' => $this->storage->disposition($name, true),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=300',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
        ]);
    }
}
