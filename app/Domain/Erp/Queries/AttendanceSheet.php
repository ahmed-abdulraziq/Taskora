<?php

namespace App\Domain\Erp\Queries;

use App\Domain\Calendar\Support\WorkHours;
use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Membership;
use App\Domain\Erp\Enums\LeavePart;
use App\Domain\Erp\Models\AttendanceEntry;
use App\Domain\Erp\Models\LeaveType;
use App\Domain\Erp\Support\Erp;
use App\Domain\Erp\Support\HomeDays;
use App\Domain\Erp\Support\LeaveDays;
use App\Domain\Erp\Support\Whereabouts;
use App\Domain\TimeTracking\Support\CompanyCalendar;
use Illuminate\Support\Collection;

/**
 * A month of attendance, day by day: who came and when, who was late or
 * away, next to the company's days off, its holidays and approved leave.
 *
 * A day counts as absent only once it's over, from the day attendance
 * began or the person joined, and never for an Owner.
 */
class AttendanceSheet
{
    /** What entry() reads of each time. */
    public const WITH = ['editor:id,name', 'place:id,company_id,name', 'device:id,company_id,name'];

    public function __construct(
        private CompanyCalendar $calendar,
        private WorkHours $hours,
        private LeaveDays $leave,
        private Erp $erp,
        private HomeDays $home,
    ) {}

    /**
     * @param  Collection<int, Membership>  $people
     * @param  string  $month  Y-m
     * @return array<int, array{days: list<array<string, mixed>>, totals: array<string, int|float>}> by user id
     */
    public function month(Company $company, Collection $people, string $month): array
    {
        $from = $this->calendar->date($month.'-01');
        $to = $from->endOfMonth()->startOfDay();
        /** @var list<int> $ids */
        $ids = $people->pluck('user_id')->map(fn ($id) => (int) $id)->values()->all();
        $entries = AttendanceEntry::query()->whereIn('user_id', $ids)
            ->where('day', '>=', $from->toDateString())->where('day', '<', $to->addDay()->toDateString())
            ->with(self::WITH)
            ->orderBy('in_at')->get()
            ->groupBy(fn (AttendanceEntry $e) => $e->user_id.'|'.$e->day->toDateString());
        $leave = $this->leave->approved($from->toDateString(), $to->toDateString(), $ids);
        $home = $this->home->approved($from->toDateString(), $to->toDateString(), $ids);
        $types = LeaveType::query()->pluck('name', 'id');
        $holidays = $this->calendar->holidays($from, $to);
        $week = $this->calendar->workWeek();
        $settings = $this->erp->settings($company);
        $began = $settings->attendance_from?->toDateString();
        $start = $this->minutes($this->hours->for($company)['start']) + $settings->late_grace_minutes;
        $today = $this->calendar->today()->toDateString();
        $sheets = [];

        foreach ($people as $person) {
            $joined = $person->joined_at?->copy()->setTimezone($this->calendar->timezone())->toDateString();
            $since = $began === null || $person->role === CompanyRole::Owner ? null : max($began, $joined ?? $began);
            $days = [];

            for ($date = $from; $date->lessThanOrEqualTo($to); $date = $date->addDay()) {
                $day = $date->toDateString();
                $away = $leave[$person->user_id][$day] ?? null;
                $workDay = in_array($date->dayOfWeekIso, $week, true) && ! isset($holidays[$day]);
                $here = $entries->get($person->user_id.'|'.$day) ?? collect();
                $late = $workDay && $here->isNotEmpty() && ($away === null || $away['part'] === LeavePart::Afternoon->value)
                    ? $this->lateMinutes($here->first(), $start, $settings->late_grace_minutes) : 0;

                $days[] = [
                    'day' => $day,
                    'status' => match (true) {
                        $here->isNotEmpty() => $late > 0 ? 'late' : 'present',
                        $away !== null && $away['halves'] >= 2 => 'leave',
                        isset($holidays[$day]) => 'holiday',
                        ! $workDay => 'off',
                        $day >= $today => $away ? 'leave' : 'upcoming',
                        $since === null || $day < $since => 'untracked',
                        default => 'absent',
                    },
                    'work_day' => $workDay,
                    'late_minutes' => $late,
                    'seconds' => (int) $here->sum(fn (AttendanceEntry $e) => $e->seconds()),
                    'leave' => $away ? ['name' => $types[$away['type_id']] ?? null, 'days' => $away['halves'] / 2] : null,
                    'holiday' => $holidays[$day] ?? null,
                    // Approved for home, on a day they'd otherwise come.
                    'home' => $workDay && $away === null && isset($home[$person->user_id][$day]),
                    'entries' => array_values($here->map(fn (AttendanceEntry $e) => $this->entry($e))->all()),
                ];
            }

            $sheets[$person->user_id] = ['days' => $days, 'totals' => $this->totals($days)];
        }

        return $sheets;
    }

    /**
     * @return array<string, mixed>
     */
    public function entry(AttendanceEntry $entry): array
    {
        $zone = $this->calendar->timezone();

        return [
            'id' => $entry->id,
            'day' => $entry->day->toDateString(),
            'in' => $entry->in_at->setTimezone($zone)->format('H:i'),
            'out' => $entry->out_at?->setTimezone($zone)->format('H:i'),
            'in_at' => $entry->in_at->toIso8601String(),
            'open' => $entry->isOpen(),
            'forgotten' => $entry->isForgotten(),
            'note' => $entry->note,
            'edited_by' => $entry->editor?->name,
            'from' => $entry->came_from,
            'place' => $entry->place?->name,
            'device' => $entry->device?->name,
            'left_elsewhere' => $entry->left_elsewhere,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $days
     * @return array{present: int, late: int, late_minutes: int, absent: float, leave: float, seconds: int, forgotten: int, home: int}
     */
    private function totals(array $days): array
    {
        $days = collect($days);
        $came = $days->whereIn('status', ['present', 'late']);

        return [
            'present' => $came->count(),
            'late' => $days->where('status', 'late')->count(),
            'late_minutes' => (int) $days->sum('late_minutes'),
            // Half a day's leave leaves half a day to answer for.
            'absent' => (float) $days->where('status', 'absent')->sum(fn (array $d) => 1 - ($d['leave']['days'] ?? 0)),
            'leave' => (float) $days->sum(fn (array $d) => $d['leave']['days'] ?? 0),
            'home' => $came->filter(fn (array $d) => $d['entries'][0]['from'] === Whereabouts::HOME)->count(),
            'seconds' => (int) $days->sum('seconds'),
            'forgotten' => (int) $days->sum(fn (array $d) => count(array_filter($d['entries'], fn (array $e) => $e['forgotten']))),
        ];
    }

    /**
     * Minutes after the working day began, once past the time allowed.
     */
    private function lateMinutes(AttendanceEntry $first, int $limit, int $grace): int
    {
        $in = $first->in_at->setTimezone($this->calendar->timezone());
        $minutes = $in->hour * 60 + $in->minute;

        return $minutes > $limit ? $minutes - ($limit - $grace) : 0;
    }

    private function minutes(string $time): int
    {
        [$h, $m] = array_map('intval', explode(':', $time));

        return $h * 60 + $m;
    }
}
