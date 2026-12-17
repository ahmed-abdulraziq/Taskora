<?php

namespace App\Domain\TimeTracking\Support;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\CurrentCompany;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Days and weeks on the company's own calendar: its time zone, the day
 * its week starts on (Saturday, Sunday or Monday) and its work days.
 */
class CompanyCalendar
{
    /** ISO days (1 = Monday ... 7 = Sunday) used when a company set none. */
    public const DEFAULT_WORK_WEEK = [7, 1, 2, 3, 4];

    public function __construct(private CurrentCompany $current) {}

    public function company(): ?Company
    {
        return $this->current->get();
    }

    public function timezone(): string
    {
        return $this->company()->timezone ?? (string) config('app.timezone');
    }

    /**
     * Now, in the company's time zone.
     */
    public function now(): CarbonImmutable
    {
        return CarbonImmutable::now($this->timezone());
    }

    public function today(): CarbonImmutable
    {
        return $this->now()->startOfDay();
    }

    /**
     * The first day of the week that holds the given day.
     */
    public function weekStart(CarbonInterface|string|null $day = null): CarbonImmutable
    {
        $date = $this->date($day ?? $this->today());
        $first = (int) ($this->company()->week_starts_on ?? 0);
        $back = ($date->dayOfWeek - $first + 7) % 7;

        return $date->subDays($back);
    }

    /**
     * The seven days of the week starting on $weekStart, as Y-m-d.
     *
     * @return list<string>
     */
    public function weekDays(CarbonInterface $weekStart): array
    {
        $start = $this->date($weekStart);

        return array_map(fn (int $i) => $start->addDays($i)->toDateString(), range(0, 6));
    }

    /**
     * The last work day of the week starting on $weekStart, for the
     * "submit your timesheet" reminder.
     */
    public function lastWorkDay(CarbonInterface $weekStart): CarbonImmutable
    {
        $workWeek = $this->company()->work_week ?: self::DEFAULT_WORK_WEEK;
        $start = $this->date($weekStart);

        for ($i = 6; $i >= 0; $i--) {
            $day = $start->addDays($i);

            if (in_array($day->dayOfWeekIso, $workWeek, true)) {
                return $day;
            }
        }

        return $start->addDays(6);
    }

    /**
     * A calendar day, at midnight, with no time zone games.
     */
    public function date(CarbonInterface|string $day): CarbonImmutable
    {
        $string = $day instanceof CarbonInterface ? $day->toDateString() : substr($day, 0, 10);

        return CarbonImmutable::createFromFormat('!Y-m-d', $string, 'UTC') ?: CarbonImmutable::parse($string, 'UTC')->startOfDay();
    }
}
