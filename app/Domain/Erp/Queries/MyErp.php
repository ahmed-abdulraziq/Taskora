<?php

namespace App\Domain\Erp\Queries;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Erp\Actions\ManageAttendance;
use App\Domain\Erp\Enums\ExpenseStatus;
use App\Domain\Erp\Enums\LeaveStatus;
use App\Domain\Erp\Models\Expense;
use App\Domain\Erp\Models\LeaveRequest;
use App\Domain\Erp\Models\LeaveType;
use App\Domain\Erp\Support\Erp;
use App\Domain\Erp\Support\Money;
use App\Domain\Erp\Support\Whereabouts;
use App\Domain\TimeTracking\Support\CompanyCalendar;
use App\Models\User;

/**
 * Everything in the ERP that is one person's own, on one page: today's
 * attendance, leave left, the next leave, advances and expenses, and what
 * waits for their decision.
 */
class MyErp
{
    public function __construct(
        private CurrentCompany $current,
        private CompanyCalendar $calendar,
        private AttendanceSheet $sheet,
        private ManageAttendance $attendance,
        private LeaveBalances $balances,
        private PeopleLists $lists,
        private PeoplePresenter $present,
        private ExpenseList $expenses,
        private PayrollList $payrolls,
        private Erp $erp,
        private Whereabouts $whereabouts,
    ) {}

    /**
     * @param  string|null  $device  the token of the device they're on
     * @return array<string, mixed>
     */
    public function for(Company $company, User $user, ?string $device = null): array
    {
        $today = $this->calendar->today();
        $membership = $this->current->membership() ?? abort(404);
        $sheet = $this->sheet->month($company, collect([$membership]), $today->format('Y-m'))[$user->id];
        $open = $this->attendance->open($user);
        $balances = $this->balances->for([$user->id], $today->year)[$user->id];
        $types = LeaveType::query()->whereNull('archived_at')->orderBy('id')->get();
        $leave = LeaveRequest::query()->where('user_id', $user->id)
            ->whereIn('status', [LeaveStatus::Submitted->value, LeaveStatus::Approved->value])
            ->where('ends_on', '>=', $today->toDateString())
            ->with(['user', 'type', 'reviewer:id,name'])
            ->orderBy('starts_on')->limit(3)->get();
        $owed = Expense::query()->where('user_id', $user->id)->where('reimbursable', true)->where('status', ExpenseStatus::Approved->value)->pluck('amount');

        return [
            'currency' => $this->erp->settings()->currency,
            'attendance' => [
                'enabled' => $this->erp->settings()->attendance_from !== null,
                'open' => $open?->isOpen() ? $this->sheet->entry($open) : null,
                'today' => collect($sheet['days'])->firstWhere('day', $today->toDateString()),
                'totals' => $sheet['totals'],
                'check' => $this->whereabouts->needs($user, $device),
            ],
            'leave' => [
                'balances' => array_values($types->map(fn (LeaveType $type) => ['name' => $type->name, ...$balances[$type->id]])->all()),
                'next' => $leave->map(fn (LeaveRequest $request) => $this->present->leave($request, $user))->all(),
            ],
            'advances' => ['outstanding' => $this->lists->outstanding($user)],
            // Their last approved payslip, if there is one.
            'payslip' => $this->payrolls->mine($user)->items()[0] ?? null,
            'expenses' => [
                'waiting' => Expense::query()->where('user_id', $user->id)->where('status', ExpenseStatus::Submitted->value)->count(),
                'to_reimburse' => Money::sum($owed),
            ],
            'review' => [
                'leave' => $this->lists->leaveWaiting($user),
                'home' => $this->lists->homeWaiting($user),
                'devices' => $this->lists->devicesWaiting(),
                'advances' => $this->lists->advancesWaiting($user),
                'expenses' => $this->expenses->waiting($user),
            ],
        ];
    }
}
