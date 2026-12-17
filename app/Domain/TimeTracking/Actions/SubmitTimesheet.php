<?php

namespace App\Domain\TimeTracking\Actions;

use App\Domain\TimeTracking\Enums\TimesheetStatus;
use App\Domain\TimeTracking\Models\TimeEntry;
use App\Domain\TimeTracking\Models\Timesheet;
use App\Domain\TimeTracking\Support\CompanyCalendar;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Sends a week to the user's manager. From now until it is sent back
 * (rejected) or reopened, the week's time can't change.
 */
class SubmitTimesheet
{
    public function __construct(private CompanyCalendar $calendar) {}

    public function handle(User $user, string $day): Timesheet
    {
        $start = $this->calendar->weekStart($day);
        $end = $start->addDays(7);

        $timesheet = Timesheet::forWeek($user->id, $start->toDateString());

        if ($timesheet->exists && $timesheet->isLocked()) {
            throw ValidationException::withMessages(['week' => __('time.errors.already_submitted')]);
        }

        $entries = TimeEntry::query()
            ->where('user_id', $user->id)
            ->where('spent_on', '>=', $start->toDateString())
            ->where('spent_on', '<', $end->toDateString());

        if ((clone $entries)->running()->exists()) {
            throw ValidationException::withMessages(['week' => __('time.errors.stop_timer_first')]);
        }

        $timesheet->fill([
            'status' => TimesheetStatus::Submitted,
            'total_seconds' => (int) $entries->sum('duration_seconds'),
            'submitted_at' => now(),
            'reviewed_by' => null,
            'reviewed_at' => null,
            'review_note' => null,
        ])->save();

        return $timesheet;
    }
}
