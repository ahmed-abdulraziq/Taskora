<?php

namespace App\Domain\Meetings\Support;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Holiday;
use App\Domain\Meetings\Enums\Recurrence;
use App\Domain\TimeTracking\Support\CompanyCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Turns a start time and a repeat rule into the meetings of a series
 * (T-313), on the company's calendar: daily means every work day, and
 * days left out are skipped. Times are read in the company's time zone.
 */
class MeetingSchedule
{
    /** The most meetings one series makes. */
    public const MAX_OCCURRENCES = 100;

    /** How far ahead a series can run. */
    public const MAX_DAYS = 366;

    public function timezone(Company $company): string
    {
        return $company->timezone ?: (string) config('app.timezone');
    }

    /**
     * A local "2026-12-20 10:30" (or "2026-12-20T10:30") in the company's
     * time zone.
     */
    public function localStart(Company $company, string $value): CarbonImmutable
    {
        try {
            return CarbonImmutable::parse(str_replace('T', ' ', $value), $this->timezone($company));
        } catch (\Throwable) {
            throw ValidationException::withMessages(['starts_at' => __('meetings.errors.bad_time')]);
        }
    }

    /**
     * The local start of every meeting in the series, the first included.
     *
     * @param  list<string>  $except  days to leave out (Y-m-d)
     * @return list<CarbonImmutable>
     */
    public function occurrences(Company $company, CarbonImmutable $start, ?Recurrence $frequency, ?string $until, array $except = []): array
    {
        if (! $frequency) {
            return [$start];
        }

        $last = $until ? CarbonImmutable::parse($until, $this->timezone($company))->endOfDay() : null;

        if (! $last || $last->lessThan($start)) {
            throw ValidationException::withMessages(['recurrence.until' => __('meetings.errors.until_before_start')]);
        }

        if ($last->greaterThan($start->addDays(self::MAX_DAYS))) {
            throw ValidationException::withMessages(['recurrence.until' => __('meetings.errors.series_too_long')]);
        }

        $workWeek = $company->work_week ?: CompanyCalendar::DEFAULT_WORK_WEEK;
        // A daily series skips days off and holidays (T-118).
        $holidays = $frequency === Recurrence::Daily ? Holiday::between($company->id, $start->toDateString(), $last->toDateString()) : [];
        $step = match ($frequency) {
            Recurrence::Daily => 1,
            Recurrence::Weekly => 7,
            Recurrence::Biweekly => 14,
        };

        $dates = [];

        for ($day = $start; $day->lessThanOrEqualTo($last); $day = $day->addDays($step)) {
            if ($frequency === Recurrence::Daily && (! in_array($day->dayOfWeekIso, $workWeek, true) || isset($holidays[$day->toDateString()]))) {
                continue;
            }

            if (in_array($day->toDateString(), $except, true)) {
                continue;
            }

            $dates[] = $day;

            if (count($dates) > self::MAX_OCCURRENCES) {
                throw ValidationException::withMessages(['recurrence.until' => __('meetings.errors.series_too_long')]);
            }
        }

        if ($dates === []) {
            throw ValidationException::withMessages(['recurrence.until' => __('meetings.errors.series_empty')]);
        }

        return $dates;
    }
}
