<?php

namespace App\Domain\Meetings\Actions;

use App\Domain\Meetings\Enums\MeetingStatus;
use App\Domain\Meetings\Models\Meeting;
use App\Domain\Meetings\Notifications\MeetingCancelled;
use App\Domain\Meetings\Support\MeetingMail;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Cancels a meeting, or this one and the rest of its series. Cancelled
 * meetings stay on the list, crossed out, and attendees get an email that
 * removes the meeting from their calendar.
 */
class CancelMeeting
{
    public function __construct(private MeetingMail $mail) {}

    public function handle(Meeting $meeting, User $actor, bool $following = false): int
    {
        if ($meeting->isCancelled()) {
            throw ValidationException::withMessages(['meeting' => __('meetings.errors.cancelled')]);
        }

        $meetings = $following && $meeting->series_id
            ? Meeting::query()->where('series_id', $meeting->series_id)->where('starts_at', '>=', $meeting->starts_at)
                ->where('status', MeetingStatus::Scheduled)->get()->all()
            : [$meeting];

        foreach ($meetings as $item) {
            $item->forceFill(['status' => MeetingStatus::Cancelled, 'sequence' => $item->sequence + 1])->save();

            if (! $item->hasEnded()) {
                $this->mail->toAttendees($item, fn () => new MeetingCancelled($item), exceptUserId: $actor->id);
            }
        }

        return count($meetings);
    }
}
