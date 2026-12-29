<?php

namespace App\Domain\Meetings\Actions;

use App\Domain\Meetings\Models\Meeting;
use App\Domain\Meetings\Notifications\MeetingMinutes;
use App\Domain\Meetings\Support\MeetingMail;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * The minutes and decisions after the meeting (T-311). When the
 * organizer closes them, attendees get them by email, with the action
 * items; after that they stay as sent.
 */
class RecordMinutes
{
    public function __construct(private MeetingMail $mail) {}

    /**
     * @param  array{minutes?: string|null, decisions?: string|null}  $data
     */
    public function save(Meeting $meeting, array $data): void
    {
        $this->assertOpen($meeting);

        $meeting->fill([
            'minutes' => array_key_exists('minutes', $data) ? $data['minutes'] : $meeting->minutes,
            'decisions' => array_key_exists('decisions', $data) ? $data['decisions'] : $meeting->decisions,
        ])->save();
    }

    public function close(Meeting $meeting, User $actor): void
    {
        $this->assertOpen($meeting);

        if (blank($meeting->minutes) && blank($meeting->decisions) && ! $meeting->actionItems()->exists()) {
            throw ValidationException::withMessages(['minutes' => __('meetings.errors.minutes_empty')]);
        }

        $meeting->forceFill(['minutes_closed_at' => now()])->save();

        $this->mail->toAttendees($meeting, fn ($attendee) => new MeetingMinutes($meeting, $attendee->user_id !== null), exceptUserId: $actor->id);
    }

    public function assertOpen(Meeting $meeting): void
    {
        if ($meeting->minutes_closed_at) {
            throw ValidationException::withMessages(['minutes' => __('meetings.errors.minutes_closed')]);
        }
    }
}
