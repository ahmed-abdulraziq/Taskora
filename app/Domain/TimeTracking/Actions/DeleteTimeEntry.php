<?php

namespace App\Domain\TimeTracking\Actions;

use App\Domain\TimeTracking\Models\TimeEntry;
use App\Domain\TimeTracking\Support\TimesheetLock;

class DeleteTimeEntry
{
    public function __construct(private TimesheetLock $lock) {}

    public function handle(TimeEntry $entry): void
    {
        $this->lock->assertOpen($entry->user_id, $entry->spent_on);

        $entry->delete();
    }
}
