<?php

namespace App\Domain\Erp\Actions;

use App\Domain\Calendar\Support\WorkHours;
use App\Domain\Companies\Enums\MemberStatus;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Membership;
use App\Domain\Erp\Enums\AdvanceStatus;
use App\Domain\Erp\Enums\LeaveStatus;
use App\Domain\Erp\Enums\PayrollScheme;
use App\Domain\Erp\Enums\PayslipLineKind as Kind;
use App\Domain\Erp\Models\Advance;
use App\Domain\Erp\Models\Contract;
use App\Domain\Erp\Models\ErpSettings;
use App\Domain\Erp\Models\LeaveType;
use App\Domain\Erp\Models\Payroll;
use App\Domain\Erp\Models\PayrollRate;
use App\Domain\Erp\Models\Payslip;
use App\Domain\Erp\Models\PayslipLine;
use App\Domain\Erp\Queries\AttendanceSheet;
use App\Domain\Erp\Support\Erp;
use App\Domain\Erp\Support\LeaveDays;
use App\Domain\Erp\Support\Money;
use App\Domain\Erp\Support\PayrollMath;
use App\Domain\Erp\Support\PayRules;
use App\Domain\TimeTracking\Support\CompanyCalendar;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Collection;

/**
 * Works a draft payroll out from the month's contracts, attendance, unpaid
 * leave, advances and rates. What was written by hand stays.
 *
 * In order: the contract's parts for the days it covers, overtime and
 * what was added; less absence and leave that isn't paid in full, insurance, tax on what is left
 * after both, what was taken off by hand, and last the advances, which
 * never take more than there is.
 */
class BuildPayroll
{
    /** What an approval waits for. */
    public const BLOCKING = ['no_rate', 'negative'];

    /** Seconds past a day's end that are worth pointing out. */
    private const EXTRA_FROM = 1800;

    public function __construct(
        private Erp $erp,
        private CompanyCalendar $calendar,
        private AttendanceSheet $sheet,
        private LeaveDays $leave,
        private WorkHours $hours,
    ) {}

    /**
     * Call it inside a transaction, on a draft.
     *
     * @param  int|null  $onlyUserId  just this person's payslip
     */
    public function handle(Company $company, Payroll $payroll, ?int $onlyUserId = null): void
    {
        $settings = $this->erp->settings($company);
        $first = $payroll->month->toDateString();
        $last = $payroll->lastDay()->toDateString();
        $contracts = Contract::query()->whereNotNull('user_id')
            ->when($onlyUserId, fn ($q) => $q->where('user_id', $onlyUserId))
            // SQLite keeps a time on some dates, so the end is the day after.
            ->where('starts_on', '<', $payroll->lastDay()->addDay()->toDateString())
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $first))
            ->with('user:id,name')->orderBy('starts_on')->get()
            ->groupBy('user_id');
        /** @var list<int> $ids */
        $ids = $contracts->keys()->map(fn ($id) => (int) $id)->all();
        $members = Membership::query()->where('company_id', $company->id)->whereIn('user_id', $ids)->get()->keyBy('user_id');
        $absent = $this->absences($company, $payroll, $settings, $members);
        $unpaid = $this->unpaidLeave($first, $last, $ids);
        $sick = $this->reducedLeave($first, $last, $ids);
        $hours = $this->hours->for($company);
        $rates = $this->rates($last);
        $advances = Advance::query()->whereIn('user_id', $ids)->where('status', AdvanceStatus::Paid)->where('currency', $payroll->currency)
            ->orderBy('paid_on')->orderBy('id')->get()->groupBy('user_id');

        if ($onlyUserId === null) {
            Payslip::query()->where('payroll_id', $payroll->id)
                ->where(fn ($q) => $q->whereNull('user_id')->orWhereNotIn('user_id', $ids))->delete();
        }

        foreach ($contracts as $userId => $own) {
            $slip = Payslip::query()->firstOrNew(['payroll_id' => $payroll->id, 'user_id' => $userId], ['company_id' => $company->id, 'person_name' => $own[0]->person_name]);
            $this->slip($slip, $payroll, $settings, $own, [
                'days' => $absent[$userId] ?? null,
                'unpaid' => $unpaid[$userId] ?? [],
                'reduced' => $sick[$userId] ?? [],
                'extra' => $this->extraHours($absent[$userId] ?? [], $hours),
                'active' => ($members[$userId] ?? null)?->status === MemberStatus::Active,
            ], $rates, $advances->get($userId, new Collection)->values());
        }

        $this->total($payroll);
        $payroll->forceFill(['counted_to' => $this->countedTo($payroll, $settings)])->save();
    }

    /**
     * Every line's person, kind and amount, to tell whether working it
     * out again changed anything.
     */
    public function fingerprint(Payroll $payroll): string
    {
        return PayslipLine::query()
            ->join('erp_payslips', 'erp_payslips.id', '=', 'erp_payslip_lines.payslip_id')
            ->where('erp_payslips.payroll_id', $payroll->id)
            ->get(['erp_payslips.user_id', 'erp_payslip_lines.kind', 'erp_payslip_lines.amount', 'erp_payslip_lines.advance_id', 'erp_payslip_lines.label'])
            ->map(fn (PayslipLine $line) => implode('|', [$line->getAttribute('user_id'), $line->kind->value, $line->amount, $line->advance_id, $line->label]))
            ->sort()->implode("\n");
    }

    /**
     * @param  Collection<int, Contract>  $contracts
     * @param  array{days: list<array<string, mixed>>|null, unpaid: array<string, int>, reduced: array<string, list<array{percent: string, halves: int}>>, extra: array{day: float, rest: float}|null, active: bool}  $month
     * @param  array<string, array<string, mixed>>  $rates
     * @param  Collection<int, Advance>  $advances
     */
    private function slip(Payslip $slip, Payroll $payroll, ErpSettings $settings, Collection $contracts, array $month, array $rates, Collection $advances): void
    {
        $basis = $settings->payroll_day_basis === 'calendar' ? $payroll->month->daysInMonth : 30;
        $segments = PayrollMath::segments($contracts, $payroll->month, $basis);
        $contract = $segments[count($segments) - 1]['contract'];
        $slip->fill(['person_name' => $contract->user->name ?? $contract->person_name, 'job_title' => $contract->job_title]);
        $slip->save();
        $manual = $slip->lines()->get()->filter(fn (PayslipLine $line) => $line->kind->isManual());
        $warnings = $month['active'] ? [] : ['inactive'];
        /** @var list<array{kind: Kind, amount: numeric-string, advance_id?: int}> $lines */
        $lines = [];

        foreach (Contract::PARTS as $part) {
            $amount = BigDecimal::zero();

            foreach ($segments as $segment) {
                $amount = $amount->plus(PayrollMath::share($segment['contract']->{$part}, $segment['days'], $basis));
            }

            $lines[] = ['kind' => Kind::from($part), 'amount' => Money::round($amount)];
        }

        $pay = Money::sum(array_column($lines, 'amount'));
        $overtime = $slip->overtime ? PayrollMath::overtime($contract, $slip->overtime, PayRules::for($settings)['overtime'], $basis) : '0.00';
        $lines[] = ['kind' => Kind::Overtime, 'amount' => $overtime];
        $added = Money::sum([$overtime, ...$manual->where('kind', Kind::Addition)->pluck('amount')]);

        // Days away, each at the pay of the contract it falls in.
        [$absentDays, $absence] = $this->away($segments, $this->absentDays($month['days'] ?? []), $basis);
        [$unpaidDays, $unpaid] = $this->away($segments, array_map(fn (int $halves) => $halves / 2, $month['unpaid']), $basis);
        $unpaid = $this->atMost($unpaid, $pay);
        [$reducedDays, $reduced] = $this->reduced($segments, $month['reduced'], $basis);
        $reduced = $this->atMost($reduced, Money::minus($pay, $unpaid));
        $absence = $settings->payroll_deducts_absence ? $this->atMost($absence, Money::minus($pay, Money::sum([$unpaid, $reduced]))) : '0.00';
        $lines[] = ['kind' => Kind::Absence, 'amount' => $absence];
        $lines[] = ['kind' => Kind::UnpaidLeave, 'amount' => $unpaid];
        $lines[] = ['kind' => Kind::SickLeave, 'amount' => $reduced];
        $earned = Money::minus(Money::sum([$pay, $added]), Money::sum([$absence, $unpaid, $reduced]));

        $insured = null;
        $wage = null;
        $own = '0.00';
        $rate = $contract->insurance ? $rates[$contract->insurance->value] ?? null : null;

        if ($contract->insurance && ! $rate) {
            $warnings[] = 'no_rate';
        } elseif ($rate) {
            $wage = PayrollMath::insuredWage($contract, $rate);
            $share = PayrollMath::insuredShare($rate, $segments, $basis);
            $own = PayrollMath::insurance($wage, (string) $rate['employee'], $share);
            $insured = ['scheme' => $contract->insurance->value, 'employee' => (string) $rate['employee'], 'employer' => (string) $rate['employer']];
            $lines[] = ['kind' => Kind::Insurance, 'amount' => $own];
            $lines[] = ['kind' => Kind::EmployerInsurance, 'amount' => PayrollMath::insurance($wage, (string) $rate['employer'], $share)];
        }

        $taxable = null;

        if ($contract->taxed) {
            $table = $rates[PayrollScheme::EgyptTax->value] ?? null;

            if ($table) {
                $base = Money::minus($earned, $own);
                $taxable = PayrollMath::yearlyTaxable($base, $table);
                $lines[] = ['kind' => Kind::Tax, 'amount' => PayrollMath::monthlyTax($base, $table)];
                $lines[] = ['kind' => Kind::Levy, 'amount' => Money::percent($earned, $table['levy'] ?? 0)];
            } else {
                $warnings[] = 'no_rate';
            }
        }

        $gross = Money::sum([$pay, $added]);
        $taken = Money::sum([...array_column(array_filter($lines, fn (array $line) => $line['kind']->side() === 'deduction'), 'amount'), ...$manual->where('kind', Kind::Deduction)->pluck('amount')]);
        $left = Money::minus($gross, $taken);

        foreach ($this->installments($slip, $payroll, $advances, $left) as $line) {
            $lines[] = $line;
            $taken = Money::sum([$taken, $line['amount']]);
        }

        if (Money::compare($gross, $taken) < 0) {
            $warnings[] = 'negative';
        }

        PayslipLine::query()->where('payslip_id', $slip->id)->whereNotIn('id', $manual->pluck('id'))->delete();

        foreach ($lines as $line) {
            if (Money::compare($line['amount'], 0) > 0) {
                $slip->lines()->create(['company_id' => $slip->company_id, ...$line]);
            }
        }

        $days = collect($month['days'] ?? [])->filter(fn (array $day) => $this->segmentOf($segments, $day['day']) !== null);
        $slip->forceFill([
            'gross' => $gross,
            'deductions' => $taken,
            'net' => Money::minus($gross, $taken),
            'employer' => Money::sum(array_column(array_filter($lines, fn (array $line) => $line['kind']->side() === 'employer'), 'amount')),
            'facts' => [
                'basis' => $basis,
                'days' => array_sum(array_column($segments, 'days')),
                'absent_days' => $absentDays,
                'unpaid_days' => $unpaidDays,
                'reduced_days' => $reducedDays,
                'extra_hours' => $month['extra'],
                'late_days' => $days->where('status', 'late')->count(),
                'late_minutes' => (int) $days->sum('late_minutes'),
                'insurance' => $insured,
                'insurance_wage' => $wage,
                'yearly_taxable' => $taxable,
                'warnings' => array_values(array_unique($warnings)),
            ],
        ])->save();
    }

    private function total(Payroll $payroll): void
    {
        $slips = Payslip::query()->where('payroll_id', $payroll->id)->get(['gross', 'deductions', 'net', 'employer']);

        foreach (['gross', 'deductions', 'net', 'employer'] as $column) {
            $payroll->setAttribute($column, Money::sum($slips->pluck($column)));
        }
    }

    /**
     * What each open advance gives back this month: what its schedule has
     * due by now, or the amount someone set for the payslip.
     *
     * @param  Collection<int, Advance>  $advances
     * @return list<array{kind: Kind, amount: numeric-string, advance_id: int}>
     */
    private function installments(Payslip $slip, Payroll $payroll, Collection $advances, string $left): array
    {
        $month = $payroll->month->format('Y-m');
        $set = $slip->advance_amount;
        $lines = [];

        foreach ($advances as $advance) {
            $balance = Money::minus($advance->amount, $advance->repaid_total);
            $due = $set ?? Money::minus(
                Money::sum(array_column(array_filter(ManageAdvance::schedule($advance), fn (array $part) => $part['month'] <= $month), 'amount')),
                $advance->repaid_total,
            );
            $amount = $this->atMost($this->atMost($due, $balance), $left);

            if (Money::compare($amount, 0) > 0) {
                $lines[] = ['kind' => Kind::Advance, 'amount' => $amount, 'advance_id' => $advance->id];
                $left = Money::minus($left, $amount);
                $set = $set === null ? null : Money::minus($set, $amount);
            }
        }

        return $lines;
    }

    /**
     * Days away inside the contracts, and what they were worth.
     *
     * @param  list<array{contract: Contract, from: string, to: string, days: int}>  $segments
     * @param  array<string, float|int>  $days  Y-m-d => how much of it
     * @return array{float, numeric-string}
     */
    private function away(array $segments, array $days, int $basis): array
    {
        $count = 0.0;
        $worth = BigDecimal::zero();

        foreach ($days as $day => $part) {
            $segment = $this->segmentOf($segments, $day);

            if ($segment) {
                $count += $part;
                $worth = $worth->plus(PayrollMath::share($segment['contract']->gross(), $part, $basis));
            }
        }

        return [$count, Money::round($worth)];
    }

    /**
     * Leave paid below the whole wage: its days by what they pay, and
     * what that took off.
     *
     * @param  list<array{contract: Contract, from: string, to: string, days: int}>  $segments
     * @param  array<string, list<array{percent: string, halves: int}>>  $days
     * @return array{list<array{percent: string, days: float}>, numeric-string}
     */
    private function reduced(array $segments, array $days, int $basis): array
    {
        $count = [];
        $worth = BigDecimal::zero();

        foreach ($days as $day => $parts) {
            $segment = $this->segmentOf($segments, $day);

            foreach ($segment ? $parts : [] as $part) {
                $lost = Money::of(100)->minus(Money::of($part['percent']))->multipliedBy($part['halves'])->dividedBy(200, 8, RoundingMode::HalfUp);

                if ($lost->isPositive()) {
                    $count[$part['percent']] = ($count[$part['percent']] ?? 0) + $part['halves'] / 2;
                    $worth = $worth->plus(PayrollMath::share($segment['contract']->gross(), $lost, $basis));
                }
            }
        }

        return [array_map(fn (int|string $percent) => ['percent' => (string) $percent, 'days' => (float) $count[$percent]], array_keys($count)), Money::round($worth)];
    }

    /**
     * @param  list<array{contract: Contract, from: string, to: string, days: int}>  $segments
     * @return array{contract: Contract, from: string, to: string, days: int}|null
     */
    private function segmentOf(array $segments, string $day): ?array
    {
        foreach ($segments as $segment) {
            if ($segment['from'] <= $day && $segment['to'] >= $day) {
                return $segment;
            }
        }

        return null;
    }

    /**
     * @param  list<array<string, mixed>>  $days  from AttendanceSheet
     * @return array<string, float>
     */
    private function absentDays(array $days): array
    {
        $absent = [];

        foreach ($days as $day) {
            if ($day['status'] === 'absent') {
                // Half a day's leave leaves half a day to answer for.
                $absent[$day['day']] = (float) (1 - ($day['leave']['days'] ?? 0));
            }
        }

        return $absent;
    }

    /**
     * @param  Collection<int, Membership>  $members
     * @return array<int, list<array<string, mixed>>> days by user id
     */
    private function absences(Company $company, Payroll $payroll, ErpSettings $settings, Collection $members): array
    {
        if ($settings->attendance_from === null || $members->isEmpty()) {
            return [];
        }

        return array_map(fn (array $sheet) => $sheet['days'], $this->sheet->month($company, $members->values(), $payroll->month->format('Y-m')));
    }

    /**
     * The last day an absence could be counted: yesterday, or the month's
     * last. Null when attendance is off, or began later.
     */
    private function countedTo(Payroll $payroll, ErpSettings $settings): ?string
    {
        if ($settings->attendance_from === null || ! $settings->payroll_deducts_absence) {
            return null;
        }

        $day = min($payroll->lastDay()->toDateString(), $this->calendar->today()->subDay()->toDateString());

        return $day >= $payroll->month->toDateString() && $day >= $settings->attendance_from->toDateString() ? $day : null;
    }

    /**
     * Approved leave of a type that isn't paid, in half days.
     *
     * @param  list<int>  $ids
     * @return array<int, array<string, int>>
     */
    private function unpaidLeave(string $from, string $to, array $ids): array
    {
        $found = [];
        $rows = $this->leave->between($from, $to, $ids)
            ->join('erp_leave_types as t', 't.id', '=', 'r.leave_type_id')
            ->where('r.status', LeaveStatus::Approved->value)->where('t.paid', false)
            ->get(['d.user_id', 'd.day', 'd.halves']);

        foreach ($rows as $row) {
            $day = substr((string) $row->day, 0, 10);
            $found[(int) $row->user_id][$day] = min(2, ($found[(int) $row->user_id][$day] ?? 0) + (int) $row->halves);
        }

        return $found;
    }

    /**
     * Approved days of leave whose pay goes down as it goes on. Where each
     * falls depends on the ones before it, so they're read from the first.
     *
     * @param  list<int>  $ids
     * @return array<int, array<string, list<array{percent: string, halves: int}>>> by user and day
     */
    private function reducedLeave(string $from, string $to, array $ids): array
    {
        $types = LeaveType::query()->where('paid', true)->whereNotNull('pay_steps')->get()->keyBy('id');
        $taken = [];
        $found = [];

        if ($types->isEmpty()) {
            return [];
        }

        $rows = $this->leave->between('2000-01-01', $to, $ids)
            ->where('r.status', LeaveStatus::Approved->value)->whereIn('r.leave_type_id', $types->keys())
            ->orderBy('d.day')->get(['d.user_id', 'd.day', 'd.halves', 'r.leave_type_id']);

        foreach ($rows as $row) {
            $day = substr((string) $row->day, 0, 10);
            $userId = (int) $row->user_id;
            $typeId = (int) $row->leave_type_id;
            $taken[$userId][$typeId][$day] = min(2, ($taken[$userId][$typeId][$day] ?? 0) + (int) $row->halves);
        }

        foreach ($taken as $userId => $byType) {
            foreach ($byType as $typeId => $halves) {
                foreach (PayrollMath::leaveSteps($halves, $types[$typeId]->pay_steps ?? []) as $day => $parts) {
                    if ($day >= $from) {
                        $found[$userId][$day] = [...($found[$userId][$day] ?? []), ...$parts];
                    }
                }
            }
        }

        return $found;
    }

    /**
     * Hours at work past the working day, and on days off, to help whoever
     * writes the overtime. They're never paid on their own: staying late
     * isn't always asked for. Under half an hour a day isn't counted.
     *
     * @param  list<array<string, mixed>>  $days  from AttendanceSheet
     * @param  array{start: string, end: string, break_start: string|null, break_end: string|null}  $hours
     * @return array{day: float, rest: float}|null
     */
    private function extraHours(array $days, array $hours): ?array
    {
        $long = strtotime('1970-01-01 '.$hours['end'].' UTC') - strtotime('1970-01-01 '.$hours['start'].' UTC');
        $extra = ['day' => 0, 'rest' => 0];

        foreach ($days as $day) {
            $over = $day['work_day'] ? $day['seconds'] - (int) ($long * (1 - ($day['leave']['days'] ?? 0))) : $day['seconds'];

            if ($over >= self::EXTRA_FROM) {
                $extra[$day['work_day'] ? 'day' : 'rest'] += $over;
            }
        }

        $extra = ['day' => round($extra['day'] / 3600, 1), 'rest' => round($extra['rest'] / 3600, 1)];

        return $extra['day'] + $extra['rest'] > 0 ? $extra : null;
    }

    /**
     * Each scheme's rates on the month's last day.
     *
     * @return array<string, array<string, mixed>>
     */
    private function rates(string $day): array
    {
        $next = $this->calendar->date($day)->addDay()->toDateString();
        $rates = [];

        foreach (PayrollRate::query()->where('effective_from', '<', $next)->orderBy('effective_from')->get() as $rate) {
            $rates[$rate->scheme->value] = $rate->data;
        }

        return $rates;
    }

    /**
     * @return numeric-string
     */
    private function atMost(string $amount, string $limit): string
    {
        $least = Money::compare($amount, $limit) > 0 ? $limit : $amount;

        return Money::compare($least, 0) > 0 ? Money::round($least) : '0.00';
    }
}
