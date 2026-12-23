<?php

namespace App\Domain\Erp\Actions;

use App\Domain\Companies\Models\AuditLog;
use App\Domain\Companies\Models\Company;
use App\Domain\Erp\Enums\AdvanceStatus;
use App\Domain\Erp\Enums\LeavingReason;
use App\Domain\Erp\Enums\PayrollStatus;
use App\Domain\Erp\Models\Advance;
use App\Domain\Erp\Models\AdvanceRepayment;
use App\Domain\Erp\Models\Contract;
use App\Domain\Erp\Models\LeaveType;
use App\Domain\Erp\Models\Settlement;
use App\Domain\Erp\Queries\LeaveBalances;
use App\Domain\Erp\Support\Erp;
use App\Domain\Erp\Support\LeaveDays;
use App\Domain\Erp\Support\Money;
use App\Domain\Erp\Support\PayRules;
use App\Domain\Erp\Support\ServiceAward;
use App\Domain\TimeTracking\Support\CompanyCalendar;
use App\Models\User;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Someone's end-of-service settlement: a draft from the contract they left
 * on, approved, then marked as paid. Their last salary stays in payroll.
 *
 * As with payroll, amounts stay out of the audit log.
 */
class ManageSettlement
{
    public function __construct(
        private Erp $erp,
        private ManageAdvance $advances,
        private LeaveBalances $balances,
        private LeaveDays $leave,
        private CompanyCalendar $calendar,
    ) {}

    /**
     * What a new settlement starts from, for the form to show.
     *
     * @return array{service_from: string, left_on: string, leave_days: float, leave_type: string|null, unpaid_days: float}
     */
    public function suggest(Contract $contract): array
    {
        $end = $contract->ends_on ?? $this->calendar->today();
        $from = $this->servedFrom($contract);
        [$left, $type] = $contract->user_id === null ? [0.0, null] : $this->unusedLeave($contract->user_id, $from, $end);

        return [
            'service_from' => $from->toDateString(),
            'left_on' => $end->toDateString(),
            'leave_days' => $left,
            'leave_type' => $type,
            'unpaid_days' => $contract->user_id === null ? 0.0 : $this->unpaidDays($contract->user_id, $from->toDateString(), $end->toDateString()),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(Company $company, Contract $contract, User $actor, array $data): Settlement
    {
        return DB::transaction(function () use ($company, $contract, $actor, $data) {
            $contract = Contract::query()->lockForUpdate()->findOrFail($contract->id);

            if ($contract->ends_on === null || $this->hasLater($contract)) {
                throw ValidationException::withMessages(['contract' => __('erp.errors.settlement_running')]);
            }

            if (Settlement::query()->where('contract_id', $contract->id)->exists()) {
                throw ValidationException::withMessages(['contract' => __('erp.errors.settlement_exists')]);
            }

            $settlement = new Settlement([
                'company_id' => $company->id,
                'contract_id' => $contract->id,
                'user_id' => $contract->user_id,
                'person_name' => $contract->person_name,
                'job_title' => $contract->job_title,
                'status' => PayrollStatus::Draft,
                'currency' => $contract->currency,
                'left_on' => $contract->ends_on->toDateString(),
                'created_by' => $actor->id,
            ]);
            $this->fill($company, $settlement, $data);
            AuditLog::record($actor, 'erp.settlement_started', $settlement, $this->details($settlement));

            return $settlement;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Company $company, Settlement $settlement, array $data): Settlement
    {
        return DB::transaction(function () use ($company, $settlement, $data) {
            $settlement = $this->locked($settlement, PayrollStatus::Draft);
            $this->fill($company, $settlement, $data);

            return $settlement;
        });
    }

    public function delete(Settlement $settlement, User $actor): void
    {
        DB::transaction(function () use ($settlement, $actor) {
            $settlement = $this->locked($settlement, PayrollStatus::Draft);
            $settlement->delete();
            AuditLog::record($actor, 'erp.settlement_deleted', null, $this->details($settlement));
        });
    }

    /**
     * Works it out once more first, and shows it instead of approving when
     * something under it changed.
     */
    public function approve(Company $company, Settlement $settlement, User $actor): Settlement
    {
        [$settlement, $changed] = DB::transaction(function () use ($company, $settlement, $actor) {
            $settlement = $this->locked($settlement, PayrollStatus::Draft);
            $today = $this->calendar->today()->toDateString();
            $this->erp->assertPeriodOpen($today, 'settlement');
            $before = [$settlement->total, $settlement->award, $settlement->advances, $settlement->left_on->toDateString()];
            $this->work($company, $settlement);

            if ($before !== [$settlement->total, $settlement->award, $settlement->advances, $settlement->left_on->toDateString()]) {
                return [$settlement, true];
            }

            if (Money::compare($settlement->total, 0) < 0) {
                throw ValidationException::withMessages(['settlement' => __('erp.errors.settlement_negative')]);
            }

            $left = $settlement->advances;

            foreach ($this->openAdvances($settlement) as $advance) {
                $balance = Money::minus($advance->amount, $advance->repaid_total);
                $part = Money::compare($balance, $left) > 0 ? $left : $balance;

                if (Money::compare($part, 0) > 0) {
                    $this->advances->repay($advance, $actor, [
                        'amount' => $part, 'repaid_on' => max($today, (string) $advance->paid_on?->toDateString()), 'method' => 'salary', 'note' => __('erp.payroll.of_settlement'),
                    ], settlement: $settlement);
                    $left = Money::minus($left, $part);
                }
            }

            $settlement->forceFill(['status' => PayrollStatus::Approved, 'approved_at' => now(), 'approved_by' => $actor->id])->save();
            AuditLog::record($actor, 'erp.settlement_approved', $settlement, $this->details($settlement));

            return [$settlement, false];
        });

        if ($changed) {
            throw ValidationException::withMessages(['settlement' => __('erp.errors.settlement_changed')]);
        }

        return $settlement;
    }

    /**
     * Back to a draft before it's paid, giving the advances back.
     */
    public function reopen(Settlement $settlement, User $actor): Settlement
    {
        return DB::transaction(function () use ($settlement, $actor) {
            $settlement = $this->locked($settlement, PayrollStatus::Approved);

            foreach (AdvanceRepayment::query()->where('settlement_id', $settlement->id)->get() as $repayment) {
                $this->advances->removeRepayment(Advance::query()->findOrFail($repayment->advance_id), $repayment, $actor, byPayroll: true);
            }

            $settlement->forceFill(['status' => PayrollStatus::Draft, 'approved_at' => null, 'approved_by' => null])->save();
            AuditLog::record($actor, 'erp.settlement_reopened', $settlement, $this->details($settlement));

            return $settlement;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function pay(Settlement $settlement, User $actor, array $data): Settlement
    {
        return DB::transaction(function () use ($settlement, $actor, $data) {
            $settlement = $this->locked($settlement, PayrollStatus::Approved);
            $this->erp->assertPeriodOpen($data['paid_on'], 'paid_on');
            $settlement->forceFill([
                'status' => PayrollStatus::Paid, 'paid_on' => $data['paid_on'], 'method' => $data['method'], 'reference' => $data['reference'] ?? null,
            ])->save();
            AuditLog::record($actor, 'erp.settlement_paid', $settlement, $this->details($settlement));

            return $settlement;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function fill(Company $company, Settlement $settlement, array $data): void
    {
        $reason = LeavingReason::from($data['reason']);

        if (! in_array($reason, LeavingReason::of($this->erp->settings($company)->payroll_country), true)) {
            throw ValidationException::withMessages(['reason' => __('erp.errors.unknown_target')]);
        }

        if ($data['service_from'] > $settlement->left_on->toDateString()) {
            throw ValidationException::withMessages(['service_from' => __('erp.errors.service_from')]);
        }

        $settlement->fill([
            'reason' => $reason,
            'service_from' => $data['service_from'],
            'excluded_days' => (int) ($data['excluded_days'] ?? 0),
            'leave_days' => (string) ($data['leave_days'] ?? 0),
            'lines' => array_map(fn (array $line) => ['kind' => $line['kind'], 'label' => $line['label'], 'amount' => Money::round($line['amount'])], array_values($data['lines'] ?? [])),
            'note' => $data['note'] ?? null,
        ]);
        $this->work($company, $settlement);
    }

    private function work(Company $company, Settlement $settlement): void
    {
        $contract = Contract::query()->findOrFail($settlement->contract_id);
        $settings = $this->erp->settings($company);
        $rules = PayRules::for($settings)['service'];

        if ($contract->ends_on) {
            $settlement->left_on = $contract->ends_on;
        }

        $wage = $rules['base'] === 'basic' ? $contract->basic : $contract->gross();
        $served = ServiceAward::length($settlement->service_from, $settlement->left_on, $settlement->excluded_days);
        $award = ServiceAward::work($settlement->reason, $wage, $served['exact'], $rules);
        // A day of leave is worth the whole wage, whatever the award is on.
        $leave = Money::round(Money::of($contract->gross())->multipliedBy(Money::of($settlement->leave_days))->dividedBy(PayRules::LEAVE_BASIS, 8, RoundingMode::HalfUp));
        $lines = collect($settlement->lines ?? []);
        $earned = Money::sum([$award['amount'], $leave, ...$lines->where('kind', 'addition')->pluck('amount')]);
        $left = Money::minus($earned, Money::sum($lines->where('kind', 'deduction')->pluck('amount')));
        $owed = Money::sum($this->openAdvances($settlement)->map(fn (Advance $a) => Money::minus($a->amount, $a->repaid_total)));
        $advances = Money::compare($owed, $left) > 0 ? $left : $owed;
        $advances = Money::compare($advances, 0) > 0 ? $advances : '0.00';

        $settlement->forceFill([
            'wage' => $wage,
            'award' => $award['amount'],
            'leave_pay' => $leave,
            'advances' => $advances,
            'total' => Money::minus($left, $advances),
            'facts' => [
                'years' => $served['years'],
                'days' => $served['days'],
                'months' => $award['months'],
                'percent' => $award['percent'],
                'steps' => $award['steps'],
                // Saudi Arabia's article 88: a week, or two for whoever resigned.
                'due_on' => $settings->payroll_country === 'SA' ? $settlement->left_on->addDays($settlement->reason->isResignation() ? 14 : 7)->toDateString() : null,
                'leave_wage' => $contract->gross(),
                // What they still owe past what this covers.
                'owed' => Money::minus($owed, $advances),
            ],
        ])->save();
    }

    /**
     * @return Collection<int, Advance>
     */
    private function openAdvances(Settlement $settlement): Collection
    {
        return $settlement->user_id === null ? new Collection : Advance::query()
            ->where('user_id', $settlement->user_id)->where('status', AdvanceStatus::Paid)->where('currency', $settlement->currency)
            ->orderBy('paid_on')->orderBy('id')->get();
    }

    /**
     * The first day of the contracts that followed each other with no gap
     * up to this one.
     */
    private function servedFrom(Contract $contract): CarbonImmutable
    {
        $from = $contract->starts_on;

        if ($contract->user_id === null) {
            return $from;
        }

        foreach (Contract::query()->where('user_id', $contract->user_id)->where('starts_on', '<', $from->toDateString())->orderByDesc('starts_on')->get() as $before) {
            if ($before->ends_on === null || $before->ends_on->addDay()->toDateString() < $from->toDateString()) {
                break;
            }

            $from = $before->starts_on;
        }

        return $from;
    }

    /**
     * Days of the yearly leave they earned this year up to their last day
     * and didn't take. Only the first type with a yearly balance: one-off
     * leave, such as for a wedding, isn't paid out.
     *
     * @return array{float, string|null}
     */
    private function unusedLeave(int $userId, CarbonImmutable $from, CarbonImmutable $end): array
    {
        $type = LeaveType::query()->where('paid', true)->whereNotNull('yearly_days')->whereNull('parent_id')->whereNull('archived_at')->orderBy('id')->first();
        $balance = $type ? $this->balances->for([$userId], $end->year)[$userId][$type->id] : null;

        if (! $type || ! $balance || $balance['yearly'] === null) {
            return [0.0, null];
        }

        $first = max($from->toDateString(), $end->startOfYear()->toDateString());
        $worked = (int) round(CarbonImmutable::parse($first, 'UTC')->diffInDays(CarbonImmutable::parse($end->toDateString(), 'UTC'))) + 1;
        $earned = $balance['yearly'] * $worked / $end->daysInYear;

        return [max(0.0, round($earned + $balance['adjustment'] - $balance['used'], 2)), $type->name];
    }

    private function unpaidDays(int $userId, string $from, string $to): float
    {
        return (int) $this->leave->between($from, $to, [$userId])
            ->join('erp_leave_types as t', 't.id', '=', 'r.leave_type_id')
            ->where('r.status', 'approved')->where('t.paid', false)->sum('d.halves') / 2;
    }

    private function hasLater(Contract $contract): bool
    {
        return $contract->user_id !== null && Contract::query()->where('user_id', $contract->user_id)->whereKeyNot($contract->id)
            ->where('starts_on', '>', $contract->starts_on->toDateString())->exists();
    }

    private function locked(Settlement $settlement, PayrollStatus $in): Settlement
    {
        $settlement = Settlement::query()->lockForUpdate()->findOrFail($settlement->id);

        if ($settlement->status !== $in) {
            throw ValidationException::withMessages(['settlement' => __('erp.errors.settlement_state')]);
        }

        return $settlement;
    }

    /**
     * @return array<string, mixed>
     */
    private function details(Settlement $settlement): array
    {
        return ['name' => $settlement->person_name, 'to' => $settlement->left_on->toDateString()];
    }
}
