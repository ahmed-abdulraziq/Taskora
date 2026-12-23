<?php

namespace App\Domain\TimeTracking\Support;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Holiday;
use App\Domain\Companies\Support\CurrentCompany;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Days and weeks on the company's own calendar: its time zone, the day
 * its week starts on (Saturday, Sunday or Monday), its work days and its
 * public holidays (T-118).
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
        $workWeek = $this->workWeek();
        $start = $this->date($weekStart);
        $holidays = $this->holidays($start, $start->addDays(6));

        for ($i = 6; $i >= 0; $i--) {
            $day = $start->addDays($i);

            if (in_array($day->dayOfWeekIso, $workWeek, true) && ! isset($holidays[$day->toDateString()])) {
                return $day;
            }
        }

        return $start->addDays(6);
    }

    /**
     * The company's work week, as ISO days.
     *
     * @return list<int>
     */
    public function workWeek(): array
    {
        $week = $this->company()?->work_week;

        return $week ? array_values($week) : self::DEFAULT_WORK_WEEK;
    }

    /**
     * The company's holidays from $from to $to, day by day.
     *
     * @return array<string, string> Y-m-d => the holiday's name
     */
    public function holidays(CarbonInterface|string $from, CarbonInterface|string $to): array
    {
        $company = $this->company();

        return $company ? Holiday::between($company->id, $this->date($from)->toDateString(), $this->date($to)->toDateString()) : [];
    }

    /**
     * A day of the work week that isn't a holiday.
     */
    public function isWorkDay(CarbonInterface|string $day): bool
    {
        $date = $this->date($day);

        return in_array($date->dayOfWeekIso, $this->workWeek(), true) && $this->holidays($date, $date) === [];
    }

    /**
     * The day $count work days after $day, past days off and holidays.
     */
    public function workDaysAfter(CarbonInterface|string $day, int $count): CarbonImmutable
    {
        $date = $this->date($day);
        $workWeek = $this->workWeek();
        $holidays = $this->holidays($date, $date->addDays(max(0, $count) * 7 + 2 * Holiday::MAX_DAYS));

        // A year at most, whatever the settings.
        for ($left = max(0, $count), $guard = 0; $left > 0 && $guard < 366; $guard++) {
            $date = $date->addDay();

            if (in_array($date->dayOfWeekIso, $workWeek, true) && ! isset($holidays[$date->toDateString()])) {
                $left--;
            }
        }

        return $date;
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
