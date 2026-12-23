<?php

namespace App\Domain\Erp\Support;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\UsageLimits;
use App\Domain\Erp\Models\Expense;
use App\Domain\Files\Support\FileNames;
use App\Domain\Files\Support\FileStorage;
use App\Domain\Files\Support\VirusScan;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The picture or PDF of an expense's receipt. It lives on the files disk,
 * counts towards the company's storage and is scanned like any upload,
 * but isn't in the file manager: only people who see the expense open it.
 */
class ExpenseReceipts
{
    public const MIMES = ['jpg', 'jpeg', 'png', 'webp', 'pdf'];

    public function __construct(private FileStorage $storage, private UsageLimits $limits, private VirusScan $scan) {}

    /**
     * Stores the upload on the expense (not saved yet), and returns the
     * old receipt's place so it can go once the save went through.
     *
     * @return array{disk: string|null, path: string|null}
     */
    public function attach(Expense $expense, UploadedFile $upload): array
    {
        $company = Company::query()->findOrFail($expense->company_id);
        $this->limits->ensureCanStore($company, (int) $upload->getSize(), 'receipt');
        $this->scan->check($upload, 'receipt');

        $old = ['disk' => $expense->receipt_disk, 'path' => $expense->receipt_path];
        $path = $this->storage->disk()->putFile("companies/{$expense->company_id}/erp/receipts", $upload);

        if ($path === false) {
            throw ValidationException::withMessages(['receipt' => __('validation.uploaded', ['attribute' => 'receipt'])]);
        }

        $expense->forceFill([
            'receipt_disk' => $this->storage->diskName(),
            'receipt_path' => $path,
            'receipt_name' => mb_substr(FileNames::clean($upload->getClientOriginalName(), 'receipt'), -200),
            'receipt_mime' => $upload->getMimeType(),
            'receipt_size' => (int) $upload->getSize(),
        ]);

        return $old;
    }

    public function forget(?string $disk, ?string $path): void
    {
        if ($disk && $path) {
            $this->storage->disk($disk)->delete($path);
        }
    }

    public function response(Expense $expense): StreamedResponse
    {
        abort_if($expense->receipt_path === null, 404);
        $disk = $this->storage->disk($expense->receipt_disk);
        abort_unless($disk->exists($expense->receipt_path), 404);
        $name = $expense->receipt_name ?? 'receipt';

        return $disk->response($expense->receipt_path, $name, [
            'Content-Type' => $expense->receipt_mime ?? 'application/octet-stream',
            'Content-Disposition' => $this->storage->disposition($name, true),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=300',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
        ]);
    }
}
