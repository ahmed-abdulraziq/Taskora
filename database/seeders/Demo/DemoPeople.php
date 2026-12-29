<?php

namespace Database\Seeders\Demo;

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Models\Company;
use App\Domain\Erp\Enums\AdvanceStatus;
use App\Domain\Erp\Enums\LeavePart;
use App\Domain\Erp\Enums\LeaveStatus;
use App\Domain\Erp\Enums\RepaymentMethod;
use App\Domain\Erp\Models\Advance;
use App\Domain\Erp\Models\HomeRequest;
use App\Domain\Erp\Models\LeaveRequest;
use App\Domain\Erp\Models\LeaveType;
use App\Domain\Erp\Models\WorkPlace;
use App\Domain\Erp\Support\Erp;
use App\Domain\Erp\Support\HomeDays;
use App\Domain\Erp\Support\LeaveDays;
use App\Domain\Erp\Support\Whereabouts;
use App\Domain\TimeTracking\Support\CompanyCalendar;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The people side of a demo company's ERP: a month of attendance, leave
 * in every state, days from home, and advances from a request to being paid back.
 *
 * Written straight to the tables, since the actions email people.
 */
class DemoPeople
{
    /** Days of attendance behind today. */
    private const DAYS = 35;

    private User $owner;

    private bool $arabic;

    public function __construct(private CompanyCalendar $calendar, private LeaveDays $days, private Erp $erp, private HomeDays $home) {}

    /**
     * Runs inside the company, once its ERP is on.
     *
     * @param  list<User>  $people  without the Guests
     */
    public function build(Company $company, User $owner, array $people): void
    {
        $this->owner = $owner;
        $this->arabic = $company->locale === 'ar';
        $this->erp->settings($company)->forceFill(['attendance_from' => $this->calendar->today()->subDays(self::DAYS)->toDateString()])->save();
        $staff = array_values(array_filter($people, fn (User $user) => $user->id !== $owner->id));

        $this->leave($staff);
        $this->home($staff);
        $this->attendance($company, $staff);
        $this->advances($company, $staff);
    }

    private function text(string $ar, string $en): string
    {
        return $this->arabic ? $ar : $en;
    }

    /**
     * @param  list<User>  $staff
     */
    private function leave(array $staff): void
    {
        $types = LeaveType::query()->whereNull('parent_id')->orderBy('id')->get()->all();
        $annual = $types[0];
        $sick = $types[1];
        $reasons = [$this->text('سفر مع العائلة', 'Trip with my family'), $this->text('موعد في المستشفى', 'Hospital appointment'), $this->text('مناسبة عائلية', 'A family occasion')];

        foreach ($staff as $i => $person) {
            // Taken a while ago, by everyone.
            $this->request($person, $annual, -28 + ($i % 9), 1 + $i % 3, LeaveStatus::Approved, $reasons[$i % 3]);

            match ($i % 6) {
                0 => $this->request($person, $annual, 9, 4, LeaveStatus::Submitted, $reasons[0]),
                1 => $this->request($person, $annual, -1, 3, LeaveStatus::Approved, $reasons[2]),
                2 => $this->request($person, $sick, -10, 2, LeaveStatus::Approved, $reasons[1]),
                3 => $this->request($person, $annual, 3, 1, LeaveStatus::Submitted, $reasons[1], LeavePart::Morning),
                4 => $this->request($person, $annual, 16, 5, LeaveStatus::Approved, $reasons[0]),
                default => $this->request($person, $annual, 5, 2, LeaveStatus::Rejected, null),
            };
        }
    }

    private function request(User $person, LeaveType $type, int $start, int $length, LeaveStatus $status, ?string $reason, LeavePart $part = LeavePart::Full): void
    {
        $from = $this->calendar->today()->addDays($start);

        // Begins on a work day.
        while (! in_array($from->dayOfWeekIso, $this->calendar->workWeek(), true)) {
            $from = $from->addDay();
        }

        $to = $from->addDays($length - 1);
        $days = $this->days->of($type, $from->toDateString(), $to->toDateString(), $part);

        if ($days === [] || $this->days->clash($person->id, $days, $part)) {
            return;
        }

        $decided = $status !== LeaveStatus::Submitted;
        $request = LeaveRequest::query()->create([
            'user_id' => $person->id,
            'leave_type_id' => $type->id,
            'starts_on' => $from->toDateString(),
            'ends_on' => $to->toDateString(),
            'part' => $part,
            'halves' => array_sum($days),
            'reason' => $reason,
            'status' => $status,
            'created_by' => $person->id,
        ]);
        $request->forceFill([
            'reviewed_by' => $decided ? $this->owner->id : null,
            'reviewed_at' => $decided ? now()->subDays(max(1, 2 - $start)) : null,
            'review_note' => $status === LeaveStatus::Rejected ? $this->text('عندنا تسليم في هذا الأسبوع. اختر أسبوعًا آخر.', 'We have a delivery that week. Pick another one.') : null,
        ])->save();

        if ($status !== LeaveStatus::Rejected) {
            $this->days->save($request, $days);
        }
    }

    /**
     * A work place, ready for the attendance settings, someone who works
     * from home twice a week and someone who asked for a day.
     *
     * @param  list<User>  $staff
     */
    private function home(array $staff): void
    {
        WorkPlace::query()->create(['name' => $this->text('المقر الرئيسي', 'Head office'), 'latitude' => 30.0444, 'longitude' => 31.2357, 'radius' => 150]);
        $today = $this->calendar->today();
        $week = $this->calendar->workWeek();
        // From the end of the list: the accounts people sign in with come first.
        [$asks, $regular] = [$staff[count($staff) - 2], $staff[count($staff) - 1]];

        HomeRequest::query()->create([
            'user_id' => $regular->id, 'starts_on' => $today->subDays(self::DAYS)->toDateString(), 'weekdays' => [$week[1], $week[3]],
            'reason' => $this->text('السكن بعيد عن المكتب', 'I live far from the office'), 'status' => LeaveStatus::Approved, 'created_by' => $regular->id,
        ])->forceFill(['reviewed_by' => $this->owner->id, 'reviewed_at' => now()->subDays(self::DAYS)])->save();
        HomeRequest::query()->create([
            'user_id' => $asks->id, 'starts_on' => $today->addDays(2)->toDateString(), 'ends_on' => $today->addDays(3)->toDateString(),
            'reason' => $this->text('صيانة في البيت', 'Repairs at home'), 'status' => LeaveStatus::Submitted, 'created_by' => $asks->id,
        ]);
    }

    /**
     * @param  list<User>  $staff
     */
    private function attendance(Company $company, array $staff): void
    {
        $today = $this->calendar->today();
        $from = $today->subDays(self::DAYS);
        $holidays = $this->calendar->holidays($from, $today);
        $leave = $this->days->approved($from->toDateString(), $today->toDateString(), array_map(fn (User $user) => $user->id, $staff));
        $home = $this->home->approved($from->toDateString(), $today->toDateString(), array_map(fn (User $user) => $user->id, $staff));
        $rows = [];

        for ($day = $from; $day->lessThan($today); $day = $day->addDay()) {
            $key = $day->toDateString();

            if (! in_array($day->dayOfWeekIso, $this->calendar->workWeek(), true) || isset($holidays[$key])) {
                continue;
            }

            foreach ($staff as $i => $person) {
                $n = $day->dayOfYear * 7 + $i * 13;

                // Away, or one of the few days someone didn't come.
                if (isset($leave[$person->id][$key]) || $n % 41 === 0) {
                    continue;
                }

                $in = $day->setTime(8, 45)->addMinutes($n % 9 === 0 ? 40 + $n % 25 : $n % 22);
                $rows[] = [
                    'company_id' => $company->id,
                    'user_id' => $person->id,
                    'day' => $key,
                    'in_at' => $in->utc()->toDateTimeString(),
                    'out_at' => $n % 37 === 0 ? null : $in->addMinutes(470 + $n % 50)->utc()->toDateTimeString(),
                    'came_from' => isset($home[$person->id][$key]) ? Whereabouts::HOME : null,
                    'created_at' => $in->utc()->toDateTimeString(),
                    'updated_at' => $in->utc()->toDateTimeString(),
                ];
            }
        }

        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table('erp_attendance')->insert($chunk);
        }
    }

    /**
     * @param  list<User>  $staff
     */
    private function advances(Company $company, array $staff): void
    {
        $rows = [
            // Its first installment comes off last month's salary.
            ['6000', 6, AdvanceStatus::Paid, 0, $this->text('مصاريف مدرسة الأولاد', 'School fees')],
            ['2500', 2, AdvanceStatus::Submitted, 0, $this->text('ظرف عائلي', 'A family matter')],
            ['4000', 4, AdvanceStatus::Approved, 0, $this->text('تجهيز شقة', 'Setting up a flat')],
            ['1500', 1, AdvanceStatus::Settled, 1, null],
        ];

        // Members ask more than managers, the sign-in account first.
        $members = $company->memberships()->where('role', CompanyRole::Member)->pluck('user_id')->all();
        $askers = array_values(array_filter($staff, fn (User $user) => in_array($user->id, $members, true)));

        foreach (array_slice($askers, 0, count($rows)) as $i => $person) {
            [$amount, $installments, $status, $paidMonths, $reason] = $rows[$i];
            $first = $this->calendar->today()->startOfMonth()->subMonths($status === AdvanceStatus::Paid ? 1 : 0);
            $out = in_array($status, [AdvanceStatus::Paid, AdvanceStatus::Settled], true);
            $advance = Advance::query()->create([
                'user_id' => $person->id,
                'currency' => $this->erp->settings()->currency,
                'amount' => $amount,
                'installments' => $installments,
                'first_due_on' => ($status === AdvanceStatus::Submitted ? $first->addMonth() : $first)->toDateString(),
                'reason' => $reason,
                'status' => $status,
            ]);
            $part = intdiv((int) $amount, $installments);
            $advance->forceFill([
                'reviewed_by' => $status === AdvanceStatus::Submitted ? null : $this->owner->id,
                'reviewed_at' => $status === AdvanceStatus::Submitted ? null : $first->subDays(12),
                'paid_on' => $out ? $first->subDays(10)->toDateString() : null,
                'method' => $out ? 'transfer' : null,
                'repaid_total' => $part * $paidMonths,
            ])->save();

            for ($month = 0; $month < $paidMonths; $month++) {
                $advance->repayments()->create([
                    'company_id' => $advance->company_id,
                    'amount' => $part,
                    'repaid_on' => $first->addMonths($month)->toDateString(),
                    'method' => RepaymentMethod::Salary,
                    'created_by' => $this->owner->id,
                ]);
            }
        }
    }
}
