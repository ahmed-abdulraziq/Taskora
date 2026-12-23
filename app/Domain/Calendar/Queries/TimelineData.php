<?php

namespace App\Domain\Calendar\Queries;

use App\Domain\Calendar\Support\WorkHours;
use App\Domain\Companies\Models\Company;
use App\Domain\Meetings\Support\MeetingSchedule;
use App\Domain\Projects\Models\Project;
use App\Domain\TimeTracking\Support\CompanyCalendar;
use App\Models\User;

/**
 * Everything the Timeline (T-302) draws: a day on the company's working
 * hours, or a week, with what falls in it.
 */
class TimelineData
{
    public const MODES = ['day', 'week'];

    public function __construct(
        private CompanyCalendar $calendar,
        private CalendarFeed $feed,
        private WorkHours $hours,
        private MeetingSchedule $schedule,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function for(User $user, Company $company, ?Project $project, string $mode, ?string $date, bool $mine = false): array
    {
        $mode = in_array($mode, self::MODES, true) ? $mode : 'week';
        $today = $this->calendar->today();
        $day = $date && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? $this->calendar->date($date) : $this->calendar->date($today);
        $from = $mode === 'day' ? $day : $this->calendar->weekStart($day);
        $to = $mode === 'day' ? $day : $from->addDays(6);
        $timezone = $this->schedule->timezone($company);

        return [
            'mode' => $mode,
            'date' => $day->toDateString(),
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'today' => $today->toDateString(),
            'timezone' => $timezone,
            'workWeek' => $company->work_week ?: CompanyCalendar::DEFAULT_WORK_WEEK,
            'holidays' => (object) $this->calendar->holidays($from, $to),
            'workHours' => $this->hours->for($company),
            'feed' => $this->feed->between($user, $timezone, $from->toDateString(), $to->toDateString(), $project, $mine),
        ];
    }
}
