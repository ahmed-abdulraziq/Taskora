<?php

namespace App\Domain\Meetings\Jobs;

use App\Domain\Companies\Support\ScopedToCompany;
use App\Domain\Meetings\Actions\SyncMeetingAttendance;
use App\Domain\Meetings\Models\Meeting;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Reads one online meeting's attendance report (T-503), inside the
 * meeting's company. Only one runs per meeting at a time.
 */
class SyncAttendance implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 300;

    public int $uniqueFor = 900;

    public function __construct(public int $companyId, public int $meetingId) {}

    public function uniqueId(): string
    {
        return (string) $this->meetingId;
    }

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [new ScopedToCompany($this->companyId)];
    }

    public function handle(SyncMeetingAttendance $sync): void
    {
        // Looked up inside the company: a meeting of another company is
        // simply not found.
        $meeting = Meeting::query()->find($this->meetingId);

        if ($meeting) {
            $sync->handle($meeting);
        }
    }
}
