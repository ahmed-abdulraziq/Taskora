<?php

namespace App\Domain\Erp\Actions;

use App\Domain\Companies\Models\AuditLog;
use App\Domain\Erp\Enums\DocumentStatus;
use App\Domain\Erp\Models\ErpDocument;
use App\Domain\Erp\Models\ErpPayment;
use App\Domain\Erp\Support\Erp;
use App\Domain\Erp\Support\Money;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Writes down what a client paid towards a statement, up to what is left
 * on it, or takes a payment back that was written by mistake.
 */
class RecordPayment
{
    public function __construct(private Erp $erp) {}

    /**
     * @param  array{amount: string|int|float, paid_on: string, method: string, reference?: string|null}  $data
     */
    public function handle(ErpDocument $document, User $actor, array $data): ErpPayment
    {
        return DB::transaction(function () use ($document, $actor, $data) {
            $document = ErpDocument::query()->lockForUpdate()->findOrFail($document->id);

            if ($document->isQuote() || $document->status !== DocumentStatus::Issued) {
                throw ValidationException::withMessages(['amount' => __('erp.errors.not_payable')]);
            }

            $this->erp->assertPeriodOpen($data['paid_on'], 'paid_on');
            $amount = Money::round($data['amount']);

            if (Money::compare($amount, Money::minus($document->total, $document->paid_total)) > 0) {
                throw ValidationException::withMessages(['amount' => __('erp.errors.overpaid')]);
            }

            $payment = $document->payments()->create([
                'company_id' => $document->company_id,
                'amount' => $amount,
                'paid_on' => $data['paid_on'],
                'method' => $data['method'],
                'reference' => $data['reference'] ?? null,
                'created_by' => $actor->id,
            ]);
            $this->retotal($document);
            AuditLog::record($actor, 'erp.payment_recorded', $document, ['number' => $document->number, 'amount' => $amount, 'currency' => $document->currency]);

            return $payment;
        });
    }

    public function remove(ErpDocument $document, ErpPayment $payment, User $actor): void
    {
        DB::transaction(function () use ($document, $payment, $actor) {
            $document = ErpDocument::query()->lockForUpdate()->findOrFail($document->id);
            $this->erp->assertPeriodOpen($payment->paid_on, 'paid_on');
            $payment->delete();
            $this->retotal($document);
            AuditLog::record($actor, 'erp.payment_removed', $document, ['number' => $document->number, 'amount' => $payment->amount, 'currency' => $document->currency]);
        });
    }

    private function retotal(ErpDocument $document): void
    {
        $document->forceFill(['paid_total' => Money::sum(ErpPayment::query()->where('document_id', $document->id)->pluck('amount'))])->save();
    }
}
