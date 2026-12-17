<?php

namespace App\Domain\TimeTracking\Policies;

use App\Domain\TimeTracking\Models\TimeEntry;
use App\Domain\TimeTracking\Support\Approvers;
use App\Models\User;

/**
 * People change only their own time. Managers and admins can see the time
 * of the people they review, but not edit it: they send the week back.
 */
class TimeEntryPolicy
{
    public function __construct(private Approvers $approvers) {}

    public function view(User $user, TimeEntry $entry): bool
    {
        return $this->approvers->canSeeTimeOf($user, $entry->user_id);
    }

    public function update(User $user, TimeEntry $entry): bool
    {
        return $entry->user_id === $user->id;
    }

    public function delete(User $user, TimeEntry $entry): bool
    {
        return $entry->user_id === $user->id;
    }
}
