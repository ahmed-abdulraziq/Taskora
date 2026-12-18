<?php

namespace App\Domain\Meetings\Actions;

use App\Domain\Meetings\Enums\AttendeeResponse;
use App\Domain\Meetings\Models\Meeting;
use App\Domain\Meetings\Models\MeetingAttendee;
use Illuminate\Validation\ValidationException;

/**
 * Someone answers an invite: from the app, or from the buttons in the
 * email (T-310). For a series the answer can cover the rest of it.
 */
class RespondToMeeting
{
    public function handle(MeetingAttendee $attendee, AttendeeResponse $response, bool $following = false): void
    {
        $meeting = $attendee->meeting;

        if ($meeting->isCancelled()) {
            throw ValidationException::withMessages(['response' => __('meetings.errors.cancelled')]);
        }

        if ($response === AttendeeResponse::Pending) {
            throw ValidationException::withMessages(['response' => __('meetings.errors.bad_response')]);
        }

        $rows = collect([$attendee]);

        if ($following && $meeting->series_id) {
            $later = Meeting::query()
                ->where('series_id', $meeting->series_id)
                ->where('starts_at', '>', $meeting->starts_at)
                ->pluck('id');

            $rows = $rows->concat(MeetingAttendee::query()
                ->whereIn('meeting_id', $later)
                ->where(fn ($q) => $attendee->user_id
                    ? $q->where('user_id', $attendee->user_id)
                    : $q->where('email', $attendee->email))
                ->get());
        }

        foreach ($rows as $row) {
            $row->forceFill(['response' => $response, 'responded_at' => now()])->save();
        }
    }
}
