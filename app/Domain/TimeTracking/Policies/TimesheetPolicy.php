<?php

namespace App\Domain\TimeTracking\Policies;

use App\Domain\TimeTracking\Models\Timesheet;
use App\Domain\TimeTracking\Support\Approvers;
use App\Models\User;

class TimesheetPolicy
{
    public function __construct(private Approvers $approvers) {}

    public function view(User $user, Timesheet $timesheet): bool
    {
        return $this->approvers->canSeeTimeOf($user, $timesheet->user_id);
    }

    public function review(User $user, Timesheet $timesheet): bool
    {
        return $this->approvers->canReview($user, $timesheet->user_id);
    }

    /**
     * Only admins reopen a closed week.
     */
    public function reopen(User $user, Timesheet $timesheet): bool
    {
        return $this->approvers->managesAll();
    }
}
