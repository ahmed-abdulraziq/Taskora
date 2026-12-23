<?php

namespace App\Domain\Erp\Actions;

use App\Domain\Companies\Models\AuditLog;
use App\Domain\Companies\Models\Company;
use App\Domain\Erp\Enums\OvertimeKind;
use App\Domain\Erp\Enums\PayrollStatus;
use App\Domain\Erp\Enums\PayslipLineKind;
use App\Domain\Erp\Models\Advance;
use App\Domain\Erp\Models\AdvanceRepayment;
use App\Domain\Erp\Models\Payroll;
use App\Domain\Erp\Models\Payslip;
use App\Domain\Erp\Models\PayslipLine;
use App\Domain\Erp\Notifications\PayslipReady;
use App\Domain\Erp\Support\Erp;
use App\Domain\Erp\Support\Money;
use App\Domain\TimeTracking\Support\CompanyCalendar;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A month's payroll: started as a draft, corrected by hand where it needs
 * it, approved, then marked as paid.
 *
 * Amounts stay out of the audit log, which Admins read without seeing
 * salaries.
 */
class ManagePayroll
{
    public function __construct(
        private Erp $erp,
        private BuildPayroll $build,
        private ManageAdvance $advances,
        private CompanyCalendar $calendar,
    ) {}

    /**
     * @param  string  $month  Y-m
     */
    public function start(Company $company, User $actor, string $month): Payroll
    {
        if ($month > $this->calendar->today()->format('Y-m')) {
            throw ValidationException::withMessages(['month' => __('erp.errors.payroll_future')]);
        }

        return DB::transaction(function () use ($company, $actor, $month) {
            // One at a time, so two clicks can't start the same month.
            Company::query()->lockForUpdate()->findOrFail($company->id);

            if (Payroll::query()->where('month', '>=', $month.'-01')->where('month', '<', $this->calendar->date($month.'-01')->addDay()->toDateString())->exists()) {
                throw ValidationException::withMessages(['month' => __('erp.errors.payroll_exists')]);
            }

            $payroll = new Payroll([
                'company_id' => $company->id,
                'month' => $month.'-01',
                'status' => PayrollStatus::Draft,
                'currency' => $this->erp->settings($company)->currency,
                'created_by' => $actor->id,
            ]);
            $this->erp->assertPeriodOpen($payroll->lastDay(), 'month');
            $payroll->save();
            $this->build->handle($company, $payroll);

            if (! $payroll->payslips()->exists()) {
                throw ValidationException::withMessages(['month' => __('erp.errors.payroll_empty')]);
            }

            return $payroll;
        });
    }

    public function refresh(Company $company, Payroll $payroll): Payroll
    {
        return DB::transaction(function () use ($company, $payroll) {
            $payroll = $this->locked($payroll, PayrollStatus::Draft);
            $this->build->handle($company, $payroll);

            return $payroll;
        });
    }

    public function delete(Payroll $payroll, User $actor): void
    {
        DB::transaction(function () use ($payroll, $actor) {
            $payroll = $this->locked($payroll, PayrollStatus::Draft);
            $payroll->delete();
            AuditLog::record($actor, 'erp.payroll_deleted', null, $this->details($payroll));
        });
    }

    /**
     * Something this month only: a bonus, or an amount taken off.
     *
     * @param  array<string, mixed>  $data
     */
    public function addLine(Company $company, Payslip $payslip, User $actor, array $data): Payslip
    {
        return $this->change($company, $payslip, $actor, fn (Payslip $slip) => $slip->lines()->create([
            'company_id' => $slip->company_id,
            'kind' => $data['kind'],
            'label' => $data['label'],
            'amount' => Money::round($data['amount']),
        ]));
    }

    public function removeLine(Company $company, Payslip $payslip, PayslipLine $line, User $actor): Payslip
    {
        if (! $line->kind->isManual()) {
            throw ValidationException::withMessages(['payslip' => __('erp.errors.line_not_manual')]);
        }

        return $this->change($company, $payslip, $actor, fn () => $line->delete());
    }

    /**
     * Takes another amount off for advances than their schedule says: less,
     * nothing at all, or null for the schedule again.
     */
    public function setAdvance(Company $company, Payslip $payslip, User $actor, ?string $amount): Payslip
    {
        if ($amount !== null) {
            $open = Advance::query()->where('user_id', $payslip->user_id)->where('status', 'paid')->get()
                ->map(fn (Advance $advance) => Money::minus($advance->amount, $advance->repaid_total));

            if (Money::compare($amount, Money::sum($open)) > 0) {
                throw ValidationException::withMessages(['amount' => __('erp.errors.repaid_too_much')]);
            }
        }

        return $this->change($company, $payslip, $actor, fn (Payslip $slip) => $slip->forceFill(['advance_amount' => $amount === null ? null : Money::round($amount)])->save());
    }

    /**
     * Extra hours this month, by kind. None at all takes the line away.
     *
     * @param  array<string, mixed>  $hours
     */
    public function setOvertime(Company $company, Payslip $payslip, User $actor, array $hours): Payslip
    {
        $clean = [];

        foreach (OvertimeKind::cases() as $kind) {
            if (Money::compare($hours[$kind->value] ?? 0, 0) > 0) {
                $clean[$kind->value] = Money::round($hours[$kind->value]);
            }
        }

        return $this->change($company, $payslip, $actor, fn (Payslip $slip) => $slip->forceFill(['overtime' => $clean ?: null])->save());
    }

    /**
     * Works it out once more first. If anything changed since it was last
     * looked at, that is saved and shown instead of approved.
     *
     * @param  bool  $tell  whether to email people that their payslip is there
     */
    public function approve(Company $company, Payroll $payroll, User $actor, bool $tell = true): Payroll
    {
        [$payroll, $changed] = DB::transaction(function () use ($company, $payroll, $actor) {
            $payroll = $this->locked($payroll, PayrollStatus::Draft);
            $this->erp->assertPeriodOpen($payroll->lastDay(), 'payroll');
            $before = $this->build->fingerprint($payroll);
            $this->build->handle($company, $payroll);

            if ($this->build->fingerprint($payroll) !== $before) {
                return [$payroll, true];
            }

            $payslips = $payroll->payslips()->with('lines')->get();

            if ($payslips->isEmpty()) {
                throw ValidationException::withMessages(['payroll' => __('erp.errors.payroll_empty')]);
            }

            foreach ($payslips as $slip) {
                $blocking = array_intersect(BuildPayroll::BLOCKING, $slip->facts['warnings'] ?? []);

                if ($blocking !== []) {
                    throw ValidationException::withMessages(['payroll' => __('erp.errors.payroll_'.reset($blocking), ['name' => $slip->person_name])]);
                }

                $this->takeAdvances($slip, $payroll, $actor);
            }

            $payroll->forceFill(['status' => PayrollStatus::Approved, 'approved_at' => now(), 'approved_by' => $actor->id])->save();
            AuditLog::record($actor, 'erp.payroll_approved', $payroll, $this->details($payroll));

            return [$payroll, false];
        });

        if ($changed) {
            throw ValidationException::withMessages(['payroll' => __('erp.errors.payroll_changed')]);
        }

        foreach ($tell ? $payroll->payslips()->with('user')->get() : [] as $slip) {
            $slip->user?->notify((new PayslipReady($payroll->month->toDateString(), $company->slug, $company->name))->locale($slip->user->locale ?? $company->locale));
        }

        return $payroll;
    }

    /**
     * Back to a draft before the money goes out, giving the advances back
     * what it took off for them.
     */
    public function reopen(Payroll $payroll, User $actor): Payroll
    {
        return DB::transaction(function () use ($payroll, $actor) {
            $payroll = $this->locked($payroll, PayrollStatus::Approved);
            $this->erp->assertPeriodOpen($payroll->lastDay(), 'payroll');
            $repayments = AdvanceRepayment::query()->whereIn('payslip_id', $payroll->payslips()->reorder()->select('id'))->get();

            foreach ($repayments as $repayment) {
                $advance = Advance::query()->findOrFail($repayment->advance_id);
                $this->advances->removeRepayment($advance, $repayment, $actor, byPayroll: true);
            }

            $payroll->forceFill(['status' => PayrollStatus::Draft, 'approved_at' => null, 'approved_by' => null])->save();
            AuditLog::record($actor, 'erp.payroll_reopened', $payroll, $this->details($payroll));

            return $payroll;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function pay(Payroll $payroll, User $actor, array $data): Payroll
    {
        return DB::transaction(function () use ($payroll, $actor, $data) {
            $payroll = $this->locked($payroll, PayrollStatus::Approved);
            $this->erp->assertPeriodOpen($data['paid_on'], 'paid_on');
            $payroll->forceFill([
                'status' => PayrollStatus::Paid, 'paid_on' => $data['paid_on'], 'method' => $data['method'], 'reference' => $data['reference'] ?? null,
            ])->save();
            AuditLog::record($actor, 'erp.payroll_paid', $payroll, $this->details($payroll));

            return $payroll;
        });
    }

    private function takeAdvances(Payslip $slip, Payroll $payroll, User $actor): void
    {
        foreach ($slip->lines->where('kind', PayslipLineKind::Advance) as $line) {
            $this->advances->repay(Advance::query()->findOrFail($line->advance_id), $actor, [
                'amount' => $line->amount,
                'repaid_on' => $this->calendar->today()->toDateString(),
                'method' => 'salary',
                'note' => __('erp.payroll.of_month', ['month' => $payroll->month->format('Y-m')]),
            ], $slip);
        }
    }

    /**
     * @param  callable(Payslip): mixed  $apply
     */
    private function change(Company $company, Payslip $payslip, User $actor, callable $apply): Payslip
    {
        return DB::transaction(function () use ($company, $payslip, $actor, $apply) {
            $payroll = $this->locked($payslip->payroll()->firstOrFail(), PayrollStatus::Draft);
            $payslip = Payslip::query()->findOrFail($payslip->id);
            $apply($payslip);

            if ($payslip->user_id !== null) {
                $this->build->handle($company, $payroll, $payslip->user_id);
            }

            AuditLog::record($actor, 'erp.payslip_changed', $payslip, ['user_id' => $payslip->user_id, 'month' => $payroll->month->format('Y-m')]);

            return $payslip->refresh();
        });
    }

    private function locked(Payroll $payroll, PayrollStatus $in): Payroll
    {
        $payroll = Payroll::query()->lockForUpdate()->findOrFail($payroll->id);

        if ($payroll->status !== $in) {
            throw ValidationException::withMessages(['payroll' => __('erp.errors.payroll_state')]);
        }

        return $payroll;
    }

    /**
     * @return array<string, mixed>
     */
    private function details(Payroll $payroll): array
    {
        return ['month' => $payroll->month->format('Y-m')];
    }
}
