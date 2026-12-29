<?php

namespace App\Domain\Reports\Support;

use App\Domain\Calendar\Support\WorkHours;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Holiday;
use App\Domain\TimeTracking\Support\CompanyCalendar;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Working time available in a period, for utilization (T-511): the
 * company's work days in the period times the length of its working day
 * (its work hours less the break), from the day someone joined.
 */
class Capacity
{
    /** @var array<string, list<string>> company|from|to => holiday days */
    private array $holidays = [];

    public function __construct(private WorkHours $hours, private CompanyCalendar $calendar) {}

    /**
     * Seconds in one working day.
     */
    public function daySeconds(Company $company): int
    {
        $hours = $this->hours->for($company);
        $seconds = $this->minutes($hours['end']) - $this->minutes($hours['start']);

        if ($hours['break_start'] && $hours['break_end']) {
            $seconds -= $this->minutes($hours['break_end']) - $this->minutes($hours['break_start']);
        }

        return max(0, $seconds) * 60;
    }

    /**
     * Work days from $from to $to, both included, less the company's
     * holidays (T-118).
     */
    public function workDays(Company $company, CarbonImmutable $from, CarbonImmutable $to): int
    {
        if ($from->greaterThan($to)) {
            return 0;
        }

        $week = $company->work_week ?: CompanyCalendar::DEFAULT_WORK_WEEK;
        $days = (int) $from->diffInDays($to) + 1;
        $count = intdiv($days, 7) * count($week);

        for ($i = 0, $rest = $days % 7; $i < $rest; $i++) {
            if (in_array($from->addDays($i)->dayOfWeekIso, $week, true)) {
                $count++;
            }
        }

        // One look per range: a report asks for every person.
        $key = $company->id.'|'.$from->toDateString().'|'.$to->toDateString();
        $this->holidays[$key] ??= array_keys(Holiday::between($company->id, $from->toDateString(), $to->toDateString()));

        foreach ($this->holidays[$key] as $day) {
            if (in_array(CarbonImmutable::parse($day)->dayOfWeekIso, $week, true)) {
                $count--;
            }
        }

        return max(0, $count);
    }

    /**
     * Working seconds someone had in the period, counting from the day
     * they joined the company when that falls inside it.
     */
    public function forPerson(Company $company, string $from, string $to, ?CarbonInterface $joinedAt): int
    {
        $start = $this->calendar->date($from);

        if ($joinedAt !== null) {
            $joined = $this->calendar->date(CarbonImmutable::instance($joinedAt)->setTimezone($this->calendar->timezone()));
            $start = $joined->greaterThan($start) ? $joined : $start;
        }

        return $this->workDays($company, $start, $this->calendar->date($to)) * $this->daySeconds($company);
    }

    private function minutes(string $time): int
    {
        [$h, $m] = array_map('intval', explode(':', $time));

        return $h * 60 + $m;
    }
}
