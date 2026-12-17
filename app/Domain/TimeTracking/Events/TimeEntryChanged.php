<?php

namespace App\Domain\TimeTracking\Events;

use App\Domain\TimeTracking\Models\TimeEntry;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A time entry was saved or deleted.
 */
class TimeEntryChanged
{
    use Dispatchable;

    public function __construct(public TimeEntry $entry) {}
}
