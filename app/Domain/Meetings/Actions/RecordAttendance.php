<?php

namespace App\Domain\Meetings\Actions;

use App\Domain\Meetings\Enums\AttendanceSource;
use App\Domain\Meetings\Models\Meeting;
use App\Domain\Meetings\Models\MeetingAttendee;
use Illuminate\Validation\ValidationException;

/**
 * Who attended (T-312). Without Teams, the organizer ticks people off,
 * or each person confirms they were there. The source is kept, so the
 * same screen can show Teams' own report later.
 */
class RecordAttendance
{
    /**
     * @param  array<int, bool>  $marks  attendee id => attended
     */
    public function mark(Meeting $meeting, array $marks): void
    {
        $this->assertStarted($meeting);

        foreach ($meeting->attendees()->whereIn('id', array_keys($marks))->get() as $attendee) {
            $attendee->forceFill([
                'attended' => (bool) $marks[$attendee->id],
                'attendance_source' => AttendanceSource::Manual,
            ])->save();
        }
    }

    public function confirm(MeetingAttendee $attendee): void
    {
        $this->assertStarted($attendee->meeting);

        // The organizer's own tick wins over a later self-confirmation.
        if ($attendee->attendance_source === AttendanceSource::Manual && $attendee->attended !== null) {
            return;
        }

        $attendee->forceFill(['attended' => true, 'attendance_source' => AttendanceSource::Attendee])->save();
    }

    private function assertStarted(Meeting $meeting): void
    {
        if ($meeting->isCancelled() || $meeting->starts_at->isFuture()) {
            throw ValidationException::withMessages(['attended' => __('meetings.errors.not_started')]);
        }
    }
}
