<?php

namespace App\Domain\Meetings\Policies;

use App\Domain\Meetings\Models\Meeting;
use App\Domain\Meetings\Support\MeetingAccess;
use App\Models\User;

class MeetingPolicy
{
    public function __construct(private MeetingAccess $access) {}

    public function view(User $user, Meeting $meeting): bool
    {
        return $this->access->canView($user, $meeting);
    }

    /**
     * Change the meeting, its agenda, minutes, attendance and action items.
     */
    public function update(User $user, Meeting $meeting): bool
    {
        return $this->access->canEdit($user, $meeting);
    }

    /**
     * Answer the invite, confirm attendance, log the time.
     */
    public function attend(User $user, Meeting $meeting): bool
    {
        return $meeting->attendees()->where('user_id', $user->id)->exists();
    }
}
