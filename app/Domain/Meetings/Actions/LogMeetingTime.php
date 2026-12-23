<?php

namespace App\Domain\Meetings\Actions;

use App\Domain\Meetings\Models\Meeting;
use App\Domain\Meetings\Models\MeetingAttendanceRecord;
use App\Domain\Meetings\Models\MeetingAttendee;
use App\Domain\Meetings\Support\MeetingMail;
use App\Domain\Tasks\Models\Task;
use App\Domain\TimeTracking\Enums\TimeEntrySource;
use App\Domain\TimeTracking\Models\TimeEntry;
use App\Domain\TimeTracking\Support\TimesheetLock;
use Illuminate\Validation\ValidationException;

/**
 * The meeting's length, offered as time to log once it ends (T-312,
 * T-504); for a Teams or Meet meeting, the time its attendance report says the
 * person was there.
 * Only for meetings in a project, for people who attended. It is logged
 * only when the person accepts it, on a task of the project they pick,
 * and never twice for the same meeting.
 */
class LogMeetingTime
{
    public function __construct(private TimesheetLock $lock, private MeetingMail $mail) {}

    /**
     * The minutes suggested to this attendee, or null when there is
     * nothing to suggest.
     */
    public function suggestion(MeetingAttendee $attendee): ?int
    {
        $meeting = $attendee->meeting;

        if (! $attendee->user_id || ! $meeting->project_id || $meeting->isCancelled() || ! $meeting->hasEnded()) {
            return null;
        }

        if (! $attendee->attended || $attendee->time_entry_id || $attendee->time_dismissed_at) {
            return null;
        }

        if ($this->alreadyLogged($meeting, (int) $attendee->user_id)) {
            return null;
        }

        // Online, the time the person was actually there.
        if ($meeting->isOnline()) {
            $seconds = (int) MeetingAttendanceRecord::query()->where('meeting_id', $meeting->id)->where('user_id', $attendee->user_id)->sum('duration_seconds');

            if ($seconds > 0) {
                return max(1, (int) round($seconds / 60));
            }
        }

        return $meeting->durationMinutes();
    }

    public function accept(MeetingAttendee $attendee, int $taskId, ?int $minutes = null): TimeEntry
    {
        $suggested = $this->suggestion($attendee);

        if ($suggested === null) {
            throw ValidationException::withMessages(['task_id' => __('meetings.errors.no_time_to_log')]);
        }

        $meeting = $attendee->meeting;
        $task = Task::query()->where('project_id', $meeting->project_id)->find($taskId);

        if (! $task) {
            throw ValidationException::withMessages(['task_id' => __('meetings.errors.task_not_in_project')]);
        }

        $day = $this->mail->localDate($meeting);
        $this->lock->assertOpen((int) $attendee->user_id, $day);

        $entry = TimeEntry::query()->create([
            'company_id' => $meeting->company_id,
            'user_id' => $attendee->user_id,
            'project_id' => $task->project_id,
            'task_id' => $task->id,
            'meeting_id' => $meeting->id,
            'spent_on' => $day,
            'duration_seconds' => ($minutes ?? $suggested) * 60,
            'source' => TimeEntrySource::Meeting,
            'note' => mb_substr(__('meetings.time_note', ['title' => $meeting->title]), 0, 500),
            'billable' => false,
        ]);

        $attendee->forceFill(['time_entry_id' => $entry->id])->save();

        return $entry;
    }

    public function dismiss(MeetingAttendee $attendee): void
    {
        $attendee->forceFill(['time_dismissed_at' => now()])->save();
    }

    private function alreadyLogged(Meeting $meeting, int $userId): bool
    {
        return TimeEntry::query()->where('meeting_id', $meeting->id)->where('user_id', $userId)->exists();
    }
}
