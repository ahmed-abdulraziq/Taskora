<?php

namespace App\Domain\Erp\Actions;

use App\Domain\Companies\Models\AuditLog;
use App\Domain\Companies\Models\Company;
use App\Domain\Erp\Enums\AdvanceStatus;
use App\Domain\Erp\Models\Advance;
use App\Domain\Erp\Models\AdvanceRepayment;
use App\Domain\Erp\Models\Payslip;
use App\Domain\Erp\Models\Settlement;
use App\Domain\Erp\Notifications\PeopleRequestReviewed;
use App\Domain\Erp\Notifications\PeopleRequestSent;
use App\Domain\Erp\Support\Erp;
use App\Domain\Erp\Support\Money;
use App\Domain\Erp\Support\People;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * An advance's life: asked for, approved (maybe for less), handed over,
 * then paid back until nothing is left.
 */
class ManageAdvance
{
    public const MAX_INSTALLMENTS = 36;

    public function __construct(private Erp $erp, private People $people) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function request(Company $company, User $user, array $data): Advance
    {
        $advance = Advance::query()->create([
            'company_id' => $company->id,
            'user_id' => $user->id,
            'currency' => $this->erp->settings()->currency,
            'reason' => $data['reason'] ?? null,
            'status' => AdvanceStatus::Submitted,
            ...$this->terms($data),
        ]);
        $params = $this->mail($advance, $user->name);

        foreach ($this->people->reviewersOf($user->id, money: true) as $reviewer) {
            $reviewer->notify((new PeopleRequestSent('advance', $params, $company->slug))->locale($reviewer->locale ?? $company->locale));
        }

        return $advance;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function approve(Advance $advance, User $reviewer, array $data): Advance
    {
        return $this->change($advance, $reviewer, [AdvanceStatus::Submitted], 'erp.advance_approved', 'approved', function (Advance $advance) use ($reviewer, $data) {
            if (Money::compare($data['amount'], $advance->amount) > 0) {
                throw ValidationException::withMessages(['amount' => __('erp.errors.advance_more')]);
            }

            $advance->fill($this->terms($data));
            $advance->forceFill(['status' => AdvanceStatus::Approved, 'reviewed_by' => $reviewer->id, 'reviewed_at' => now()]);
        });
    }

    public function reject(Advance $advance, User $reviewer, string $note): Advance
    {
        return $this->change($advance, $reviewer, [AdvanceStatus::Submitted], null, 'rejected', fn (Advance $advance) => $advance->forceFill([
            'status' => AdvanceStatus::Rejected, 'reviewed_by' => $reviewer->id, 'reviewed_at' => now(), 'review_note' => $note,
        ]));
    }

    /**
     * Before the money is handed over, by its person or whoever runs it.
     */
    public function cancel(Advance $advance, User $actor): Advance
    {
        return $this->change($advance, $actor, [AdvanceStatus::Submitted, AdvanceStatus::Approved], 'erp.advance_cancelled', 'cancelled',
            fn (Advance $advance) => $advance->forceFill(['status' => AdvanceStatus::Cancelled]));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function pay(Advance $advance, User $actor, array $data): Advance
    {
        $this->erp->assertPeriodOpen($data['paid_on'], 'paid_on');

        return $this->change($advance, $actor, [AdvanceStatus::Approved], 'erp.advance_paid', 'paid', fn (Advance $advance) => $advance->forceFill([
            'status' => AdvanceStatus::Paid, 'paid_on' => $data['paid_on'], 'method' => $data['method'], 'reference' => $data['reference'] ?? null,
        ]));
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  Payslip|null  $payslip  the one it came off
     * @param  Settlement|null  $settlement  or the settlement it came off
     */
    public function repay(Advance $advance, User $actor, array $data, ?Payslip $payslip = null, ?Settlement $settlement = null): AdvanceRepayment
    {
        return DB::transaction(function () use ($advance, $actor, $data, $payslip, $settlement) {
            $advance = $this->locked($advance, [AdvanceStatus::Paid]);
            $this->erp->assertPeriodOpen($data['repaid_on'], 'repaid_on');

            if ($advance->paid_on !== null && $data['repaid_on'] < $advance->paid_on->toDateString()) {
                throw ValidationException::withMessages(['repaid_on' => __('erp.errors.repaid_before_paid')]);
            }

            $amount = Money::round($data['amount']);

            if (Money::compare($amount, Money::minus($advance->amount, $advance->repaid_total)) > 0) {
                throw ValidationException::withMessages(['amount' => __('erp.errors.repaid_too_much')]);
            }

            $repayment = AdvanceRepayment::query()->create([
                'company_id' => $advance->company_id,
                'advance_id' => $advance->id,
                'payslip_id' => $payslip?->id,
                'settlement_id' => $settlement?->id,
                'amount' => $amount,
                'repaid_on' => $data['repaid_on'],
                'method' => $data['method'],
                'note' => $data['note'] ?? null,
                'created_by' => $actor->id,
            ]);
            $this->retotal($advance);
            AuditLog::record($actor, 'erp.advance_repaid', $advance, [...$this->details($advance), 'amount' => $amount]);

            return $repayment;
        });
    }

    /**
     * One that came off a payslip or a settlement goes only with it.
     */
    public function removeRepayment(Advance $advance, AdvanceRepayment $repayment, User $actor, bool $byPayroll = false): void
    {
        if (($repayment->payslip_id ?? $repayment->settlement_id) !== null && ! $byPayroll) {
            throw ValidationException::withMessages(['advance' => __('erp.errors.repaid_by_payroll')]);
        }

        DB::transaction(function () use ($advance, $repayment, $actor) {
            $advance = $this->locked($advance, [AdvanceStatus::Paid, AdvanceStatus::Settled]);
            $this->erp->assertPeriodOpen($repayment->repaid_on, 'advance');
            $repayment->delete();
            $this->retotal($advance);
            AuditLog::record($actor, 'erp.advance_repayment_removed', $advance, [...$this->details($advance), 'amount' => $repayment->amount]);
        });
    }

    /**
     * What to pay back each month: equal parts, the last taking what
     * rounding left, and how much of each came back so far.
     *
     * @return list<array{month: string, amount: numeric-string, repaid: numeric-string}>
     */
    public static function schedule(Advance $advance): array
    {
        $cents = (int) Money::of($advance->amount)->multipliedBy(100)->toInt();
        $repaid = (int) Money::of($advance->repaid_total)->multipliedBy(100)->toInt();
        $part = intdiv($cents, $advance->installments);
        $schedule = [];

        for ($i = 0; $i < $advance->installments; $i++) {
            $amount = $i === $advance->installments - 1 ? $cents - $part * $i : $part;
            $covered = min($amount, $repaid);
            $repaid -= $covered;
            $schedule[] = [
                'month' => $advance->first_due_on->addMonthsNoOverflow($i)->format('Y-m'),
                'amount' => Money::round(Money::of($amount)->dividedBy(100, 2)),
                'repaid' => Money::round(Money::of($covered)->dividedBy(100, 2)),
            ];
        }

        return $schedule;
    }

    /**
     * @param  list<AdvanceStatus>  $from
     * @param  callable(Advance): mixed  $apply
     */
    private function change(Advance $advance, User $actor, array $from, ?string $audit, string $outcome, callable $apply): Advance
    {
        $advance = DB::transaction(function () use ($advance, $actor, $from, $audit, $apply) {
            $advance = $this->locked($advance, $from);
            $apply($advance);
            $advance->save();

            if ($audit) {
                AuditLog::record($actor, $audit, $advance, $this->details($advance));
            }

            return $advance;
        });
        $person = $advance->user()->first();

        if ($person && $person->id !== $actor->id) {
            $company = $advance->company()->firstOrFail();
            $person->notify((new PeopleRequestReviewed('advance', $outcome, $this->mail($advance, $actor->name), $outcome === 'rejected' ? $advance->review_note : null, $company->slug))
                ->locale($person->locale ?? $company->locale));
        }

        return $advance;
    }

    /**
     * @param  list<AdvanceStatus>  $in
     */
    private function locked(Advance $advance, array $in): Advance
    {
        $advance = Advance::query()->lockForUpdate()->findOrFail($advance->id);

        if (! in_array($advance->status, $in, true)) {
            throw ValidationException::withMessages(['advance' => __('erp.errors.advance_state')]);
        }

        return $advance;
    }

    private function retotal(Advance $advance): void
    {
        $repaid = Money::sum(AdvanceRepayment::query()->where('advance_id', $advance->id)->pluck('amount'));
        $advance->forceFill([
            'repaid_total' => $repaid,
            'status' => Money::compare($repaid, $advance->amount) >= 0 ? AdvanceStatus::Settled : AdvanceStatus::Paid,
        ])->save();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{amount: numeric-string, installments: int, first_due_on: string}
     */
    private function terms(array $data): array
    {
        return ['amount' => Money::round($data['amount']), 'installments' => (int) $data['installments'], 'first_due_on' => $data['first_month'].'-01'];
    }

    /**
     * @return array<string, string>
     */
    private function mail(Advance $advance, string $by): array
    {
        return ['name' => $by, 'amount' => Money::format($advance->amount, $advance->currency)];
    }

    /**
     * @return array<string, mixed>
     */
    private function details(Advance $advance): array
    {
        return ['user_id' => $advance->user_id, 'amount' => $advance->amount, 'currency' => $advance->currency];
    }
}
