<?php

namespace App\Domain\Meetings\Jobs;

use App\Domain\Companies\Support\ScopedToCompany;
use App\Domain\Meetings\Actions\SummarizeMeeting;
use App\Domain\Meetings\Models\MeetingSummary;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Once: trying again would pay again.
 */
class WriteMeetingSummary implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 420;

    public function __construct(public int $companyId, public int $summaryId) {}

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [new ScopedToCompany($this->companyId)];
    }

    public function handle(SummarizeMeeting $summarize): void
    {
        $summary = MeetingSummary::query()->find($this->summaryId);

        if ($summary) {
            $summarize->write($summary);
        }
    }
}
