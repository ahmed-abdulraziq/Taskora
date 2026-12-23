<?php

namespace App\Domain\Erp\Support;

use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Erp\Enums\LeavePart;
use App\Domain\Erp\Enums\LeaveStatus;
use App\Domain\Erp\Models\LeaveDay;
use App\Domain\Erp\Models\LeaveRequest;
use App\Domain\Erp\Models\LeaveType;
use App\Domain\TimeTracking\Support\CompanyCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * The days leave takes, kept one row a day in half days: 2 for a whole
 * day, 1 for a morning or an afternoon.
 */
class LeaveDays
{
    public function __construct(private CompanyCalendar $calendar, private CurrentCompany $current) {}

    /**
     * Which days a leave would take: public holidays never, and the
     * week's days off only when the type counts them.
     *
     * @return array<string, int> Y-m-d => half days
     */
    public function of(LeaveType $type, string $from, string $to, LeavePart $part): array
    {
        $first = $this->calendar->date($from);
        $last = $this->calendar->date($to);
        $week = $this->calendar->workWeek();
        $holidays = $this->calendar->holidays($first, $last);
        $days = [];

        for ($day = $first; $day->lessThanOrEqualTo($last); $day = $day->addDay()) {
            $key = $day->toDateString();

            if (! isset($holidays[$key]) && ($type->counts_weekends || in_array($day->dayOfWeekIso, $week, true))) {
                $days[$key] = $part === LeavePart::Full ? 2 : 1;
            }
        }

        return $days;
    }

    /**
     * @param  array<string, int>  $days
     */
    public function save(LeaveRequest $request, array $days): void
    {
        $this->clear($request);

        foreach (array_chunk(array_keys($days), 100) as $chunk) {
            LeaveDay::query()->insert(array_map(fn (string $day) => [
                'company_id' => $request->company_id,
                'request_id' => $request->id,
                'user_id' => $request->user_id,
                'day' => $day,
                'halves' => $days[$day],
            ], $chunk));
        }
    }

    public function clear(LeaveRequest $request): void
    {
        LeaveDay::query()->where('request_id', $request->id)->delete();
    }

    /**
     * Whether the person already has leave, waiting or approved, on one
     * of the days. A morning and an afternoon fit in one day.
     *
     * @param  array<string, int>  $days
     */
    public function clash(int $userId, array $days, LeavePart $part, ?int $except = null): bool
    {
        if ($days === []) {
            return false;
        }

        $rows = $this->between((string) array_key_first($days), (string) array_key_last($days), [$userId])
            ->when($except, fn (Builder $q) => $q->where('r.id', '!=', $except))
            ->get(['d.day', 'r.part']);

        return $rows->contains(fn (stdClass $row) => isset($days[substr((string) $row->day, 0, 10)])
            && ($part === LeavePart::Full || $row->part === LeavePart::Full->value || $row->part === $part->value));
    }

    /**
     * Approved leave in a period, by person and day.
     *
     * @param  list<int>|null  $userIds  null for everyone
     * @return array<int, array<string, array{halves: int, type_id: int, part: string}>>
     */
    public function approved(string $from, string $to, ?array $userIds = null): array
    {
        $found = [];
        $rows = $this->between($from, $to, $userIds)
            ->where('r.status', LeaveStatus::Approved->value)
            ->get(['d.day', 'd.user_id', 'd.halves', 'r.leave_type_id', 'r.part']);

        foreach ($rows as $row) {
            $day = substr((string) $row->day, 0, 10);
            $before = $found[(int) $row->user_id][$day] ?? null;
            $found[(int) $row->user_id][$day] = [
                'halves' => (int) $row->halves + ($before['halves'] ?? 0),
                'type_id' => (int) $row->leave_type_id,
                // Two halves make a whole day.
                'part' => $before ? LeavePart::Full->value : (string) $row->part,
            ];
        }

        return $found;
    }

    /**
     * Half days of approved leave on work days, for the time people had
     * available in a period.
     *
     * @param  list<int>  $userIds
     * @return array<int, int> user id => half days
     */
    public function awayHalves(string $from, string $to, array $userIds): array
    {
        $week = $this->calendar->workWeek();
        $holidays = $this->calendar->holidays($from, $to);
        $halves = [];

        foreach ($this->approved($from, $to, $userIds) as $userId => $days) {
            foreach ($days as $day => $leave) {
                if (! isset($holidays[$day]) && in_array($this->calendar->date($day)->dayOfWeekIso, $week, true)) {
                    $halves[$userId] = ($halves[$userId] ?? 0) + $leave['halves'];
                }
            }
        }

        return $halves;
    }

    /**
     * Who is on approved leave each day, by name only: what kind of leave
     * is between them and whoever approves it.
     *
     * @return array<string, list<string>> Y-m-d => names
     */
    public function names(string $from, string $to, ?int $onlyUserId = null): array
    {
        $names = [];
        $rows = $this->between($from, $to, $onlyUserId === null ? null : [$onlyUserId])
            ->join('users', 'users.id', '=', 'd.user_id')
            ->join('company_user', fn ($join) => $join->on('company_user.user_id', '=', 'd.user_id')->on('company_user.company_id', '=', 'd.company_id'))
            ->where('company_user.status', 'active')
            ->where('r.status', LeaveStatus::Approved->value)
            ->orderBy('d.day')->orderBy('users.name')
            ->distinct()
            ->get(['d.day', 'd.user_id', 'users.name']);

        foreach ($rows as $row) {
            $names[substr((string) $row->day, 0, 10)][] = (string) $row->name;
        }

        return $names;
    }

    /**
     * @param  list<int>|null  $userIds
     */
    public function between(string $from, string $to, ?array $userIds): Builder
    {
        return DB::table('erp_leave_days as d')
            ->join('erp_leave_requests as r', 'r.id', '=', 'd.request_id')
            ->where('d.company_id', $this->current->id())
            // SQLite keeps a time on some dates, so the end is the day after.
            ->where('d.day', '>=', $from)
            ->where('d.day', '<', CarbonImmutable::parse($to)->addDay()->toDateString())
            ->when($userIds !== null, fn (Builder $q) => $q->whereIn('d.user_id', $userIds));
    }
}
