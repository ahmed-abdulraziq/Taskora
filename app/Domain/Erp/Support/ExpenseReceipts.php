<?php

namespace App\Domain\Erp\Support;

use App\Domain\Erp\Models\Expense;
use App\Domain\Files\Support\PrivateUploads;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The picture or PDF of an expense's receipt.
 */
class ExpenseReceipts
{
    public const MIMES = PrivateUploads::MIMES;

    public function __construct(private PrivateUploads $uploads) {}

    /**
     * Stores the upload on the expense (not saved yet), and returns the
     * old receipt's place so it can go once the save went through.
     *
     * @return array{disk: string|null, path: string|null}
     */
    public function attach(Expense $expense, UploadedFile $upload): array
    {
        $old = ['disk' => $expense->receipt_disk, 'path' => $expense->receipt_path];

        foreach ($this->uploads->store($expense->company_id, $upload, 'erp/receipts', 'receipt') as $key => $value) {
            $expense->setAttribute('receipt_'.$key, $value);
        }

        return $old;
    }

    public function forget(?string $disk, ?string $path): void
    {
        $this->uploads->forget($disk, $path);
    }

    public function response(Expense $expense): StreamedResponse
    {
        return $this->uploads->response($expense->receipt_disk, $expense->receipt_path, $expense->receipt_name ?? 'receipt', $expense->receipt_mime);
    }
}
