<?php

namespace App\Domain\TimeTracking\Enums;

/**
 * Where a person's week is in the approval flow. Submitted and approved
 * weeks are locked: their time can't change until the manager sends the
 * week back (rejected) or an admin reopens it.
 */
enum TimesheetStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case Approved = 'approved';
    case Rejected = 'rejected';

    public function isLocked(): bool
    {
        return $this === self::Submitted || $this === self::Approved;
    }
}
