<?php

namespace App\Domain\TimeTracking\Actions;

use App\Domain\TimeTracking\Models\TimeEntry;
use App\Models\User;

/**
 * Stops the user's running timer in the current company. The duration is
 * measured on the server, from started_at to now.
 */
class StopTimer
{
    public function handle(User $user): ?TimeEntry
    {
        $entry = TimeEntry::query()->where('running_user_id', $user->id)->first();

        return $entry ? $this->stopEntry($entry) : null;
    }

    public function stopEntry(TimeEntry $entry): TimeEntry
    {
        if (! $entry->isRunning()) {
            return $entry;
        }

        $ended = now();
        $entry->forceFill([
            'ended_at' => $ended,
            'duration_seconds' => max(1, (int) $entry->started_at?->diffInSeconds($ended, true)),
            'running_user_id' => null,
        ])->save();

        return $entry;
    }
}
