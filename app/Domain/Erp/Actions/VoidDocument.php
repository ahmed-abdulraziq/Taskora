<?php

namespace App\Domain\Erp\Actions;

use App\Domain\Companies\Models\AuditLog;
use App\Domain\Erp\Enums\DocumentStatus;
use App\Domain\Erp\Models\BilledEntry;
use App\Domain\Erp\Models\ErpDocument;
use App\Domain\Erp\Models\Expense;
use App\Domain\Erp\Support\Erp;
use App\Domain\Erp\Support\Money;
use App\Domain\Erp\Support\StockLedger;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cancels an issued document. It stays, with its number and the reason;
 * the hours and expenses on it can be billed again on a new one, and the
 * products on it go back into stock.
 */
class VoidDocument
{
    public function __construct(private Erp $erp, private StockLedger $stock) {}

    public function handle(ErpDocument $document, User $actor, string $reason): ErpDocument
    {
        return DB::transaction(function () use ($document, $actor, $reason) {
            $document = ErpDocument::query()->lockForUpdate()->findOrFail($document->id);

            if ($document->status !== DocumentStatus::Issued) {
                throw ValidationException::withMessages(['document' => __('erp.errors.cannot_void')]);
            }

            if (Money::compare($document->paid_total, 0) > 0) {
                throw ValidationException::withMessages(['document' => __('erp.errors.void_with_payments')]);
            }

            if ($document->issued_on) {
                $this->erp->assertPeriodOpen($document->issued_on, 'document');
            }

            Expense::query()->whereIn('line_id', $document->lines()->reorder()->select('id'))->update(['line_id' => null]);
            BilledEntry::query()->where('document_id', $document->id)->delete();

            $this->stock->unsell($document, $actor);

            $document->forceFill([
                'status' => DocumentStatus::Void,
                'voided_at' => now(),
                'void_reason' => $reason,
            ])->save();

            AuditLog::record($actor, 'erp.document_voided', $document, ['number' => $document->number, 'reason' => $reason]);

            return $document;
        });
    }
}
